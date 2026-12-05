<?php
// The Painel's business data — quote requests, clients, proposals, client galleries,
// visit counts and the activity log — lives in MySQL on Hostinger.
//
// The connection settings are in the private data folder (db.json), never in the
// repository. They arrive once as admin/.db-import.json (uploaded with Hostinger's
// file manager), move to the data folder and the upload is deleted.
// Without settings (local development, tests) the same tables live in an SQLite file
// in the data folder, so everything works the same way.
//
// The public content (photos, stories, texts) stays in portfolio.json: content.php
// serves it as one small file and every page is built from it.
require_once __DIR__ . '/store.php';

/** ['dsn' => …, 'user' => …, 'pass' => …] */
function db_config(): array {
    if (isset($GLOBALS['db_cfg'])) return $GLOBALS['db_cfg'];
    $dsn = getenv('PAINEL_DB_DSN');
    if ($dsn) return $GLOBALS['db_cfg'] = ['dsn' => $dsn, 'user' => getenv('PAINEL_DB_USER') ?: null, 'pass' => getenv('PAINEL_DB_PASS') ?: null];
    $dir = store_dir();
    db_adopt_import(store_repo_root() . '/admin/.db-import.json', "$dir/db.json");
    $cfg = json_decode((string)@file_get_contents("$dir/db.json"), true);
    if (is_array($cfg) && !empty($cfg['name']) && !empty($cfg['user'])) {
        return $GLOBALS['db_cfg'] = ['dsn' => db_mysql_dsn($cfg), 'user' => (string)$cfg['user'], 'pass' => (string)($cfg['pass'] ?? '')];
    }
    return $GLOBALS['db_cfg'] = ['dsn' => 'sqlite:' . $dir . '/painel.sqlite', 'user' => null, 'pass' => null];
}

function db_mysql_dsn(array $cfg): string {
    $host = preg_replace('/[^a-zA-Z0-9.:_-]/', '', (string)($cfg['host'] ?? '127.0.0.1')) ?: '127.0.0.1';
    $port = (int)($cfg['port'] ?? 3306) ?: 3306;
    $name = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($cfg['name'] ?? ''));
    return "mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4";
}

/**
 * Switches the site to MySQL (php cron.php --mysql …): tries the connection first and only
 * then saves the settings in the data folder (0600), so wrong details never take the site down.
 * Returns an error message, or null when connected.
 */
function db_connect_mysql(string $name, string $user, string $pass, string $host = '127.0.0.1', int $port = 3306): ?string {
    $cfg = ['host' => $host, 'port' => $port, 'name' => $name, 'user' => $user, 'pass' => $pass];
    try {
        new PDO(db_mysql_dsn($cfg), $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    } catch (PDOException $e) {
        return 'Não liguei ao MySQL (as definições não mudaram): ' . $e->getMessage();
    }
    $file = store_dir() . '/db.json';
    store_write_json($file, $cfg);
    @chmod($file, 0600);
    db_reset();
    return null;
}

/** Moves uploaded connection settings into the data folder (0600) and deletes the upload. */
function db_adopt_import(string $from, string $to): void {
    if (!is_file($from)) return;
    $cfg = json_decode((string)@file_get_contents($from), true);
    @unlink($from);
    if (!is_array($cfg) || empty($cfg['name']) || empty($cfg['user']) || !isset($cfg['pass'])) return;
    store_write_json($to, [
        'host' => (string)($cfg['host'] ?? '127.0.0.1'), 'port' => (int)($cfg['port'] ?? 3306),
        'name' => (string)$cfg['name'], 'user' => (string)$cfg['user'], 'pass' => (string)$cfg['pass'],
    ]);
    @chmod($to, 0600);
}

function db(): PDO {
    if (isset($GLOBALS['db_pdo'])) return $GLOBALS['db_pdo'];
    $cfg = db_config();
    $mysql = str_starts_with($cfg['dsn'], 'mysql:');
    $pdo = new PDO($cfg['dsn'], $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ]);
    if ($mysql) {
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $pdo->exec("SET time_zone = '+00:00'");
    } else {
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }
    $GLOBALS['db_pdo'] = $pdo;
    $GLOBALS['db_driver'] = $mysql ? 'mysql' : 'sqlite';
    db_migrate($pdo);
    return $pdo;
}

/** Forget the connection (tests, or after the settings changed). */
function db_reset(): void { unset($GLOBALS['db_pdo'], $GLOBALS['db_driver'], $GLOBALS['db_cfg']); }

function db_driver(): string { db(); return $GLOBALS['db_driver']; }

/** True when the business data is in MySQL (as on the live site). */
function db_is_mysql(): bool { return db_driver() === 'mysql'; }

// ---------- schema ----------
/** Portable SQL: {PK} {ID} {TEXT} {T} {IFNE} become the right words for MySQL or SQLite. */
function db_sql(string $sql, ?string $driver = null): string {
    $mysql = ($driver ?? $GLOBALS['db_driver'] ?? 'sqlite') === 'mysql';
    return strtr($sql, $mysql ? [
        '{PK}' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
        '{ID}' => 'BIGINT UNSIGNED',
        '{TEXT}' => 'MEDIUMTEXT',
        '{T}' => 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        '{IFNE}' => '',
    ] : [
        '{PK}' => 'INTEGER PRIMARY KEY AUTOINCREMENT',
        '{ID}' => 'INTEGER',
        '{TEXT}' => 'TEXT',
        '{T}' => '',
        '{IFNE}' => 'IF NOT EXISTS',
    ]);
}

/** Version => steps (SQL strings, or callables that receive the PDO). Append only. */
function db_migrations(): array {
    return [
        1 => [
            "CREATE TABLE IF NOT EXISTS leads (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'novo',
                name VARCHAR(120) NOT NULL DEFAULT '',
                email VARCHAR(160) NOT NULL DEFAULT '',
                phone VARCHAR(40) NOT NULL DEFAULT '',
                service VARCHAR(40) NOT NULL DEFAULT '',
                package VARCHAR(60) NOT NULL DEFAULT '',
                business VARCHAR(160) NOT NULL DEFAULT '',
                place VARCHAR(160) NOT NULL DEFAULT '',
                wanted_date VARCHAR(80) NOT NULL DEFAULT '',
                dishes VARCHAR(20) NOT NULL DEFAULT '',
                message {TEXT} NULL,
                story VARCHAR(60) NOT NULL DEFAULT '',
                source VARCHAR(80) NOT NULL DEFAULT '',
                quote INT NULL,
                follow_up DATE NULL,
                tags VARCHAR(255) NOT NULL DEFAULT '',
                client_id {ID} NULL,
                replied_at DATETIME NULL
            ) {T}",
            "CREATE INDEX {IFNE} leads_status ON leads (status, created_at)",
            "CREATE INDEX {IFNE} leads_follow ON leads (follow_up)",
            "CREATE INDEX {IFNE} leads_email ON leads (email)",
            "CREATE TABLE IF NOT EXISTS lead_events (
                id {PK},
                lead_id VARCHAR(32) NOT NULL,
                created_at DATETIME NOT NULL,
                by_user VARCHAR(20) NOT NULL DEFAULT '',
                type VARCHAR(20) NOT NULL,
                body {TEXT} NULL,
                meta {TEXT} NULL
            ) {T}",
            "CREATE INDEX {IFNE} lead_events_lead ON lead_events (lead_id, created_at)",
            "CREATE TABLE IF NOT EXISTS clients (
                id {PK},
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                name VARCHAR(120) NOT NULL,
                business VARCHAR(160) NOT NULL DEFAULT '',
                email VARCHAR(160) NOT NULL DEFAULT '',
                phone VARCHAR(40) NOT NULL DEFAULT '',
                city VARCHAR(120) NOT NULL DEFAULT '',
                service VARCHAR(40) NOT NULL DEFAULT '',
                notes {TEXT} NULL
            ) {T}",
            "CREATE INDEX {IFNE} clients_email ON clients (email)",
            "CREATE TABLE IF NOT EXISTS proposals (
                id {PK},
                token VARCHAR(40) NOT NULL UNIQUE,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                created_by VARCHAR(20) NOT NULL DEFAULT '',
                lead_id VARCHAR(32) NULL,
                client_id {ID} NULL,
                client_name VARCHAR(160) NOT NULL DEFAULT '',
                client_email VARCHAR(160) NOT NULL DEFAULT '',
                title VARCHAR(160) NOT NULL DEFAULT '',
                intro {TEXT} NULL,
                items {TEXT} NULL,
                discount INT NOT NULL DEFAULT 0,
                terms {TEXT} NULL,
                valid_until DATE NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'rascunho',
                sent_at DATETIME NULL,
                viewed_at DATETIME NULL,
                views INT NOT NULL DEFAULT 0,
                answered_at DATETIME NULL,
                answer_name VARCHAR(120) NOT NULL DEFAULT '',
                answer_note {TEXT} NULL
            ) {T}",
            "CREATE INDEX {IFNE} proposals_lead ON proposals (lead_id)",
            "CREATE INDEX {IFNE} proposals_client ON proposals (client_id)",
            "CREATE TABLE IF NOT EXISTS galleries (
                id {PK},
                token VARCHAR(40) NOT NULL UNIQUE,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                created_by VARCHAR(20) NOT NULL DEFAULT '',
                title VARCHAR(160) NOT NULL,
                client_id {ID} NULL,
                lead_id VARCHAR(32) NULL,
                client_name VARCHAR(160) NOT NULL DEFAULT '',
                message {TEXT} NULL,
                password_hash VARCHAR(255) NULL,
                expires_on DATE NULL,
                allow_download TINYINT NOT NULL DEFAULT 1,
                allow_favorites TINYINT NOT NULL DEFAULT 1,
                cover_id {ID} NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'rascunho',
                views INT NOT NULL DEFAULT 0,
                downloads INT NOT NULL DEFAULT 0,
                last_viewed_at DATETIME NULL,
                selection_sent_at DATETIME NULL,
                selection_note {TEXT} NULL
            ) {T}",
            "CREATE TABLE IF NOT EXISTS gallery_photos (
                id {PK},
                gallery_id {ID} NOT NULL,
                created_at DATETIME NOT NULL,
                file_key VARCHAR(40) NOT NULL,
                ext VARCHAR(6) NOT NULL,
                original_name VARCHAR(190) NOT NULL DEFAULT '',
                width INT NOT NULL DEFAULT 0,
                height INT NOT NULL DEFAULT 0,
                bytes BIGINT NOT NULL DEFAULT 0,
                sort INT NOT NULL DEFAULT 0,
                favorite TINYINT NOT NULL DEFAULT 0,
                favorited_at DATETIME NULL
            ) {T}",
            "CREATE INDEX {IFNE} gallery_photos_gallery ON gallery_photos (gallery_id, sort)",
            "CREATE TABLE IF NOT EXISTS hits (
                day DATE NOT NULL,
                kind VARCHAR(8) NOT NULL,
                name VARCHAR(120) NOT NULL,
                extra VARCHAR(120) NOT NULL DEFAULT '',
                device VARCHAR(8) NOT NULL DEFAULT '',
                n INT NOT NULL DEFAULT 0,
                PRIMARY KEY (day, kind, name, extra, device)
            ) {T}",
            "CREATE TABLE IF NOT EXISTS activity (
                id {PK},
                created_at DATETIME NOT NULL,
                by_user VARCHAR(20) NOT NULL DEFAULT '',
                action VARCHAR(40) NOT NULL,
                target_type VARCHAR(20) NOT NULL DEFAULT '',
                target_id VARCHAR(40) NOT NULL DEFAULT '',
                summary VARCHAR(255) NOT NULL DEFAULT ''
            ) {T}",
            "CREATE INDEX {IFNE} activity_time ON activity (created_at)",
            "CREATE TABLE IF NOT EXISTS settings (
                k VARCHAR(64) NOT NULL PRIMARY KEY,
                v {TEXT} NULL,
                updated_at DATETIME NOT NULL
            ) {T}",
            "CREATE TABLE IF NOT EXISTS rate_hits (
                bucket VARCHAR(20) NOT NULL,
                k VARCHAR(64) NOT NULL,
                created_at INT NOT NULL
            ) {T}",
            "CREATE INDEX {IFNE} rate_hits_key ON rate_hits (bucket, k, created_at)",
        ],
        2 => ['db_import_legacy'],
        3 => ['db_import_sqlite'],
    ];
}

function db_migrate(PDO $pdo): void {
    $migrations = db_migrations();
    $latest = max(array_keys($migrations));
    $stamp = store_dir() . '/.db-schema-' . substr(md5(db_config()['dsn']), 0, 10);
    if ((int)@file_get_contents($stamp) >= $latest) return;
    $lock = fopen(store_dir() . '/.db-migrate.lock', 'c');
    if ($lock) flock($lock, LOCK_EX);
    try {
        $pdo->exec(db_sql('CREATE TABLE IF NOT EXISTS schema_migrations (version INT NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL) {T}'));
        $done = array_map('intval', $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN));
        foreach ($migrations as $version => $steps) {
            if (in_array($version, $done, true)) continue;
            foreach ($steps as $step) {
                if (is_callable($step)) { $step($pdo); continue; }
                try { $pdo->exec(db_sql($step)); }
                catch (PDOException $e) {
                    // MySQL has no "CREATE INDEX IF NOT EXISTS": a repeated index is fine.
                    if (!str_contains($e->getMessage(), '1061') && !str_contains(strtolower($e->getMessage()), 'duplicate key name')) throw $e;
                }
            }
            $pdo->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)')->execute([$version, db_now()]);
        }
        file_put_contents($stamp, (string)$latest);
    } finally {
        if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
    }
}

/** One-time move of the JSON files used before MySQL (requests, settings, visit counts). */
function db_import_legacy(PDO $pdo): void {
    $dir = store_dir();
    $now = db_now();
    $leads = json_decode((string)@file_get_contents("$dir/leads.json"), true);
    if (is_array($leads)) {
        $ins = $pdo->prepare('INSERT INTO leads (id, created_at, updated_at, status, name, email, phone, service, package, business, place, wanted_date, dishes, message, story, source, quote) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ev = $pdo->prepare('INSERT INTO lead_events (lead_id, created_at, by_user, type, body) VALUES (?, ?, ?, ?, ?)');
        $seen = $pdo->prepare('SELECT 1 FROM leads WHERE id = ?');
        foreach ($leads as $l) {
            if (!is_array($l) || empty($l['id'])) continue;
            $seen->execute([$l['id']]);
            if ($seen->fetchColumn()) continue;
            $created = db_now(strtotime((string)($l['created'] ?? '')) ?: time());
            $ins->execute([
                substr((string)$l['id'], 0, 32), $created, $created, (string)($l['status'] ?? 'novo'),
                (string)($l['name'] ?? ''), (string)($l['email'] ?? ''), (string)($l['phone'] ?? ''), (string)($l['service'] ?? ''),
                (string)($l['package'] ?? ''), (string)($l['business'] ?? ''), (string)($l['place'] ?? ''), (string)($l['date'] ?? ''),
                (string)($l['dishes'] ?? ''), (string)($l['message'] ?? ''), (string)($l['story'] ?? ''), (string)($l['source'] ?? ''),
                isset($l['quote']) ? (int)$l['quote'] : null,
            ]);
            $ev->execute([$l['id'], $created, 'site', 'criado', 'Pedido recebido pelo formulário do site.']);
        }
        @rename("$dir/leads.json", "$dir/leads.json.migrado");
    }
    $settings = json_decode((string)@file_get_contents("$dir/settings.json"), true);
    if (is_array($settings)) {
        $put = $pdo->prepare('INSERT INTO settings (k, v, updated_at) VALUES (?, ?, ?)');
        foreach ($settings as $k => $v) {
            try { $put->execute([(string)$k, json_encode($v, JSON_UNESCAPED_UNICODE), $now]); } catch (PDOException $e) { /* already there */ }
        }
        @rename("$dir/settings.json", "$dir/settings.json.migrado");
    }
    $stats = json_decode((string)@file_get_contents("$dir/stats.json"), true);
    if (is_array($stats)) {
        $put = $pdo->prepare('INSERT INTO hits (day, kind, name, extra, device, n) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($stats as $day => $d) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$day) || !is_array($d)) continue;
            foreach (['pages' => 'view', 'sources' => 'arrival', 'events' => 'event'] as $key => $kind) {
                foreach ((array)($d[$key] ?? []) as $name => $n) {
                    try { $put->execute([$day, $kind, substr((string)$name, 0, 120), '', '', (int)$n]); } catch (PDOException $e) { /* repeated row */ }
                }
            }
        }
        @rename("$dir/stats.json", "$dir/stats.json.migrado");
    }
}

/**
 * One-time copy of the SQLite fallback into MySQL. Until the MySQL settings arrived, the live site kept
 * its requests, clients, proposals, galleries, visit counts and settings in painel.sqlite: every row
 * moves across with the same ids (links and references keep working), in one transaction, and the
 * file is set aside as painel.sqlite.migrado (nothing is deleted). Rows already there are skipped,
 * so a repeated copy changes nothing. With SQLite itself as the database this does nothing.
 */
function db_import_sqlite(PDO $pdo, ?string $file = null): void {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    if (!$mysql && $file === null) return;
    $file ??= store_dir() . '/painel.sqlite';
    if (!is_file($file) || !filesize($file)) return;
    $src = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $src->exec('PRAGMA busy_timeout = 5000');
    $quote = fn(string $c) => $mysql ? "`$c`" : '"' . $c . '"';
    $skipped = 0;
    $pdo->beginTransaction();
    try {
        foreach (['settings', 'leads', 'lead_events', 'clients', 'proposals', 'galleries', 'gallery_photos', 'hits', 'activity'] as $table) {
            try { $rows = $src->query("SELECT * FROM $table"); } catch (PDOException $e) { continue; } // not in this file
            $ins = null;
            foreach ($rows as $row) {
                $ins ??= $pdo->prepare(($mysql ? 'INSERT IGNORE' : 'INSERT OR IGNORE') . " INTO $table ("
                    . implode(', ', array_map($quote, array_keys($row))) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')');
                try { $ins->execute(array_values($row)); }
                catch (PDOException $e) { $skipped++; error_log("db_import_sqlite: $table: " . $e->getMessage()); }
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    if ($skipped) error_log("db_import_sqlite: $skipped rows could not be copied; they stay in painel.sqlite.migrado");
    try { $src->exec('PRAGMA wal_checkpoint(TRUNCATE)'); } catch (PDOException $e) { /* another request is writing: the -wal file moves too */ }
    $src = null;
    foreach (['', '-wal', '-shm'] as $part) if (is_file($file . $part)) @rename($file . $part, $file . '.migrado' . $part);
}

// ---------- queries ----------
function db_now(?int $t = null): string { return gmdate('Y-m-d H:i:s', $t ?? time()); }

/** '2026-12-05 10:00:00' (UTC) -> '2026-12-05T10:00:00Z' for the browser. */
function db_iso($dt): ?string { return $dt ? str_replace(' ', 'T', substr((string)$dt, 0, 19)) . 'Z' : null; }

function db_q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function db_all(string $sql, array $params = []): array { return db_q($sql, $params)->fetchAll(); }
function db_one(string $sql, array $params = []): ?array { $r = db_q($sql, $params)->fetch(); return $r === false ? null : $r; }
function db_val(string $sql, array $params = []) { $r = db_q($sql, $params)->fetchColumn(); return $r === false ? null : $r; }

/** Insert a row (column names come from code, never from input). Returns the new id. */
function db_insert(string $table, array $row): string {
    $cols = array_keys($row);
    db_q("INSERT INTO $table (" . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($row));
    return (string)db()->lastInsertId();
}

/** Update columns of the rows matching $where (e.g. 'id = ?'). Returns how many changed. */
function db_update(string $table, array $row, string $where, array $whereParams = []): int {
    if (!$row) return 0;
    $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($row)));
    return db_q("UPDATE $table SET $set WHERE $where", [...array_values($row), ...$whereParams])->rowCount();
}

function db_tx(callable $fn) {
    $pdo = db();
    if ($pdo->inTransaction()) return $fn();
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Add $by to a counter row, creating it if needed. $key: column => value (the primary key). */
function db_bump(string $table, array $key, string $col = 'n', int $by = 1): void {
    $cols = [...array_keys($key), $col];
    $vals = [...array_values($key), $by];
    $sql = "INSERT INTO $table (" . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
    $sql .= db_is_mysql()
        ? " ON DUPLICATE KEY UPDATE $col = $col + ?"
        : ' ON CONFLICT (' . implode(', ', array_keys($key)) . ") DO UPDATE SET $col = $col + ?";
    db_q($sql, [...$vals, $by]);
}

/** A value for LIKE '%…%' with % and _ taken literally. */
function db_like(string $s): string { return '%' . strtr($s, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%'; }

/** Random URL-safe token (for proposal and gallery links). */
function db_token(int $bytes = 16): string { return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '='); }

// ---------- settings (private, never in portfolio.json) ----------
function settings_get(string $key, $default = null) {
    $v = db_val('SELECT v FROM settings WHERE k = ?', [$key]);
    if ($v === null) return $default;
    $decoded = json_decode((string)$v, true);
    return json_last_error() === JSON_ERROR_NONE ? $decoded : $default;
}

function settings_set(string $key, $value): void {
    if ($value === null || $value === '' || $value === []) { db_q('DELETE FROM settings WHERE k = ?', [$key]); return; }
    $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    db_tx(function () use ($key, $json) {
        if (db_val('SELECT 1 FROM settings WHERE k = ?', [$key])) db_update('settings', ['v' => $json, 'updated_at' => db_now()], 'k = ?', [$key]);
        else db_insert('settings', ['k' => $key, 'v' => $json, 'updated_at' => db_now()]);
    });
}

// ---------- rate limits (no addresses stored: only a keyed hash) ----------
/** True if this key may act now (and counts it): at most $max times per $window seconds. */
function db_rate_ok(string $bucket, string $key, int $max, int $window, ?int $now = null): bool {
    $now ??= time();
    $k = substr(hash_hmac('sha256', $key, db_secret()), 0, 32);
    return db_tx(function () use ($bucket, $k, $max, $window, $now) {
        db_q('DELETE FROM rate_hits WHERE created_at < ?', [$now - 86400]);
        $n = (int)db_val('SELECT COUNT(*) FROM rate_hits WHERE bucket = ? AND k = ? AND created_at > ?', [$bucket, $k, $now - $window]);
        if ($n >= $max) return false;
        db_insert('rate_hits', ['bucket' => $bucket, 'k' => $k, 'created_at' => $now]);
        return true;
    });
}

/** A private random key in the data folder (form tokens, rate-limit hashes, gallery cookies). */
function db_secret(): string {
    $path = store_dir() . '/form-secret';
    $s = (string)@file_get_contents($path);
    if (strlen($s) < 32) {
        $s = bin2hex(random_bytes(32));
        file_put_contents($path, $s);
        @chmod($path, 0600);
    }
    return $s;
}

// ---------- activity log ----------
function activity_log(string $user, string $action, string $summary, string $targetType = '', string $targetId = ''): void {
    try {
        db_insert('activity', [
            'created_at' => db_now(), 'by_user' => substr($user, 0, 20), 'action' => substr($action, 0, 40),
            'target_type' => substr($targetType, 0, 20), 'target_id' => substr($targetId, 0, 40), 'summary' => mb_substr($summary, 0, 255),
        ]);
    } catch (Throwable $e) {
        error_log('activity: ' . $e->getMessage());
    }
}

/** Like activity_log, but the same entry repeated within $window seconds (texts saved as they are typed) only moves the last one forward. */
function activity_log_merge(string $user, string $action, string $summary, string $targetType = '', string $targetId = '', int $window = 1800): void {
    try {
        $last = db_one('SELECT id, by_user, action, summary, created_at FROM activity ORDER BY id DESC LIMIT 1');
        if ($last && $last['by_user'] === $user && $last['action'] === $action && $last['summary'] === mb_substr($summary, 0, 255)
            && strtotime((string)db_iso($last['created_at'])) >= time() - $window) {
            db_q('UPDATE activity SET created_at = ? WHERE id = ?', [db_now(), $last['id']]);
            return;
        }
    } catch (Throwable $e) {
        error_log('activity: ' . $e->getMessage());
    }
    activity_log($user, $action, $summary, $targetType, $targetId);
}

function activity_recent(int $limit = 50, int $before = 0): array {
    $rows = $before
        ? db_all('SELECT * FROM activity WHERE id < ? ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)), [$before])
        : db_all('SELECT * FROM activity ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)));
    return array_map(fn($r) => [
        'id' => (int)$r['id'], 'at' => db_iso($r['created_at']), 'user' => $r['by_user'], 'action' => $r['action'],
        'type' => $r['target_type'], 'target' => $r['target_id'], 'summary' => $r['summary'],
    ], $rows);
}

// ---------- status (Definições → Sistema) ----------
function db_info(): array {
    $info = ['driver' => db_driver(), 'server' => '', 'sizeMb' => 0.0, 'tables' => []];
    try { $info['server'] = (string)db()->getAttribute(PDO::ATTR_SERVER_VERSION); } catch (Throwable $e) { /* not reported */ }
    foreach (['leads', 'lead_events', 'clients', 'proposals', 'galleries', 'gallery_photos', 'hits', 'activity'] as $t) {
        $info['tables'][$t] = (int)db_val("SELECT COUNT(*) FROM $t");
    }
    if (db_is_mysql()) {
        $info['sizeMb'] = round((float)db_val('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()') / 1048576, 2);
    } else {
        $info['sizeMb'] = round((float)@filesize(store_dir() . '/painel.sqlite') / 1048576, 2);
    }
    return $info;
}
