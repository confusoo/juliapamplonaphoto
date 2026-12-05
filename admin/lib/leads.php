<?php
// Quote requests from /pedir-orcamento, and the Painel's pipeline for them (status,
// notes, follow-up dates, value, timeline). Stored in MySQL (see db.php) — never in
// portfolio.json, which content.php serves publicly.
require_once __DIR__ . '/site.php';
require_once __DIR__ . '/db.php';

const LEADS_STATUSES = [
    'novo' => 'Novo', 'respondido' => 'Em conversa', 'proposta' => 'Proposta enviada', 'marcado' => 'Marcado',
    'concluido' => 'Concluído', 'perdido' => 'Não avançou', 'arquivado' => 'Arquivado',
];
const LEADS_OPEN = ['novo', 'respondido', 'proposta', 'marcado'];
const LEADS_RATE_MAX = 5;          // requests per address per hour
const LEADS_MIN_SECONDS = 3;       // a person takes longer than this to fill the form
const LEADS_KEEP_DAYS = 730;       // see /termos (privacy)

function leads_secret(): string { return db_secret(); }

/** Hidden form token: when the form was shown, signed. */
function leads_form_token(?int $now = null): string {
    $t = (string)($now ?? time());
    return $t . '.' . substr(hash_hmac('sha256', $t, leads_secret()), 0, 32);
}

function leads_token_ok(string $token, ?int $now = null): bool {
    $now ??= time();
    if (!preg_match('/^(\d{9,11})\.([0-9a-f]{32})$/', $token, $m)) return false;
    if (!hash_equals(substr(hash_hmac('sha256', $m[1], leads_secret()), 0, 32), $m[2])) return false;
    $age = $now - (int)$m[1];
    return $age >= LEADS_MIN_SECONDS && $age <= 86400;
}

/** True if this address may send another request now (and counts this one). The address is never stored. */
function leads_rate_ok(string $ip, ?int $now = null): bool {
    return db_rate_ok('pedido', $ip, LEADS_RATE_MAX, 3600, $now);
}

function leads_clean(string $value, int $max, bool $multiline = false): string {
    $value = str_replace("\r\n", "\n", $value);
    $value = $multiline ? preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $value) : preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
    $value = preg_replace("/\n{3,}/", "\n\n", (string)$value);
    return mb_substr(trim((string)$value), 0, $max);
}

/**
 * Validate a submitted form. Returns [array $lead, array $errors] (errors keyed by field).
 * $services: slug => name
 */
function leads_validate(array $in, array $services): array {
    $lead = [
        'name' => leads_clean((string)($in['nome'] ?? ''), 120),
        'email' => leads_clean((string)($in['email'] ?? ''), 160),
        'phone' => leads_clean((string)($in['telefone'] ?? ''), 40),
        'service' => (string)($in['servico'] ?? ''),
        'package' => leads_clean((string)($in['pacote'] ?? ''), 60),
        'business' => leads_clean((string)($in['negocio'] ?? ''), 160),
        'place' => leads_clean((string)($in['local'] ?? ''), 160),
        'date' => leads_clean((string)($in['data'] ?? ''), 80),
        'dishes' => leads_clean((string)($in['pratos'] ?? ''), 20),
        'message' => leads_clean((string)($in['mensagem'] ?? ''), 3000, true),
        'story' => preg_match('/^[a-z0-9-]{1,60}$/', (string)($in['historia'] ?? '')) ? (string)$in['historia'] : '',
        'source' => substr(preg_replace('#[^a-z0-9:/._-]#', '', strtolower((string)($in['origem'] ?? ''))), 0, 80),
    ];
    $errors = [];
    if (mb_strlen($lead['name']) < 2) $errors['nome'] = 'Indique o seu nome.';
    if (!filter_var($lead['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Indique um email válido, para a Júlia lhe responder.';
    if ($lead['phone'] !== '' && !preg_match('/^[0-9 +().-]{6,40}$/', $lead['phone'])) $errors['telefone'] = 'Este número não parece certo.';
    if (!isset($services[$lead['service']])) $errors['servico'] = 'Escolha o tipo de fotografia.';
    if (mb_strlen($lead['message']) < 10) $errors['mensagem'] = 'Conte um pouco do que precisa (pelo menos uma frase).';
    if (!preg_match('/^[a-z0-9-]*$/', $lead['package'])) $lead['package'] = '';
    if ($lead['service'] !== 'restaurantes') $lead['dishes'] = '';
    return [$lead, $errors];
}

/** Save a new request. If the database can't be reached it waits in a private file and is imported later. */
function leads_add(array $lead, ?int $now = null): array {
    $now ??= time();
    // Sortable id: seconds, then microseconds (requests in the same second keep their order), then random.
    $micro = str_pad(base_convert((string)(int)((microtime(true) - floor(microtime(true))) * 1e6), 10, 36), 4, '0', STR_PAD_LEFT);
    $lead = ['id' => 'p' . base_convert((string)$now, 10, 36) . $micro . bin2hex(random_bytes(2)), 'created' => gmdate('c', $now), 'status' => 'novo'] + $lead;
    try {
        leads_insert($lead, $now);
        leads_expire($now);
    } catch (Throwable $e) {
        error_log('leads: database unavailable, request kept in the spool: ' . $e->getMessage());
        leads_spool($lead);
    }
    return $lead;
}

function leads_insert(array $lead, int $now): void {
    $at = db_now(strtotime((string)($lead['created'] ?? '')) ?: $now);
    db_tx(function () use ($lead, $at) {
        db_insert('leads', [
            'id' => $lead['id'], 'created_at' => $at, 'updated_at' => $at, 'status' => $lead['status'] ?? 'novo',
            'name' => (string)($lead['name'] ?? ''), 'email' => (string)($lead['email'] ?? ''), 'phone' => (string)($lead['phone'] ?? ''),
            'service' => (string)($lead['service'] ?? ''), 'package' => (string)($lead['package'] ?? ''), 'business' => (string)($lead['business'] ?? ''),
            'place' => (string)($lead['place'] ?? ''), 'wanted_date' => (string)($lead['date'] ?? ''), 'dishes' => (string)($lead['dishes'] ?? ''),
            'message' => (string)($lead['message'] ?? ''), 'story' => (string)($lead['story'] ?? ''), 'source' => (string)($lead['source'] ?? ''),
        ]);
        db_insert('lead_events', ['lead_id' => $lead['id'], 'created_at' => $at, 'by_user' => 'site', 'type' => 'criado', 'body' => 'Pedido recebido pelo formulário do site.']);
    });
}

function leads_spool(array $lead): void {
    $path = store_dir() . '/leads-spool.json';
    $lock = fopen("$path.lock", 'c');
    flock($lock, LOCK_EX);
    try {
        $list = json_decode((string)@file_get_contents($path), true) ?: [];
        $list[] = $lead;
        store_write_json($path, $list);
        @chmod($path, 0600);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Requests saved while the database was down go in now. */
function leads_import_spool(): int {
    $path = store_dir() . '/leads-spool.json';
    if (!is_file($path)) return 0;
    $lock = fopen("$path.lock", 'c');
    flock($lock, LOCK_EX);
    try {
        $list = json_decode((string)@file_get_contents($path), true) ?: [];
        $n = 0;
        foreach ($list as $lead) {
            if (!is_array($lead) || empty($lead['id']) || db_val('SELECT 1 FROM leads WHERE id = ?', [$lead['id']])) continue;
            leads_insert($lead, time());
            $n++;
        }
        @unlink($path);
        return $n;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Requests older than the privacy policy allows are deleted, with their notes. */
function leads_expire(?int $now = null): int {
    $cut = db_now(($now ?? time()) - LEADS_KEEP_DAYS * 86400);
    $old = db_all('SELECT id FROM leads WHERE created_at < ?', [$cut]);
    foreach ($old as $r) leads_delete($r['id']);
    return count($old);
}

function leads_format(array $r, int $notes = 0): array {
    return [
        'id' => $r['id'], 'ref' => leads_reference($r['id']),
        'created' => db_iso($r['created_at']), 'updated' => db_iso($r['updated_at']), 'status' => $r['status'],
        'name' => $r['name'], 'email' => $r['email'], 'phone' => $r['phone'], 'service' => $r['service'], 'package' => $r['package'],
        'business' => $r['business'], 'place' => $r['place'], 'date' => $r['wanted_date'], 'dishes' => $r['dishes'],
        'message' => (string)$r['message'], 'story' => $r['story'], 'source' => $r['source'],
        'quote' => $r['quote'] !== null ? (int)$r['quote'] : null,
        'followUp' => $r['follow_up'] ? substr((string)$r['follow_up'], 0, 10) : null,
        'tags' => array_values(array_filter(array_map('trim', explode(',', (string)$r['tags'])))),
        'clientId' => $r['client_id'] !== null ? (int)$r['client_id'] : null,
        'repliedAt' => db_iso($r['replied_at']),
        'notes' => $notes,
    ];
}

/** Newest first. $f: q (search), status, service, open (bool). */
function leads_list(array $f = []): array {
    $where = ['1 = 1'];
    $p = [];
    if (!empty($f['status']) && isset(LEADS_STATUSES[$f['status']])) { $where[] = 'status = ?'; $p[] = $f['status']; }
    if (!empty($f['open'])) $where[] = "status IN ('" . implode("', '", LEADS_OPEN) . "')";
    if (!empty($f['service'])) { $where[] = 'service = ?'; $p[] = (string)$f['service']; }
    if (!empty($f['client'])) { $where[] = 'client_id = ?'; $p[] = (int)$f['client']; }
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(name LIKE ? OR email LIKE ? OR business LIKE ? OR phone LIKE ? OR message LIKE ? OR place LIKE ?)';
        array_push($p, ...array_fill(0, 6, db_like($q)));
    }
    $rows = db_all('SELECT * FROM leads WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at DESC, id DESC LIMIT 1000', $p);
    $notes = [];
    foreach (db_all("SELECT lead_id, COUNT(*) AS n FROM lead_events WHERE type = 'nota' GROUP BY lead_id") as $n) $notes[$n['lead_id']] = (int)$n['n'];
    return array_map(fn($r) => leads_format($r, $notes[$r['id']] ?? 0), $rows);
}

function leads_get(string $id): ?array {
    $r = db_one('SELECT * FROM leads WHERE id = ?', [$id]);
    if (!$r) return null;
    $lead = leads_format($r, (int)db_val("SELECT COUNT(*) FROM lead_events WHERE lead_id = ? AND type = 'nota'", [$id]));
    $lead['events'] = array_map(fn($e) => [
        'id' => (int)$e['id'], 'at' => db_iso($e['created_at']), 'user' => $e['by_user'], 'type' => $e['type'],
        'body' => (string)$e['body'], 'meta' => $e['meta'] ? json_decode((string)$e['meta'], true) : null,
    ], db_all('SELECT * FROM lead_events WHERE lead_id = ? ORDER BY created_at DESC, id DESC', [$id]));
    return $lead;
}

function leads_event(string $id, string $type, string $body, string $user = '', ?array $meta = null): void {
    db_insert('lead_events', [
        'lead_id' => $id, 'created_at' => db_now(), 'by_user' => substr($user, 0, 20), 'type' => substr($type, 0, 20),
        'body' => mb_substr($body, 0, 5000), 'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
    ]);
}

function leads_set_status(string $id, string $status, string $user = ''): bool {
    if (!isset(LEADS_STATUSES[$status])) return false;
    $cur = db_val('SELECT status FROM leads WHERE id = ?', [$id]);
    if ($cur === null) return false;
    if ($cur === $status) return true;
    db_update('leads', ['status' => $status, 'updated_at' => db_now()], 'id = ?', [$id]);
    leads_event($id, 'estado', LEADS_STATUSES[$cur] . ' → ' . LEADS_STATUSES[$status], $user, ['from' => $cur, 'to' => $status]);
    return true;
}

/** Amount quoted to the client (whole euros; empty clears it). */
function leads_set_quote(string $id, $amount, string $user = ''): bool {
    $amount = is_string($amount) ? trim($amount) : $amount;
    if ($amount !== '' && $amount !== null && (!is_numeric($amount) || (int)$amount != $amount || (int)$amount < 0 || (int)$amount > 1000000)) return false;
    if (db_val('SELECT 1 FROM leads WHERE id = ?', [$id]) === null) return false;
    $value = ($amount === '' || $amount === null) ? null : (int)$amount;
    db_update('leads', ['quote' => $value, 'updated_at' => db_now()], 'id = ?', [$id]);
    leads_event($id, 'valor', $value === null ? 'Valor apagado' : 'Valor: ' . number_format($value, 0, ',', ' ') . ' €', $user);
    return true;
}

/**
 * Pipeline fields from the Painel: status, quote, followUp (Y-m-d or ''), tags (list), clientId.
 * Returns an error message, or null when saved.
 */
function leads_update(string $id, array $f, string $user = ''): ?string {
    if (db_val('SELECT 1 FROM leads WHERE id = ?', [$id]) === null) return 'Este pedido já não existe.';
    if (array_key_exists('status', $f) && !leads_set_status($id, (string)$f['status'], $user)) return 'Estado inválido.';
    if (array_key_exists('quote', $f) && !leads_set_quote($id, $f['quote'], $user)) return 'Escreve só o valor, em euros.';
    $set = [];
    if (array_key_exists('followUp', $f)) {
        $d = (string)$f['followUp'];
        if ($d !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return 'Data inválida.';
        $set['follow_up'] = $d ?: null;
        leads_event($id, 'seguimento', $d ? 'Lembrar a ' . date('d/m/Y', strtotime($d)) : 'Lembrete apagado', $user);
    }
    if (array_key_exists('tags', $f)) {
        $tags = array_slice(array_values(array_unique(array_filter(array_map(fn($t) => mb_substr(trim(str_replace(',', ' ', (string)$t)), 0, 30), (array)$f['tags'])))), 0, 8);
        $set['tags'] = implode(',', $tags);
    }
    if (array_key_exists('clientId', $f)) $set['client_id'] = $f['clientId'] ? (int)$f['clientId'] : null;
    if ($set) db_update('leads', $set + ['updated_at' => db_now()], 'id = ?', [$id]);
    return null;
}

function leads_note(string $id, string $text, string $user): bool {
    $text = leads_clean($text, 5000, true);
    if ($text === '' || db_val('SELECT 1 FROM leads WHERE id = ?', [$id]) === null) return false;
    leads_event($id, 'nota', $text, $user);
    db_update('leads', ['updated_at' => db_now()], 'id = ?', [$id]);
    return true;
}

/** Júlia answered (email or WhatsApp from the Painel): log it, and a new request becomes "Em conversa". */
function leads_replied(string $id, string $channel, string $user): bool {
    $cur = db_val('SELECT status FROM leads WHERE id = ?', [$id]);
    if ($cur === null) return false;
    db_update('leads', ['replied_at' => db_now(), 'updated_at' => db_now()], 'id = ?', [$id]);
    leads_event($id, $channel === 'whatsapp' ? 'whatsapp' : 'email', $channel === 'whatsapp' ? 'Respondido por WhatsApp' : 'Respondido por email', $user);
    if ($cur === 'novo') leads_set_status($id, 'respondido', $user);
    return true;
}

/** Short reference shown to the visitor after sending, e.g. "JP-4K7Q2". */
function leads_reference(string $id): string { return 'JP-' . strtoupper(substr($id, -5)); }

function leads_delete(string $id, string $user = ''): bool {
    return db_tx(function () use ($id) {
        $n = db_q('DELETE FROM leads WHERE id = ?', [$id])->rowCount();
        db_q('DELETE FROM lead_events WHERE lead_id = ?', [$id]);
        return $n > 0;
    });
}

function leads_settings(): array {
    $email = settings_get('leadsEmail');
    return $email ? ['leadsEmail' => (string)$email] : [];
}

function leads_set_email(string $email): bool {
    $email = trim($email);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    settings_set('leadsEmail', $email);
    return true;
}

/** Headers for a plain-text UTF-8 email from the site, answering to $replyTo. */
function leads_mail_headers(string $replyTo = ''): array {
    $host = parse_url(SITE_URL, PHP_URL_HOST) ?: 'juliapamplonaphoto.com';
    return array_filter([
        'From: ' . mb_encode_mimeheader('Site Júlia Pamplona', 'UTF-8') . " <no-reply@$host>",
        $replyTo !== '' ? 'Reply-To: ' . str_replace(["\r", "\n"], '', $replyTo) : null,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ]);
}

/** Send a plain-text email from the site. Returns true if handed to the mailer. */
function leads_mail(string $to, string $subject, string $text, string $replyTo = ''): bool {
    if ($to === '') return false;
    if (getenv('PAINEL_TEST')) {
        // Tests never send mail. A test that sets $GLOBALS['test_outbox'] to an array sees what would go out.
        if (!is_array($GLOBALS['test_outbox'] ?? null)) return false;
        $GLOBALS['test_outbox'][] = ['to' => $to, 'subject' => $subject, 'text' => $text];
        return true;
    }
    if (!function_exists('mail')) return false;
    $host = parse_url(SITE_URL, PHP_URL_HOST) ?: 'juliapamplonaphoto.com';
    return @mail($to, mb_encode_mimeheader($subject, 'UTF-8'), $text, implode("\r\n", leads_mail_headers($replyTo)), "-fno-reply@$host");
}

/** Email the request to the address set in the Painel. Returns true if handed to the mailer. */
function leads_notify(array $lead, string $serviceName): bool {
    $to = (string)(leads_settings()['leadsEmail'] ?? '');
    if ($to === '') return false;
    $rows = [
        'Nome' => $lead['name'], 'Email' => $lead['email'], 'Telefone' => $lead['phone'], 'Serviço' => $serviceName,
        'Pacote' => $lead['package'], 'Negócio / marca' => $lead['business'], 'Local' => $lead['place'], 'Data' => $lead['date'],
        'Pratos (aprox.)' => $lead['dishes'],
        'História de referência' => $lead['story'] ? SITE_URL . '/historias/' . $lead['story'] : '',
        'Origem' => $lead['source'],
        'Referência' => leads_reference($lead['id']),
    ];
    $text = "Novo pedido de orçamento no site.\n\n";
    foreach ($rows as $k => $v) if ($v !== '') $text .= "$k: $v\n";
    $text .= "\nMensagem:\n" . $lead['message'] . "\n\nResponda a este email para falar diretamente com " . $lead['name'] . ".\nVer no painel: " . SITE_URL . '/admin/#/pedidos/' . $lead['id'] . "\n";
    return leads_mail($to, 'Pedido de orçamento — ' . $serviceName . ' — ' . $lead['name'], $text, $lead['email']);
}
