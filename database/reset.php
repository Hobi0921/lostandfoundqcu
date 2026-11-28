<?php
require_once __DIR__ . '/../api/lib/db.php';
require_once __DIR__ . '/seed.php';

function reset_database(string $name): void {
    if (!in_array($name, [config()['db']['name'], config()['test_db_name']], true)) {
        throw new InvalidArgumentException("Refusing to reset '$name'.");
    }
    db_connect(null)->exec("CREATE DATABASE IF NOT EXISTS `$name`"); // so db($name) can connect on the first run
    $pdo = db($name);
    // DDL commits implicitly (and DROP on this same connection ends any open transaction), so no transaction here.
    $pdo->exec('SET SESSION lock_wait_timeout = 10');
    $pdo->exec("DROP DATABASE IF EXISTS `$name`");
    $pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$name`");
    $pdo->exec('SET @app_user_id = NULL, @app_ip = NULL');

    // DELIMITER is a mysql-client command, so split the file ourselves (comments first: one holds a ';').
    $sql = preg_replace('/--[^\n]*/', '', file_get_contents(__DIR__ . '/schema.sql'));
    [$head, $rest] = explode('DELIMITER //', $sql, 2);
    [$triggers, $tail] = explode('DELIMITER ;', $rest, 2);
    foreach ([...explode(';', $head), ...explode('//', $triggers), ...explode(';', $tail)] as $stmt) {
        if (trim($stmt) !== '') $pdo->exec($stmt);
    }
    seed($pdo);
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $name = config()['db']['name'];
    reset_database($name);
    $pdo = db($name);
    $n = fn(string $t) => $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    echo "Reset $name: " . $n('user') . ' accounts, ' . $n('item_report') . " reports.\n";
}
