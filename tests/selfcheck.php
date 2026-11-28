<?php
// ---- self-check and demo reset ----
// Runs $fn with config overridden; ALWAYS pass the test database name when resetDemo is involved (never reset the real one).
function with_config(array $over, callable $fn): void {
    $saved = config();
    try { config(array_replace_recursive($saved, $over)); $fn(); } finally { config($saved); }
}
function counts(PDO $db): array {
    return array_map(fn($t) => (int)$db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(), ['user', 'claim', 'custody_record', 'audit_log', 'notification', 'sign_in_attempt', 'item_report']);
}

test('selfcheck: all 54 cases pass as Ryan and nothing changes', function () {
    with_config(['testing' => true], function () {
        $db = fresh_db(); $ryan = actor($db, 1);
        assert_eq(count(permission_cases($db)), 54);
        $_SESSION = ['user_id' => 1, 'email' => $ryan['institutional_email']]; $sess = $_SESSION;
        $before = counts($db);
        assert_eq(action_checkPermissions($db, $ryan, []), ['passed' => 54, 'failed' => []]);
        assert_eq(counts($db), $before);
        assert_eq($_SESSION, $sess);
        assert_eq($db->inTransaction(), false);
    });
});

test('selfcheck: the rollback is real, and failures are recorded', function () {
    $db = fresh_db(); $before = counts($db); $id = rid($db, 'QCU ID with blue lanyard');
    $cases = [
        ['label' => 'write', 'run' => fn() => denied(fn() => action_receiveItem($db, actor($db, 5), ['reportId' => $id]))],
        ['label' => 'boom', 'run' => fn() => throw new RuntimeException('secret sql text')],
    ];
    $db->beginTransaction();
    try { $r = run_permission_cases($db, $cases); } finally { $db->rollBack(); }
    assert_eq($r, ['passed' => 0, 'failed' => ['write', 'boom (Something went wrong. Try again.)']]);
    assert_eq(counts($db), $before);
    assert_eq(one($db, 'SELECT item_status FROM item_report WHERE report_id = ?', [$id]), 'pending_surrender');
    // without the rollback the write really lands (so the check above proves something)
    $db->beginTransaction();
    try { run_permission_cases($db, [$cases[0]]); assert_eq(counts($db) === $before, false); } finally { $db->rollBack(); }
});

test('selfcheck: checkPermissions refuses to join an open transaction', function () {
    $db = fresh_db();
    $db->beginTransaction();
    try { assert_throws(fn() => action_checkPermissions($db, actor($db, 1), []), 0, 'A transaction is already open.'); } finally { $db->rollBack(); }
});

test('selfcheck: resetDemo is Administrator only, and needs a session', function () {
    with_config(['testing' => true, 'db' => ['name' => config()['test_db_name']]], function () {
        $db = fresh_db();
        assert_throws(fn() => action_resetDemo($db, actor($db, 3), []), 403, DENIED);
        assert_throws(fn() => action_resetDemo($db, null, []), 401, 'Sign in first.');
    });
});

test('selfcheck: with testing off both actions are 404, even as Reese', function () {
    with_config(['testing' => false, 'db' => ['name' => config()['test_db_name']]], function () {
        $db = fresh_db(); $reese = actor($db, 6);
        assert_throws(fn() => action_checkPermissions($db, $reese, []), 404, 'Not found.');
        assert_throws(fn() => action_resetDemo($db, $reese, []), 404, 'Not found.');
    });
});

test('selfcheck: resetDemo restores the seed and ends the session', function () {
    with_config(['testing' => true, 'db' => ['name' => config()['test_db_name']]], function () {
        $db = fresh_db();
        $db->exec("INSERT INTO notification (user_id, notif_type, channel, message) VALUES (1, 'claim', 'in_app', 'x')");
        $_SESSION = ['user_id' => 6, 'email' => 'r.labuni@qcu.edu.ph'];
        assert_eq(action_resetDemo($db, actor($db, 6), []), null);
        assert_eq($_SESSION, []);
        assert_eq((int)$db->query('SELECT COUNT(*) FROM notification')->fetchColumn(), 8);
    });
});
