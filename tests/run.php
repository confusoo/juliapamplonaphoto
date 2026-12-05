<?php
// Minimal test runner: php tests/run.php [filter]
// Each tests/test_*.php file runs with a fresh PAINEL_DATA directory.
putenv('PAINEL_TEST=1');
$GLOBALS['failures'] = 0;
$GLOBALS['passes'] = 0;

function eq($actual, $expected, string $msg = ''): void {
    if ($actual !== $expected) {
        throw new Exception(($msg ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}
function ok($cond, string $msg = 'assertion failed'): void {
    if (!$cond) throw new Exception($msg);
}
function fresh_data_dir(): string {
    $dir = sys_get_temp_dir() . '/painel-test-' . bin2hex(random_bytes(6));
    mkdir($dir, 0755, true);
    putenv("PAINEL_DATA=$dir");
    return $dir;
}

/** With PAINEL_DB_DSN set (MySQL/MariaDB), every test starts from empty tables. */
function db_test_fresh(): void {
    if (!getenv('PAINEL_DB_DSN')) return;
    $pdo = db();
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($tables as $t) $pdo->exec("DROP TABLE `$t`");
    foreach (glob(store_dir() . '/.db-schema-*') ?: [] as $stamp) unlink($stamp);
    db_reset();
}

$filter = $argv[1] ?? '';
$files = glob(__DIR__ . '/test_*.php');
foreach ($files as $file) {
    if ($filter && strpos(basename($file), $filter) === false) continue;
    $before = get_defined_functions()['user'];
    require_once $file;
    $tests = array_filter(array_diff(get_defined_functions()['user'], $before), fn($f) => str_starts_with($f, 'test_'));
    foreach ($tests as $test) {
        fresh_data_dir();
        if (function_exists('store_reset_cache')) store_reset_cache();
        if (function_exists('db_reset')) { db_reset(); db_test_fresh(); }
        try {
            $test();
            $GLOBALS['passes']++;
            echo "  ok   $test\n";
        } catch (Throwable $e) {
            $GLOBALS['failures']++;
            echo "  FAIL $test — " . $e->getMessage() . "\n";
        }
    }
}
echo "\n{$GLOBALS['passes']} passed, {$GLOBALS['failures']} failed\n";
exit($GLOBALS['failures'] ? 1 : 0);
