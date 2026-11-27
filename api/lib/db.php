<?php
// Database access. Library code takes a PDO parameter; only entry points call db().
date_default_timezone_set('Asia/Manila'); // php.ini says Europe/Berlin; the database runs on +08:00

function config(?array $set = null): array { // $set is for tests only
    static $c;
    if ($set !== null) $c = $set;
    if ($c === null) {
        $f = __DIR__ . '/../../config.php';
        if (!is_file($f)) throw new RuntimeException('config.php is missing. Copy config.example.php to config.php.');
        $c = require $f;
    }
    return $c;
}

function db_connect(?string $dbname): PDO {
    $d = config()['db'];
    $dsn = "mysql:host={$d['host']};port={$d['port']};charset=utf8mb4" . ($dbname !== null ? ";dbname=$dbname" : '');
    return new PDO($dsn, $d['user'], $d['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+08:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
    ]);
}

function db(?string $name = null): PDO {
    static $pool = [];
    $name ??= config()['db']['name'];
    return $pool[$name] ??= db_connect($name);
}

/** Runs $fn as one audited write. Joins an open transaction (Task 5 wraps actions in one); otherwise owns its own. */
function write_tx(PDO $db, array $actor, callable $fn): mixed {
    set_audit_context($db, (int)$actor['user_id'], $_SERVER['REMOTE_ADDR'] ?? '');
    if ($db->inTransaction()) return run_signalled($fn);
    $db->beginTransaction();
    try {
        $r = run_signalled($fn);
        $db->commit();
        return $r;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** A trigger's SIGNAL (error 1644) carries a message meant for people; show it as a 400. Anything else passes through. */
function run_signalled(callable $fn): mixed {
    try { return $fn(); } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 1644) throw new ApiError(400, (string)$e->errorInfo[2]);
        throw $e;
    }
}
