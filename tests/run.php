<?php
require_once __DIR__ . '/lib.php';

// ---- seed ----
$names = ['Black folding umbrella', 'Casio scientific calculator', 'QCU ID with blue lanyard', 'Gray hoodie', 'Green stainless tumbler',
    'USB flash drive', 'Motorcycle key with red keychain', 'Brown leather wallet', 'Green tumbler', 'Wireless earbuds case'];
$emails = ['laxamana.25-9001@qcu.edu.ph', 'candaza.25-9002@qcu.edu.ph', 'k.segarra@qcu.edu.ph', 'c.jimenez@qcu.edu.ph', 'j.fontanilla@qcu.edu.ph', 'r.labuni@qcu.edu.ph'];

test('seed: six demo accounts with ids and roles', function () use ($emails) {
    $db = fresh_db();
    $rows = $db->query('SELECT user_id, institutional_email, role_id FROM `user` ORDER BY user_id')->fetchAll();
    assert_eq(array_column($rows, 'institutional_email'), $emails);
    assert_eq(array_column($rows, 'user_id'), [1, 2, 3, 4, 5, 6]);
    assert_eq(array_column($rows, 'role_id'), [1, 1, 3, 3, 4, 5]);
});

test('seed: passwords verify against config', function () {
    $db = fresh_db();
    foreach ($db->query('SELECT institutional_email, password_hash FROM `user`') as $u) {
        assert_eq(password_verify(config()['demo_passwords'][$u['institutional_email']], $u['password_hash']), true, $u['institutional_email']);
    }
});

test('seed: row counts and report names', function () use ($names) {
    $db = fresh_db();
    $counts = ['item_report' => 10, 'verification_question' => 8, 'custody_record' => 7, 'claim' => 3, 'claim_answer' => 3,
        'retrieval_log' => 1, 'match_suggestion' => 1, 'notification' => 8, 'audit_log' => 0, 'sign_in_attempt' => 0];
    foreach ($counts as $t => $n) assert_eq((int)$db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(), $n, $t);
    assert_eq($db->query('SELECT item_name FROM item_report ORDER BY report_id')->fetchAll(PDO::FETCH_COLUMN), $names);
    assert_eq((int)$db->query('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()')->fetchColumn(), 8);
});

test('seed: hoodie overdue, key approved, flash drive pending', function () {
    $db = fresh_db();
    $one = fn(string $sql) => $db->query($sql)->fetchColumn();
    assert_eq((int)$one("SELECT c.retention_deadline < CURDATE() FROM custody_record c JOIN item_report r USING (report_id) WHERE r.item_name = 'Gray hoodie'"), 1);
    assert_eq($one("SELECT c.claim_status FROM claim c JOIN item_report r USING (report_id) WHERE r.item_name = 'Motorcycle key with red keychain'"), 'approved');
    assert_eq($one("SELECT c.claim_status FROM claim c JOIN item_report r USING (report_id) WHERE r.item_name = 'USB flash drive'"), 'pending');
});

test('seed: every custody record uses the storage locker', function () {
    $db = fresh_db();
    assert_eq($db->query('SELECT DISTINCT storage_location FROM custody_record')->fetchAll(PDO::FETCH_COLUMN), ['storage locker, New Academic Building']);
});

test('seed: reset refuses other databases and survives a second run', function () {
    assert_throws(fn() => reset_database('mysql'), 0, "Refusing to reset 'mysql'.");
    fresh_db();
    assert_eq((int)fresh_db()->query('SELECT COUNT(*) FROM `user`')->fetchColumn(), 6);
});

exit(run_tests());
