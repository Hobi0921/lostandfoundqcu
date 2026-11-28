<?php
// ---- office ----
function sig_files(): array { return glob(dirname(__DIR__) . '/uploads/signatures/*') ?: []; }
function cleanup_sigs(array $before): void { foreach (array_diff(sig_files(), $before) as $f) @unlink($f); }
function release_form(array $o = []): array { return $o + ['full_name' => 'Loa Candaza', 'age' => 20, 'school_id' => '25-9002', 'id_checked' => true, 'signature' => png_url()]; }
function custody_id(PDO $db, string $name): int { return (int)one($db, 'SELECT c.custody_id FROM custody_record c JOIN item_report r USING (report_id) WHERE r.item_name = ?', [$name]); }

test('office: receiveItem stores custody with the locker and a 180 day deadline, once', function () {
    $db = fresh_db(); $jel = actor($db, 5); $id = rid($db, 'QCU ID with blue lanyard');
    assert_eq(action_receiveItem($db, $jel, ['reportId' => $id]), null);
    assert_eq(one($db, 'SELECT item_status FROM item_report WHERE report_id = ?', [$id]), 'in_custody');
    $c = $db->prepare('SELECT * FROM custody_record WHERE report_id = ?'); $c->execute([$id]); $c = $c->fetch();
    assert_eq([$c['storage_location'], (int)$c['received_by'], $c['disposal_status']], ['storage locker, New Academic Building', 5, 'retained']);
    assert_eq((int)one($db, 'SELECT retention_deadline = CURDATE() + INTERVAL 180 DAY FROM custody_record WHERE report_id = ?', [$id]), 1);
    assert_throws(fn() => action_receiveItem($db, $jel, ['reportId' => $id]), 400, 'This item was already received.');
    assert_throws(fn() => action_receiveItem($db, actor($db, 1), ['reportId' => $id]), 403, DENIED);
    assert_eq(action_itemForReceive($db, $jel, ['reportId' => $id])['ref'], 'F-0003');
    assert_throws(fn() => action_itemForReceive($db, $jel, ['reportId' => 999]), 404, 'That item no longer exists.');
});

test('office: reviewClaim approve, double review and own claim', function () {
    $db = fresh_db(); $kas = actor($db, 3);
    action_reviewClaim($db, $kas, ['claimId' => 1, 'decision' => 'approved', 'remarks' => '']);
    assert_eq(one($db, 'SELECT item_status FROM item_report WHERE report_id = 6'), 'awaiting_release');
    assert_throws(fn() => action_reviewClaim($db, $kas, ['claimId' => 1, 'decision' => 'approved']), 400, 'This claim was already reviewed.');
    $db->exec("INSERT INTO claim (report_id, claimant_id, claim_status, ownership_statement) VALUES (1, 3, 'pending', 'mine, honest')");
    $own = (int)$db->lastInsertId();
    assert_throws(fn() => action_reviewClaim($db, $kas, ['claimId' => $own, 'decision' => 'approved']), 400, "You can't review your own claim.");
    assert_throws(fn() => action_reviewClaim($db, actor($db, 4), ['claimId' => $own, 'decision' => 'maybe']), 400, 'Choose approve or reject.');
    assert_throws(fn() => action_reviewClaim($db, actor($db, 4), ['claimId' => $own, 'decision' => 'rejected', 'remarks' => 'no']), 400, 'Add a reason so the claimant knows why.');
    assert_throws(fn() => action_reviewClaim($db, actor($db, 5), ['claimId' => $own, 'decision' => 'approved']), 403, DENIED);
});

test('office: reviewClaim reject puts the item back in custody and tells the claimant', function () {
    $db = fresh_db();
    action_reviewClaim($db, actor($db, 3), ['claimId' => 1, 'decision' => 'rejected', 'remarks' => 'Answers do not match.']);
    assert_eq(one($db, 'SELECT item_status FROM item_report WHERE report_id = 6'), 'in_custody');
    assert_eq(one($db, "SELECT message FROM notification WHERE user_id = 1 AND notif_type = 'claim' ORDER BY notification_id DESC LIMIT 1"),
        'Your claim for "USB flash drive" was not approved. Reason: Answers do not match.');
});

test('office: releaseItem stores the signature and closes the case', function () {
    $db = fresh_db(); $before = sig_files();
    try {
        assert_throws(fn() => action_releaseItem($db, actor($db, 5), ['claimId' => 2, 'form' => release_form(['signature' => ''])]), 400, 'The claimant needs to sign before release.');
        assert_eq(action_releaseItem($db, actor($db, 5), ['claimId' => 2, 'form' => release_form()]), null);
        assert_eq([one($db, 'SELECT claim_status FROM claim WHERE claim_id = 2'), one($db, 'SELECT item_status FROM item_report WHERE report_id = 7'),
            one($db, 'SELECT disposal_status FROM custody_record WHERE report_id = 7')], ['released', 'returned', 'released']);
        $log = $db->query('SELECT * FROM retrieval_log WHERE claim_id = 2')->fetch();
        assert_eq([(int)$log['released_by'], $log['claimant_full_name']], [5, 'Loa Candaza']);
        assert_eq(preg_match('#^uploads/signatures/[0-9a-f]{32}\.png$#', $log['digital_signature']), 1);
        assert_eq(count(array_diff(sig_files(), $before)), 1);
        assert_throws(fn() => action_releaseItem($db, actor($db, 5), ['claimId' => 2, 'form' => release_form()]), 400, 'This claim is not ready for release.');
    } finally { cleanup_sigs($before); }
});

test('office: releaseItem validation leaves no files, and claimForRelease needs an approved claim', function () {
    $db = fresh_db(); $before = sig_files();
    assert_throws(fn() => action_releaseItem($db, actor($db, 5), ['claimId' => 2, 'form' => release_form(['age' => 5])]), 400, 'Enter a valid age.');
    assert_throws(fn() => action_releaseItem($db, actor($db, 5), ['claimId' => 2, 'form' => release_form(['id_checked' => false])]), 400, 'Confirm that you checked the ID in person.');
    assert_throws(fn() => action_releaseItem($db, actor($db, 5), ['claimId' => 2, 'form' => release_form(['signature' => 'data:image/jpeg;base64,AAAA'])]), 400, UPLOAD_ERROR);
    assert_eq(sig_files(), $before);
    assert_throws(fn() => action_releaseItem($db, actor($db, 1), ['claimId' => 2, 'form' => 5]), 403, DENIED);
    assert_throws(fn() => action_claimForRelease($db, actor($db, 5), ['claimId' => 1]), 400, 'This claim is not ready for release.');
    $r = action_claimForRelease($db, actor($db, 5), ['claimId' => 2]);
    assert_eq(array_keys($r['claimant']), ['first_name', 'last_name', 'school_id_no']);
    assert_eq($r['item']['custody']['storage_location'], 'storage locker, New Academic Building');
});

test('office: approveDisposal needs two different custodians after the deadline', function () {
    $db = fresh_db(); $cid = custody_id($db, 'Gray hoodie');
    assert_throws(fn() => action_approveDisposal($db, actor($db, 6), ['custodyId' => $cid]), 403, DENIED);
    assert_eq(action_approveDisposal($db, actor($db, 3), ['custodyId' => $cid]), 'first');
    assert_eq(one($db, 'SELECT disposal_status FROM custody_record WHERE custody_id = ?', [$cid]), 'pending_disposal');
    assert_throws(fn() => action_approveDisposal($db, actor($db, 3), ['custodyId' => $cid]), 400, 'A different custodian must give the second approval.');
    assert_eq(action_approveDisposal($db, actor($db, 4), ['custodyId' => $cid]), 'final');
    assert_eq([one($db, 'SELECT item_status FROM item_report WHERE item_name = ?', ['Gray hoodie']), (int)one($db, 'SELECT is_archived FROM item_report WHERE item_name = ?', ['Gray hoodie'])], ['disposed', 1]);
    assert_throws(fn() => action_approveDisposal($db, actor($db, 4), ['custodyId' => $cid]), 400, 'This item is no longer in storage.');
    $calc = custody_id($db, 'Casio scientific calculator');
    $d = one($db, 'SELECT retention_deadline FROM custody_record WHERE custody_id = ?', [$calc]);
    assert_throws(fn() => action_approveDisposal($db, actor($db, 3), ['custodyId' => $calc]), 400, 'The retention period ends on ' . date('M j, Y', strtotime($d)) . '.');
});

test('office: a trigger signal inside write_tx becomes a 400 with its own message', function () {
    $db = fresh_db();
    assert_throws(fn() => write_tx($db, actor($db, 3), fn() => $db->exec('UPDATE custody_record SET approved_by_one = 3, approved_by_two = 3 WHERE custody_id = 3')),
        400, 'A different custodian must give the second approval.');
    assert_eq($db->inTransaction(), false);
});

test('office: audit log shows trigger rows with the acting user, for the administrator only', function () {
    $db = fresh_db();
    action_receiveItem($db, actor($db, 5), ['reportId' => rid($db, 'QCU ID with blue lanyard')]);
    $log = action_auditLog($db, actor($db, 6), ['entity' => '']);
    $row = array_values(array_filter($log, fn($a) => $a['entity_name'] === 'custody_record' && $a['action_type'] === 'INSERT'))[0];
    assert_eq([(int)$row['user_id'], $row['actor']], [5, 'Jellica Fontanilla']);
    assert_eq(is_string($row['new_value']), true);
    assert_eq(action_auditLog($db, actor($db, 6), ['entity' => 'nothing']), []);
    assert_throws(fn() => action_auditLog($db, actor($db, 1), []), 403, DENIED);
    assert_throws(fn() => action_syncLog($db, actor($db, 3), []), 403, DENIED);
    assert_eq(action_syncLog($db, actor($db, 6), []), []);
});

test('office: queues, counts and hotspots have the shapes the screens read', function () {
    $db = fresh_db(); $kas = actor($db, 3);
    assert_eq(action_consoleCounts($db, actor($db, 5), []), ['turnovers' => 1, 'claims' => 1, 'releases' => 1, 'matches' => 1, 'disposals' => 1, 'signups' => 0]);
    assert_throws(fn() => action_consoleCounts($db, actor($db, 1), []), 403, DENIED);
    $reg = action_registry($db, actor($db, 5), []);
    assert_eq(count($reg), 7);
    $hood = array_values(array_filter($reg, fn($c) => $c['item']['item_name'] === 'Gray hoodie'))[0];
    assert_eq([$hood['daysLeft'], is_string($hood['receiver'])], [-10, true]);
    $dq = action_disposalQueue($db, $kas, []);
    assert_eq([$dq[0]['item']['item_name'], $dq[0]['daysLeft'], $dq[0]['approvedByMe'], $dq[0]['approverOne']], ['Gray hoodie', -10, false, null]);
    $h = action_hotspots($db, actor($db, 5), []);
    assert_eq(array_sum(array_map(fn($l) => $l['lost'] + $l['found'], $h['byLocation'])), 10);
    assert_eq([$h['closed'], $h['totalFound']], [1, 8]);
    assert_eq(array_sum(array_column($h['byCategory'], 'count')), 10);
    $rq = action_releaseQueue($db, actor($db, 5), []);
    assert_eq([count($rq['ready']), $rq['history'][0]['digital_signature']], [1, null]);
    assert_eq(count(action_turnoverQueue($db, actor($db, 5), [])), 1);
    $m = action_matches($db, $kas, []);
    assert_eq([count($m), $m[0]['lost']['item_name'], $m[0]['found']['item_name']], [1, 'Green tumbler', 'Green stainless tumbler']);
});

test('office: pendingClaims hides password hashes and proof paths', function () {
    $db = fresh_db();
    $db->exec("INSERT INTO claim_proof (claim_id, file_path) VALUES (1, 'uploads/proofs/" . str_repeat('a', 32) . ".png')");
    $c = action_pendingClaims($db, actor($db, 3), [])[0];
    assert_eq(array_keys($c['claimant']), ['user_id', 'first_name', 'last_name', 'school_id_no']);
    assert_eq($c['proofs'][0]['file_path'], 'api/file.php?kind=proof&id=1');
    assert_eq([count($c['answers']), $c['answers'][0]['question']['expected_answer'], $c['competing']], [2, 'SanDisk', 0]);
    assert_throws(fn() => action_pendingClaims($db, actor($db, 5), []), 403, DENIED);
});

test('office: setMatch confirms with a notification and handles it once', function () {
    $db = fresh_db(); $kas = actor($db, 3);
    assert_throws(fn() => action_setMatch($db, $kas, ['matchId' => 1, 'status' => 'x']), 400, 'Choose same item or not a match.');
    assert_eq(action_setMatch($db, $kas, ['matchId' => 1, 'status' => 'confirmed']), null);
    assert_eq(one($db, "SELECT message FROM notification WHERE user_id = 1 AND notif_type = 'match' ORDER BY notification_id DESC LIMIT 1"),
        'We think we have your "Green tumbler". Find F-0005 in Browse found items and file a claim.');
    assert_throws(fn() => action_setMatch($db, $kas, ['matchId' => 1, 'status' => 'dismissed']), 400, 'This suggestion was already handled.');
});

test('office: file_allowed follows the kind rules', function () {
    $db = fresh_db();
    assert_eq(file_allowed($db, actor($db, 1), 'signature', 1), null);
    assert_eq(file_allowed($db, actor($db, 5), 'signature', 1)['file_path'], '');
    assert_eq(file_allowed($db, null, 'signature', 1), null);
    $db->exec("INSERT INTO claim_proof (claim_id, file_path) VALUES (1, 'uploads/proofs/x.png')");
    assert_eq([file_allowed($db, actor($db, 1), 'proof', 1) !== null, file_allowed($db, actor($db, 2), 'proof', 1), file_allowed($db, actor($db, 3), 'proof', 1) !== null], [true, null, true]);
    $photoFor = function (int $report, string $path) use ($db): int { // ids are not fixed: the seed may already attach photos
        $db->prepare('INSERT INTO item_photo (report_id, file_path) VALUES (?, ?)')->execute([$report, $path]);
        return (int)$db->lastInsertId();
    };
    $hidden = $photoFor(9, 'uploads/items/x.png');
    $visible = $photoFor(1, 'uploads/items/y.png');
    assert_eq([file_allowed($db, actor($db, 2), 'item', $hidden), file_allowed($db, actor($db, 1), 'item', $hidden) !== null, file_allowed($db, actor($db, 3), 'item', $hidden) !== null], [null, true, true]);
    assert_eq(file_allowed($db, actor($db, 1), 'item', $visible) !== null, true);
    assert_eq(file_allowed($db, actor($db, 1), 'bogus', 1), null);
});
