<?php
// ---- sign-up ----
function id_files(): array { return glob(dirname(__DIR__) . '/uploads/ids/*') ?: []; }
function cleanup_ids(array $before): void { foreach (array_diff(id_files(), $before) as $f) @unlink($f); }
function signup_in(array $o = []): array {
    return $o + ['email' => 'new.student@qcu.edu.ph', 'firstName' => 'Nina', 'lastName' => 'Reyes', 'schoolId' => '25-1234', 'department' => 'BSIT',
        'password' => 'long-enough-1', 'photo' => ['dataUrl' => png_url()]];
}
const NEW_EMAIL_ID = "SELECT user_id FROM `user` WHERE institutional_email = 'new.student@qcu.edu.ph'";

test('signup: creates a pending Student with a hashed password and a stored ID photo', function () {
    $db = fresh_db(); $before = id_files();
    try {
        assert_eq(action_signUp($db, null, signup_in()), null);
        $u = $db->query("SELECT u.*, r.role_name FROM `user` u JOIN role r USING (role_id) WHERE institutional_email = 'new.student@qcu.edu.ph'")->fetch();
        assert_eq([$u['role_name'], $u['account_status'], $u['school_id_no']], ['Student', 'pending', '25-1234']);
        assert_eq(password_verify('long-enough-1', $u['password_hash']), true);
        assert_eq(str_starts_with($u['school_id_photo'], 'uploads/ids/'), true);
        assert_eq(is_file(dirname(__DIR__) . '/' . $u['school_id_photo']), true);
    } finally { cleanup_ids($before); }
});

test('signup: a role in the request is ignored and bad input is refused', function () {
    $db = fresh_db(); $before = id_files();
    try {
        action_signUp($db, null, signup_in(['role' => 'Administrator', 'role_id' => 5, 'account_status' => 'active']));
        assert_eq(one($db, "SELECT CONCAT(r.role_name, '/', u.account_status) FROM `user` u JOIN role r USING (role_id) WHERE institutional_email = 'new.student@qcu.edu.ph'"), 'Student/pending');
        $a = ['email' => 'a@qcu.edu.ph'];
        assert_throws(fn() => action_signUp($db, null, signup_in(['email' => 'x@gmail.com'])), 400, 'Use your @qcu.edu.ph email.');
        assert_throws(fn() => action_signUp($db, null, signup_in(['email' => 'a b@qcu.edu.ph'])), 400, 'Use your @qcu.edu.ph email.');
        assert_throws(fn() => action_signUp($db, null, signup_in($a + ['firstName' => ' '])), 400, 'Enter your first and last name.');
        assert_throws(fn() => action_signUp($db, null, signup_in($a + ['schoolId' => 'abc'])), 400, 'Enter your school ID number, like 25-9001.');
        assert_throws(fn() => action_signUp($db, null, signup_in($a + ['password' => 'short'])), 400, 'Use a password of 8 to 72 characters.');
        assert_throws(fn() => action_signUp($db, null, signup_in($a + ['password' => str_repeat('x', 73)])), 400, 'Use a password of 8 to 72 characters.');
        assert_throws(fn() => action_signUp($db, null, signup_in($a + ['photo' => null])), 400, 'Add a photo of your school ID.');
        assert_throws(fn() => action_signUp($db, null, signup_in($a + ['photo' => ['dataUrl' => 'data:text/plain;base64,AAAA']])), 400, UPLOAD_ERROR);
        assert_eq((int)one($db, "SELECT COUNT(*) FROM `user` WHERE institutional_email = 'a@qcu.edu.ph'"), 0);
        assert_eq(count(id_files()) - count($before), 1, 'only the one good sign-up kept a photo');
    } finally { cleanup_ids($before); }
});

test('signup: an email that already has an account is refused, in any case', function () {
    $db = fresh_db(); $before = id_files();
    try {
        assert_throws(fn() => action_signUp($db, null, signup_in(['email' => 'LAXAMANA.25-9001@QCU.EDU.PH'])), 400, 'That email already has an account.');
        assert_eq(count(id_files()), count($before));
    } finally { cleanup_ids($before); }
});

test('signup: five tries an hour from one address, then 429', function () {
    $db = fresh_db(); $before = id_files();
    try {
        for ($i = 0; $i < 5; $i++) assert_throws(fn() => action_signUp($db, null, signup_in(['email' => 'laxamana.25-9001@qcu.edu.ph'])), 400, 'That email already has an account.');
        assert_throws(fn() => action_signUp($db, null, signup_in()), 429, 'Too many sign-up tries. Wait an hour and try again.');
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.50'; // someone else on the tunnel
        action_signUp($db, null, signup_in());
        assert_eq((int)one($db, 'SELECT COUNT(*) FROM `user` WHERE account_status = ?', ['pending']), 1);
    } finally { unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_CF_CONNECTING_IP']); cleanup_ids($before); }
});

test('signup: a pending account cannot sign in until approved', function () {
    $db = fresh_db(); $before = id_files();
    try {
        action_signUp($db, null, signup_in());
        $creds = ['email' => 'new.student@qcu.edu.ph', 'password' => 'long-enough-1'];
        assert_throws(fn() => action_signIn($db, null, $creds), 403, 'Your account is waiting for approval from the MIS Office.');
        assert_throws(fn() => action_signIn($db, null, ['password' => 'nope'] + $creds), 400, 'Wrong email or password.');
        action_reviewSignup($db, actor($db, 6), ['userId' => (int)one($db, NEW_EMAIL_ID), 'decision' => 'approved']);
        assert_eq(action_signIn($db, null, $creds)['role'], 'Student');
    } finally { cleanup_ids($before); }
});

test('signup: only an administrator lists and reviews requests, and each is reviewed once', function () {
    $db = fresh_db(); $before = id_files();
    try {
        action_signUp($db, null, signup_in());
        $id = (int)one($db, NEW_EMAIL_ID);
        foreach ([1, 3, 4, 5] as $uid) {
            assert_throws(fn() => action_pendingSignups($db, actor($db, $uid), []), 403, DENIED);
            assert_throws(fn() => action_reviewSignup($db, actor($db, $uid), ['userId' => $id, 'decision' => 'approved']), 403, DENIED);
        }
        $list = action_pendingSignups($db, actor($db, 6), []);
        assert_eq(array_keys($list[0]), ['user_id', 'first_name', 'last_name', 'institutional_email', 'school_id_no', 'department', 'date_registered', 'same_id_name', 'same_id_status'], 'no hash, no photo path');
        assert_eq([$list[0]['same_id_name'], $list[0]['same_id_status']], [null, null]);
        assert_eq(action_consoleCounts($db, actor($db, 6), [])['signups'], 1);
        assert_throws(fn() => action_reviewSignup($db, actor($db, 6), ['userId' => $id, 'decision' => 'maybe']), 400, 'Choose approve or reject.');
        assert_throws(fn() => action_reviewSignup($db, actor($db, 6), ['userId' => 1, 'decision' => 'approved']), 400, 'That request was already reviewed.');
        action_reviewSignup($db, actor($db, 6), ['userId' => $id, 'decision' => 'approved']);
        assert_throws(fn() => action_reviewSignup($db, actor($db, 6), ['userId' => $id, 'decision' => 'rejected']), 400, 'That request was already reviewed.');
        assert_eq(one($db, 'SELECT account_status FROM `user` WHERE user_id = ?', [$id]), 'active');
    } finally { cleanup_ids($before); }
});

test('signup: a request using an existing school ID number is flagged with that account', function () {
    $db = fresh_db(); $before = id_files();
    try {
        action_signUp($db, null, signup_in(['schoolId' => '25-9001']));
        $r = action_pendingSignups($db, actor($db, 6), [])[0];
        assert_eq([$r['same_id_name'], $r['same_id_status']], ['Ryan Laxamana', 'active']);
        $db->exec("UPDATE `user` SET account_status = 'suspended' WHERE user_id = 1");
        assert_eq(action_pendingSignups($db, actor($db, 6), [])[0]['same_id_status'], 'suspended');
    } finally { cleanup_ids($before); }
});

test('signup: rejecting deletes the request and its photo, and the email is free again', function () {
    $db = fresh_db(); $before = id_files();
    try {
        action_signUp($db, null, signup_in());
        $row = $db->query("SELECT user_id, school_id_photo FROM `user` WHERE institutional_email = 'new.student@qcu.edu.ph'")->fetch();
        action_reviewSignup($db, actor($db, 6), ['userId' => (int)$row['user_id'], 'decision' => 'rejected']);
        assert_eq((int)one($db, 'SELECT COUNT(*) FROM `user` WHERE user_id = ?', [$row['user_id']]), 0);
        assert_eq(is_file(dirname(__DIR__) . '/' . $row['school_id_photo']), false);
        action_signUp($db, null, signup_in());
    } finally { cleanup_ids($before); }
});

test('signup: only an administrator can open the ID photo', function () {
    $db = fresh_db(); $before = id_files();
    try {
        action_signUp($db, null, signup_in());
        $id = (int)one($db, NEW_EMAIL_ID);
        assert_eq(str_starts_with(file_allowed($db, actor($db, 6), 'idphoto', $id)['file_path'], 'uploads/ids/'), true);
        foreach ([1, 4, 5] as $uid) assert_eq(file_allowed($db, actor($db, $uid), 'idphoto', $id), null);
        assert_eq(file_allowed($db, null, 'idphoto', $id), null);
    } finally { cleanup_ids($before); }
});
