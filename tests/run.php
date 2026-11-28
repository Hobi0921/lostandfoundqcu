<?php
if (PHP_SAPI !== 'cli') exit; // rebuilds the test DB; never over the web
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/../api/index.php';
require_once __DIR__ . '/../router.php';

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

test('seed: records match seedDemoData', function () {
    $db = fresh_db();
    $all = fn(string $sql) => array_map('array_values', $db->query($sql)->fetchAll());
    assert_eq($all('SELECT reporter_id, report_type, category_id, location_id, item_status FROM item_report ORDER BY report_id'), [
        [5, 'found', 9, 3, 'in_custody'], [4, 'found', 1, 2, 'in_custody'], [5, 'found', 2, 4, 'pending_surrender'], [5, 'found', 5, 1, 'in_custody'],
        [4, 'found', 7, 3, 'in_custody'], [3, 'found', 1, 2, 'claim_pending'], [5, 'found', 6, 4, 'awaiting_release'], [3, 'found', 8, 5, 'returned'],
        [1, 'lost', 7, 3, 'open'], [2, 'lost', 1, 4, 'open']], 'reports');
    assert_eq($all('SELECT report_id, expected_answer FROM verification_question ORDER BY question_id'),
        [[1, 'KM'], [2, 'tape'], [3, 'Mark Santos'], [4, 'Batch 2025'], [5, 'cat'], [6, 'SanDisk'], [6, 'CC105 Project'], [7, 'Ride safe']], 'questions');
    assert_eq($all('SELECT report_id, received_by, disposal_status FROM custody_record ORDER BY custody_id'),
        [[1, 3, 'retained'], [2, 3, 'retained'], [4, 5, 'retained'], [5, 4, 'retained'], [6, 3, 'retained'], [7, 5, 'retained'], [8, 3, 'released']], 'custody');
    assert_eq($all('SELECT report_id, claimant_id, claim_status, reviewed_by FROM claim ORDER BY claim_id'),
        [[6, 1, 'pending', null], [7, 2, 'approved', 3], [8, 1, 'released', 3]], 'claims');
    assert_eq($all('SELECT claim_id, question_id, submitted_answer, is_correct FROM claim_answer ORDER BY answer_id'),
        [[1, 6, 'Sandisk', 1], [1, 7, 'CC105 files', 0], [2, 8, 'Ride safe', 1]], 'answers');
    assert_eq($all('SELECT lost_report_id, found_report_id, match_score, match_status FROM match_suggestion'), [[9, 5, '0.82', 'suggested']], 'match');
    assert_eq($all('SELECT claim_id, released_by, claimant_full_name, claimant_age, claimant_school_id FROM retrieval_log'), [[3, 3, 'Ryan Laxamana', 20, '25-9001']], 'retrieval');
    assert_eq($all('SELECT user_id, notif_type, channel, report_id, claim_id FROM notification ORDER BY notification_id'), [
        [1, 'match', 'in_app', 5, null], [1, 'claim', 'in_app', null, 1], [2, 'claim', 'email', null, 2], [3, 'claim', 'in_app', null, 1], [4, 'claim', 'in_app', null, 1],
        [3, 'turnover', 'in_app', 3, null], [4, 'turnover', 'in_app', 3, null], [5, 'turnover', 'in_app', 3, null]], 'notifications');
    assert_eq($db->query('SELECT school_id_no FROM `user` ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN), ['25-9001', '25-9002', 'EMP-0107', 'EMP-0112', 'EMP-0230', 'EMP-0001'], 'school ids');
});
// ---- auth ----
$pw = fn(string $email) => config()['demo_passwords'][$email];
$ryan = 'laxamana.25-9001@qcu.edu.ph';

test('auth: correct password signs in with role and permissions', function () use ($pw, $ryan) {
    $db = fresh_db();
    $r = action_signIn($db, null, ['email' => $ryan, 'password' => $pw($ryan)]);
    assert_eq($r['user']['user_id'], 1);
    assert_eq($r['role'], 'Student');
    $c = $r['can']; sort($c);
    assert_eq($c, ['claim', 'logFound', 'myItems', 'reportLost']);
    assert_eq(array_key_exists('password_hash', $r['user']), false);
    assert_eq($_SESSION['user_id'], 1);
});

test('auth: wrong email and wrong password give the same message', function () use ($ryan) {
    $db = fresh_db();
    assert_throws(fn() => action_signIn($db, null, ['email' => $ryan, 'password' => 'nope']), 400, 'Wrong email or password.');
    assert_throws(fn() => action_signIn($db, null, ['email' => 'nobody@qcu.edu.ph', 'password' => 'nope']), 400, 'Wrong email or password.');
    assert_throws(fn() => action_signIn($db, null, ['email' => ['x'], 'password' => null]), 400, 'Wrong email or password.');
});

test('auth: five wrong tries lock the email for 15 minutes', function () use ($pw, $ryan) {
    $db = fresh_db();
    for ($i = 0; $i < 5; $i++) assert_throws(fn() => action_signIn($db, null, ['email' => $ryan, 'password' => 'bad']), 400, 'Wrong email or password.');
    assert_throws(fn() => action_signIn($db, null, ['email' => $ryan, 'password' => $pw($ryan)]), 429, 'Too many tries. Wait 15 minutes and try again.');
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.9'; // someone else on the tunnel
    $other = action_signIn($db, null, ['email' => $ryan, 'password' => $pw($ryan)])['user']['user_id'];
    unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_CF_CONNECTING_IP']);
    assert_eq($other, 1);
    $db->exec('UPDATE sign_in_attempt SET attempted_at = attempted_at - INTERVAL 16 MINUTE');
    assert_eq(action_signIn($db, null, ['email' => $ryan, 'password' => $pw($ryan)])['user']['user_id'], 1);
    assert_eq((int)$db->query('SELECT COUNT(*) FROM sign_in_attempt')->fetchColumn(), 0);
});

test('auth: email in any case signs in', function () use ($pw, $ryan) {
    $db = fresh_db();
    assert_eq(action_signIn($db, null, ['email' => ' LAXAMANA.25-9001@QCU.EDU.PH ', 'password' => $pw($ryan)])['user']['user_id'], 1);
});

test('auth: suspended account is refused after the right password', function () use ($pw, $ryan) {
    $db = fresh_db();
    $db->exec("UPDATE `user` SET account_status = 'suspended' WHERE user_id = 1");
    assert_throws(fn() => action_signIn($db, null, ['email' => $ryan, 'password' => $pw($ryan)]), 403, 'This account is suspended. Contact the MIS Office.');
    assert_throws(fn() => action_signIn($db, null, ['email' => $ryan, 'password' => 'bad']), 400, 'Wrong email or password.');
});

test('auth: can() and require_can()', function () {
    $db = fresh_db();
    assert_eq(can(actor($db, 6), 'approveDisposal'), false);
    assert_eq(can(actor($db, 3), 'approveDisposal'), true);
    assert_eq(can(null, 'claim'), false);
    assert_eq(can(actor($db, 3), 'nonsense'), false);
    assert_throws(fn() => require_can(null, 'claim'), 401, 'Sign in first.');
    assert_throws(fn() => require_can(actor($db, 1), 'auditLog'), 403, DENIED);
});

test('auth: actions_for_role pins the permission table', function () {
    $office = ['logFound', 'officeWork', 'seePrivate', 'reviewClaims', 'reviewMatches', 'viewDisposal'];
    $expect = [
        'Student' => ['reportLost', 'logFound', 'claim', 'myItems'],
        'Faculty/Staff' => ['reportLost', 'logFound', 'claim', 'myItems'],
        'Custodian' => [...$office, 'approveDisposal'],
        'Security Guard' => ['logFound', 'officeWork'],
        'Administrator' => [...$office, 'auditLog', 'reviewSignups', 'resetPasswords'],
    ];
    foreach ($expect as $role => $list) assert_eq(actions_for_role($role), $list, $role);
});

test('auth: cookie_secure', function () {
    assert_eq(cookie_secure(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'https']), true);
    assert_eq(cookie_secure(['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_PROTO' => 'https']), false);
    assert_eq(cookie_secure(['HTTPS' => 'on']), true);
    assert_eq(cookie_secure([]), false);
});

test('auth: stale session is cleared', function () {
    $db = fresh_db();
    $_SESSION = ['user_id' => 1, 'email' => 'someone.else@qcu.edu.ph'];
    assert_eq(current_actor($db), null);
    assert_eq($_SESSION, []);
    $_SESSION = ['user_id' => 1, 'email' => 'laxamana.25-9001@qcu.edu.ph'];
    assert_eq(current_actor($db)['role_name'], 'Student');
});

test('auth: handle_request guards', function () {
    $post = ['REQUEST_METHOD' => 'POST', 'QUERY_STRING' => 'action=me'];
    $nodb = fn() => throw new PDOException('down');
    assert_eq(handle_request($post, '', $nodb), [400, ['ok' => false, 'error' => 'Bad request.']]);
    $post['HTTP_X_IFIND'] = '1';
    assert_eq(handle_request(['REQUEST_METHOD' => 'GET'] + $post, '', $nodb)[0], 405);
    assert_eq(handle_request(['QUERY_STRING' => 'action[]=x'] + $post, '', $nodb)[0], 404);
    assert_eq(handle_request(['QUERY_STRING' => 'action=nope'] + $post, '', $nodb)[0], 404);
    assert_eq(handle_request($post, '"x"', $nodb)[0], 400);
    assert_eq(handle_request($post, '{bad', $nodb)[0], 400);
    $broken = fn() => throw new RuntimeException('config.php is missing.');
    assert_eq(handle_request($post, '{}', $broken), [500, ['ok' => false, 'error' => 'Something went wrong. Try again.']]);
    assert_eq(handle_request($post, '{}', $nodb), [503, ['ok' => false, 'error' => 'The database is not running. Start MySQL in XAMPP.']]);
});

test('auth: handle_request me and signOut', function () {
    $db = fresh_db();
    $post = ['REQUEST_METHOD' => 'POST', 'HTTP_X_IFIND' => '1', 'QUERY_STRING' => 'action=me', 'REMOTE_ADDR' => '127.0.0.1'];
    [$s, $p] = handle_request($post, '', fn() => $db);
    assert_eq([$s, $p['ok'], $p['data']['user'], $p['data']['can']], [200, true, null, []]);
    [$s, $p] = handle_request(['QUERY_STRING' => 'action=signOut'] + $post, '', fn() => $db);
    assert_eq([$s, $p], [200, ['ok' => true, 'data' => null]]);
});

// ---- router ----
test('site: index.html declares a favicon, so browsers do not request a missing /favicon.ico', function () {
    assert_eq((bool)preg_match('/<link[^>]+rel="icon"/', file_get_contents(__DIR__ . '/../index.html')), true);
});

test('router: private paths are blocked, public ones are not', function () {
    // Paths are given raw (as REQUEST_URI sends them); the router decodes once, like this.
    $blocked = ['/config.php', '/config.php::$DATA', '/config.php%3A%3A$DATA', '/GIT~1/config', '/SUPERP~1/x', '/CONFIG.PHP', '/Database/seed.php',
        '/database%5Cseed.php', '/x/..%2fconfig.php', '/x/..%5Cconfig.php', '//config.php', '//database//seed.php', '/config.php/extra',
        '/config.php.', '/config.php%20', '/.git/config', '/.env', '/%2ehidden/x', '/uploads/a.jpg', '/tests/run.php', '/api/lib/db.php',
        '/API/LIB/db.php', '/router.php', '/a%00b'];
    foreach ($blocked as $p) assert_eq(router_blocks(rawurldecode($p)), true, $p);
    foreach (['/', '/index.html', '/css/style.css', '/js/app.js', '/api/index.php', '/api/file.php'] as $p) assert_eq(router_blocks(rawurldecode($p)), false, $p);
});
require_once __DIR__ . '/../api/file.php';
require __DIR__ . "/student.php";
require __DIR__ . "/office.php";
require __DIR__ . "/signup.php";
require __DIR__ . "/password.php";
require __DIR__ . "/selfcheck.php";
exit(run_tests());
