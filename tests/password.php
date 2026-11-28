<?php
// ---- password change and administrator reset ----
const RYAN_EMAIL = 'laxamana.25-9001@qcu.edu.ph';
const RYAN_PW = 'Lantern-ryan-48';

test('password: changing it needs the current one and a valid new one', function () {
    $db = fresh_db(); $ryan = actor($db, 1);
    assert_throws(fn() => action_changePassword($db, null, ['current' => RYAN_PW, 'new' => 'brand-new-pw-1']), 401, 'Sign in first.');
    assert_throws(fn() => action_changePassword($db, $ryan, ['current' => 'wrong', 'new' => 'brand-new-pw-1']), 400, 'Your current password is wrong.');
    assert_throws(fn() => action_changePassword($db, $ryan, ['current' => RYAN_PW, 'new' => 'short']), 400, 'Use a password of 8 to 72 characters.');
    assert_throws(fn() => action_changePassword($db, $ryan, ['current' => RYAN_PW, 'new' => str_repeat('x', 73)]), 400, 'Use a password of 8 to 72 characters.');
    assert_throws(fn() => action_changePassword($db, $ryan, ['current' => RYAN_PW, 'new' => RYAN_PW]), 400, 'Choose a different password.');
    action_changePassword($db, $ryan, ['current' => RYAN_PW, 'new' => 'brand-new-pw-1']);
    assert_eq(action_signIn($db, null, ['email' => RYAN_EMAIL, 'password' => 'brand-new-pw-1'])['role'], 'Student');
    assert_throws(fn() => action_signIn($db, null, ['email' => RYAN_EMAIL, 'password' => RYAN_PW]), 400, 'Wrong email or password.');
});

test('password: only an administrator resets, and only an active account that is not their own', function () {
    $db = fresh_db();
    foreach ([1, 3, 4, 5] as $uid) assert_throws(fn() => action_resetPassword($db, actor($db, $uid), ['email' => RYAN_EMAIL]), 403, DENIED);
    assert_throws(fn() => action_resetPassword($db, null, ['email' => RYAN_EMAIL]), 401, 'Sign in first.');
    $admin = actor($db, 6);
    assert_throws(fn() => action_resetPassword($db, $admin, ['email' => 'nobody@qcu.edu.ph']), 400, 'No active account has that email.');
    assert_throws(fn() => action_resetPassword($db, $admin, ['email' => $admin['institutional_email']]), 400, 'Change your own password from the menu instead.');
    $db->exec("UPDATE `user` SET account_status = 'pending' WHERE user_id = 1");
    assert_throws(fn() => action_resetPassword($db, $admin, ['email' => RYAN_EMAIL]), 400, 'No active account has that email.');
});

test('password: a reset gives a one-time password that must be replaced, and the replacement cannot be it', function () {
    $db = fresh_db(); $admin = actor($db, 6);
    $temp = action_resetPassword($db, $admin, ['email' => ' ' . strtoupper(RYAN_EMAIL) . ' '])['password'];
    assert_eq(strlen($temp) >= 12, true);
    assert_throws(fn() => action_signIn($db, null, ['email' => RYAN_EMAIL, 'password' => RYAN_PW]), 400, 'Wrong email or password.');
    $me = action_signIn($db, null, ['email' => RYAN_EMAIL, 'password' => $temp]);
    assert_eq((int)$me['user']['must_change_password'], 1);
    assert_throws(fn() => action_changePassword($db, actor($db, 1), ['current' => $temp, 'new' => $temp]), 400, 'Choose a different password.');
    action_changePassword($db, actor($db, 1), ['current' => $temp, 'new' => 'my-own-pw-123']);
    assert_eq((int)one($db, 'SELECT must_change_password FROM `user` WHERE user_id = 1'), 0);
    assert_eq((int)action_me($db, actor($db, 1), [])['user']['must_change_password'], 0);
});

test('password: a reset clears that email\'s lockout only (underscore is not a wildcard)', function () {
    $db = fresh_db(); $admin = actor($db, 6);
    $db->exec("UPDATE `user` SET institutional_email = 'ryan_l@qcu.edu.ph' WHERE user_id = 1");
    $put = $db->prepare('INSERT INTO sign_in_attempt (email) VALUES (?)');
    foreach (['ryan_l@qcu.edu.ph|1.1.1.1', 'ryan_l@qcu.edu.ph|2.2.2.2', 'ryanxl@qcu.edu.ph|1.1.1.1'] as $k) $put->execute([$k]);
    action_resetPassword($db, $admin, ['email' => 'ryan_l@qcu.edu.ph']);
    assert_eq(rows($db, 'SELECT email FROM sign_in_attempt'), [['email' => 'ryanxl@qcu.edu.ph|1.1.1.1']]);
});

test('password: while a new one is required, only me, signOut and changePassword work', function () {
    $db = fresh_db();
    action_resetPassword($db, actor($db, 6), ['email' => RYAN_EMAIL]);
    $_SESSION = ['user_id' => 1, 'email' => RYAN_EMAIL];
    $call = fn(string $a, string $body = '{}') => handle_request(['REQUEST_METHOD' => 'POST', 'HTTP_X_IFIND' => '1', 'QUERY_STRING' => "action=$a"], $body, fn() => $db);
    assert_eq($call('catalog')[0], 403);
    assert_eq($call('catalog')[1]['error'], 'Choose a new password first.');
    assert_eq($call('me')[0], 200);
    assert_eq($call('changePassword', '{"current":"x","new":"y"}')[1]['error'], 'Your current password is wrong.');
    assert_eq($call('signOut')[0], 200);
});
