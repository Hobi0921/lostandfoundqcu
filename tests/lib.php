<?php
require_once __DIR__ . '/../api/lib/db.php';
require_once __DIR__ . '/../database/reset.php';

if (config()['test_db_name'] === config()['db']['name']) throw new RuntimeException('test_db_name must differ from db.name.');

// Warnings (undefined keys and the like) fail the test instead of passing silently.
set_error_handler(fn($no, $str, $f, $l) => (error_reporting() & $no) ? throw new ErrorException($str, 0, $no, $f, $l) : false);

$GLOBALS['__tests'] = [];

function test(string $name, callable $fn): void { $GLOBALS['__tests'][] = [$name, $fn]; }

function assert_eq($actual, $expected, string $msg = ''): void {
    if ($actual !== $expected) {
        throw new RuntimeException(trim("$msg expected " . var_export($expected, true) . ', got ' . var_export($actual, true)));
    }
}

function assert_throws(callable $fn, int $status, string $message): void {
    try { $fn(); } catch (Throwable $e) {
        if ($e->getCode() === $status && $e->getMessage() === $message) return;
        throw new RuntimeException("expected $status '$message', got " . get_class($e) . ' ' . var_export($e->getCode(), true) . " '{$e->getMessage()}'");
    }
    throw new RuntimeException("expected $status '$message', but nothing was thrown");
}

/** Resets and returns the test database. Tests use only this PDO, never db() with no argument. */
function fresh_db(): PDO {
    reset_database(config()['test_db_name']);
    return db(config()['test_db_name']);
}

/** The user row plus role_name, with no password_hash. Task 2's current_actor returns this shape. */
function actor(PDO $db, int $userId): array {
    $st = $db->prepare('SELECT u.user_id, u.role_id, u.institutional_email, u.school_id_no, u.last_name, u.first_name, u.department, u.contact_no, u.account_status, u.date_registered, u.must_change_password, r.role_name
        FROM `user` u JOIN role r ON r.role_id = u.role_id WHERE u.user_id = ?');
    $st->execute([$userId]);
    return $st->fetch() ?: throw new RuntimeException("No user $userId");
}

function run_tests(): int {
    $pass = $fail = 0;
    foreach ($GLOBALS['__tests'] as [$name, $fn]) {
        $_SESSION = [];
        try { $fn(); $pass++; } catch (Throwable $e) {
            $fail++;
            echo "FAIL $name: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n";
        }
    }
    echo "$pass passed, $fail failed\n";
    return $fail ? 1 : 0;
}
