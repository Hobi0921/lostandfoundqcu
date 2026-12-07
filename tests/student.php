<?php
// ---- student ----
function png_url(): string { return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='; }
function one(PDO $db, string $sql, array $a = []) { $s = $db->prepare($sql); $s->execute($a); return $s->fetchColumn(); }
function lost_payload(PDO $db, array $o = []): array {
    return $o + ['report_type' => 'lost', 'item_name' => 'Green tumbler', 'category_id' => (int)one($db, "SELECT category_id FROM item_category WHERE category_name = 'Tumblers and bottles'"),
        'location_id' => (int)one($db, "SELECT location_id FROM campus_location WHERE building_name LIKE 'Belmonte%'"), 'date_occurred' => date('c'), 'item_description' => 'Green stainless tumbler'];
}
function rid(PDO $db, string $name): int { return (int)one($db, 'SELECT report_id FROM item_report WHERE item_name = ? ORDER BY report_id LIMIT 1', [$name]); }
function upload_files(): array { return glob(dirname(__DIR__) . '/uploads/items/*') ?: []; }

test('student: catalog lists the six found items and searches by substring', function () {
    $db = fresh_db(); $ryan = actor($db, 1);
    $names = array_column(action_catalog($db, $ryan, []), 'item_name');
    sort($names);
    assert_eq($names, ['Black folding umbrella', 'Casio scientific calculator', 'Gray hoodie', 'Green stainless tumbler', 'QCU ID with blue lanyard', 'USB flash drive']);
    assert_eq(array_column(action_catalog($db, $ryan, ['q' => 'umbrella']), 'item_name'), ['Black folding umbrella']);
    assert_eq(action_catalog($db, $ryan, ['q' => '%']), []);
    assert_eq(action_catalog($db, $ryan, ['q' => '_']), []);
});

test('student: item hides private details from other students', function () {
    $db = fresh_db(); $ryan = actor($db, 1);
    $u = action_item($db, $ryan, ['id' => rid($db, 'Black folding umbrella')]);
    foreach (['distinguishing_marks', 'reporter_id'] as $k) assert_eq(array_key_exists($k, $u), false, $k);
    assert_eq([$u['custody'], $u['reporter']], [null, null]);
    assert_eq(array_key_exists('expected_answer', $u['questions'][0]), false);
    assert_eq(array_key_exists('distinguishing_marks', action_item($db, $ryan, ['id' => rid($db, 'Green tumbler')])), true);
    assert_throws(fn() => action_item($db, $ryan, ['id' => rid($db, 'Wireless earbuds case')]), 403, DENIED);
    assert_throws(fn() => action_item($db, $ryan, ['id' => 'x']), 404, 'That item no longer exists.');
});

test('student: item shows private details and the answer key to guards, not to students', function () {
    $db = fresh_db(); $id = rid($db, 'Motorcycle key with red keychain');
    $s = action_item($db, actor($db, 1), ['id' => $id]);
    assert_eq(array_key_exists('distinguishing_marks', $s), false);
    assert_eq(array_key_exists('expected_answer', $s['questions'][0]), false);
    $g = action_item($db, actor($db, 5), ['id' => $id]);
    assert_eq(array_key_exists('distinguishing_marks', $g), true);
    assert_eq($g['custody'] !== null, true);
    assert_eq($g['questions'][0]['expected_answer'], 'Ride safe');
    assert_eq(action_item($db, actor($db, 3), ['id' => $id])['questions'][0]['expected_answer'], 'Ride safe');
});

test('student: fileReport permission, validation and a matched lost report', function () {
    $db = fresh_db();
    assert_throws(fn() => action_fileReport($db, actor($db, 5), ['report_type' => 'lost', 'item_name' => 'Test bag']), 403, DENIED);
    assert_throws(fn() => action_fileReport($db, actor($db, 1), lost_payload($db, ['report_type' => 'found', 'location_details' => 'Room 1'])), 400, 'Add at least one verification question for a found item.');
    assert_throws(fn() => action_fileReport($db, actor($db, 2), lost_payload($db, ['date_occurred' => 'tomorrow'])), 400, 'Add the date.');
    $r = action_fileReport($db, actor($db, 2), lost_payload($db));
    assert_eq($r['item_status'], 'open');
    $found = rid($db, 'Green stainless tumbler');
    assert_eq((int)one($db, 'SELECT COUNT(*) FROM match_suggestion WHERE lost_report_id = ? AND found_report_id = ?', [$r['report_id'], $found]), 1);
    assert_eq((int)one($db, "SELECT COUNT(*) FROM notification WHERE user_id = 2 AND notif_type = 'match' AND report_id = ?", [$found]), 1);
    assert_eq((int)one($db, "SELECT user_id FROM audit_log WHERE entity_name = 'item_report' AND action_type = 'INSERT' ORDER BY audit_id DESC LIMIT 1"), 2);
});

test('student: fileReport joins an outer transaction and a bad photo leaves no files', function () {
    $db = fresh_db();
    $before = (int)one($db, 'SELECT COUNT(*) FROM item_report');
    $files = upload_files();
    $db->beginTransaction();
    action_fileReport($db, actor($db, 2), lost_payload($db));
    $db->rollBack();
    assert_eq((int)one($db, 'SELECT COUNT(*) FROM item_report'), $before);
    $bad = [['dataUrl' => png_url()], ['dataUrl' => 'data:image/png;base64,AAAA']];
    assert_throws(fn() => action_fileReport($db, actor($db, 2), lost_payload($db, ['photos' => $bad])), 400, 'Only JPG, PNG or WebP images up to 2 MB.');
    assert_eq(upload_files(), $files);
});

test('student: a photo is stored and served by path', function () {
    $db = fresh_db();
    $files = upload_files();
    $r = action_fileReport($db, actor($db, 2), lost_payload($db, ['photos' => [['dataUrl' => png_url()]]]));
    assert_eq(count(upload_files()), count($files) + 1);
    $v = report_view($db, $r, actor($db, 2));
    assert_eq($v['photos'][0]['file_path'], 'api/file.php?kind=item&id=' . $v['photos'][0]['photo_id']);
    foreach (array_diff(upload_files(), $files) as $f) unlink($f);
});

test('student: round_score matches JavaScript', function () {
    assert_eq(round_score(0.285), 0.28);
    assert_eq(round_score(0.82), 0.82);
});

test('student: syncBuffered logs the sync', function () {
    $db = fresh_db();
    action_syncBuffered($db, actor($db, 2), ['uuid' => 'u', 'device_id' => 'd1', 'queued_at' => 'junk', 'payload' => lost_payload($db)]);
    assert_eq(one($db, 'SELECT sync_status FROM offline_sync_log'), 'synced');
    assert_eq(json_decode(one($db, 'SELECT payload FROM offline_sync_log'), true)['photos'], '0 photo(s)');
});

test('student: answer_matches rejects padding, fragments and empty keys', function () {
    assert_eq(answer_matches('K.M.', 'KM'), true);
    assert_eq(answer_matches('Santos', 'Mark Santos'), true);
    assert_eq(answer_matches('my initials KM', 'KM'), false);
    assert_eq(answer_matches('san', 'Mark Santos'), false);
    assert_eq(answer_matches('202', 'Batch 2025'), false);
    assert_eq(answer_matches('anything', 'ñ'), false);
    assert_eq(answer_matches(str_repeat('x', 200) . 'km', 'KM'), false);
});

test('student: fileClaim', function () {
    $db = fresh_db(); $um = rid($db, 'Black folding umbrella');
    assert_throws(fn() => action_fileClaim($db, actor($db, 3), ['reportId' => $um, 'answers' => [], 'statement' => '']), 403, DENIED);
    $in = ['reportId' => $um, 'answers' => [1 => 'K.M.'], 'statement' => str_repeat('x', 40), 'proofs' => []];
    $c = action_fileClaim($db, actor($db, 1), $in);
    assert_eq((int)one($db, 'SELECT is_correct FROM claim_answer WHERE claim_id = ?', [$c['claim_id']]), 1);
    assert_eq(one($db, 'SELECT item_status FROM item_report WHERE report_id = ?', [$um]), 'claim_pending');
    $who = $db->prepare('SELECT user_id FROM notification WHERE claim_id = ? ORDER BY user_id');
    $who->execute([$c['claim_id']]);
    assert_eq(array_map('intval', $who->fetchAll(PDO::FETCH_COLUMN)), [1, 3, 4, 5, 6]);
    assert_throws(fn() => action_fileClaim($db, actor($db, 1), $in), 400, 'You already have a claim in review for this item.');
    assert_eq(action_myActiveClaim($db, actor($db, 1), ['reportId' => $um])['claim_id'], $c['claim_id']);
});

test('student: self-only reads and notifications', function () {
    $db = fresh_db(); $ryan = actor($db, 1);
    foreach (['action_myActivity', 'action_notifications', 'action_unreadCount'] as $f) assert_throws(fn() => $f($db, $ryan, ['userId' => 2]), 403, DENIED);
    assert_eq(is_array(action_myActivity($db, actor($db, 3), ['userId' => 3])['reports']), true);
    $n = action_unreadCount($db, $ryan, ['userId' => 1]);
    assert_eq($n > 0, true);
    action_markRead($db, $ryan, ['ids' => [action_notifications($db, $ryan, ['userId' => 1])[0]['notification_id'], 'x', 9999]]);
    assert_eq(action_unreadCount($db, $ryan, ['userId' => 1]), $n - 1);
    action_markAllRead($db, $ryan, []);
    assert_eq(action_unreadCount($db, $ryan, ['userId' => 1]), 0);
});

test('student: save_upload rejects php disguised as an image and writes nothing', function () {
    $n = upload_files();
    assert_throws(fn() => save_upload('data:image/jpeg;base64,' . base64_encode('<?php echo 1;'), 'items', ['image/jpeg', 'image/png', 'image/webp']), 400, 'Only JPG, PNG or WebP images up to 2 MB.');
    assert_eq(upload_files(), $n);
});

test('student: iso_dates rewrites datetimes only', function () {
    assert_eq(iso_dates(['a' => ['2026-11-24 16:44:26', '2026-11-24', 'x']]), ['a' => ['2026-11-24T16:44:26+08:00', '2026-11-24', 'x']]);
});

