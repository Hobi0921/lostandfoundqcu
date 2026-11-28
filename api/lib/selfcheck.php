<?php
// "Check permissions" (Testing tools): ports runPermissionCheck from js/demo-data.js. Actors are passed straight to the actions; $_SESSION is never touched.
class CheckFailed extends Exception {}

function denied(callable $fn): void {
    try { $fn(); } catch (Throwable $e) {
        if ($e instanceof ApiError && $e->getCode() === 403 && $e->getMessage() === DENIED) return;
    }
    throw new CheckFailed();
}

function allowed(callable $fn, callable $pred): void {
    if (!$pred($fn())) throw new CheckFailed();
}

function permission_cases(PDO $db): array {
    $one = function (string $sql, array $a = []) use ($db): int { $st = $db->prepare($sql); $st->execute($a); return (int)$st->fetchColumn(); }; // 0 when missing
    $rid = fn(string $n) => $one('SELECT report_id FROM item_report WHERE item_name = ? ORDER BY report_id LIMIT 1', [$n]);
    $cid = fn(string $n) => $one('SELECT custody_id FROM custody_record WHERE report_id = ? ORDER BY custody_id LIMIT 1', [$rid($n)]);
    $clid = fn(string $n) => $one('SELECT claim_id FROM claim WHERE report_id = ? ORDER BY claim_id LIMIT 1', [$rid($n)]);
    $matchId = $one('SELECT match_id FROM match_suggestion WHERE found_report_id = ? ORDER BY match_id LIMIT 1', [$rid('Green stainless tumbler')]);
    $umbrella = $rid('Black folding umbrella'); $key = $rid('Motorcycle key with red keychain');
    $hoodie = $cid('Gray hoodie'); $flash = $clid('USB flash drive'); $keyClaim = $clid('Motorcycle key with red keychain');
    $lost = ['report_type' => 'lost', 'category_id' => $one('SELECT category_id FROM item_category WHERE category_name = ?', ['Bags']),
        'location_id' => $one('SELECT location_id FROM campus_location WHERE building_name = ?', ['Open Grounds (OG)']), 'date_occurred' => date('c'), 'item_name' => 'Test bag'];
    $claimIn = ['reportId' => $umbrella, 'answers' => [], 'statement' => str_repeat('x', 40), 'proofs' => []];
    $uid = fn(string $role, int $n = 0) => $one('SELECT u.user_id FROM `user` u JOIN role r USING (role_id) WHERE r.role_name = ? ORDER BY u.user_id LIMIT 1 OFFSET ' . $n, [$role]);
    $ryan = $uid('Student'); $loa = $uid('Student', 1); $jellica = $uid('Security Guard'); $kasther = $uid('Custodian'); $reese = $uid('Administrator');

    $other = ['userId' => $loa];
    $review = ['claimId' => $flash, 'decision' => 'rejected', 'remarks' => 'check'];
    $match = ['matchId' => $matchId, 'status' => 'dismissed'];
    $dispose = ['custodyId' => $hoodie];
    $sync = ['payload' => $lost, 'device_id' => 'check', 'queued_at' => date('c')];
    $blocked = [
        $ryan => ['myActivity(Loa)' => ['myActivity', $other], 'notifications(Loa)' => ['notifications', $other], 'unreadCount(Loa)' => ['unreadCount', $other],
            "item(Loa's lost earbuds case)" => ['item', ['id' => $rid('Wireless earbuds case')]], 'turnoverQueue()' => ['turnoverQueue', []], 'registry()' => ['registry', []],
            'pendingClaims()' => ['pendingClaims', []], 'releaseQueue()' => ['releaseQueue', []], 'matches()' => ['matches', []], 'disposalQueue()' => ['disposalQueue', []],
            'hotspots()' => ['hotspots', []], 'consoleCounts()' => ['consoleCounts', []], 'syncLog()' => ['syncLog', []], 'auditLog()' => ['auditLog', []],
            'receiveItem(QCU ID)' => ['receiveItem', ['reportId' => $rid('QCU ID with blue lanyard')]],
            'reviewClaim(flash drive)' => ['reviewClaim', $review], 'releaseItem(motorcycle key)' => ['releaseItem', ['claimId' => $keyClaim, 'form' => []]],
            'setMatch(tumbler)' => ['setMatch', $match], 'approveDisposal(hoodie)' => ['approveDisposal', $dispose],
            'pendingSignups()' => ['pendingSignups', []], 'reviewSignup(Loa)' => ['reviewSignup', ['userId' => $loa, 'decision' => 'approved']], 'resetPassword()' => ['resetPassword', ['email' => 'x@qcu.edu.ph']]],
        $jellica => ['pendingClaims()' => ['pendingClaims', []], 'matches()' => ['matches', []], 'disposalQueue()' => ['disposalQueue', []],
            'reviewClaim(flash drive)' => ['reviewClaim', $review], 'setMatch(tumbler)' => ['setMatch', $match], 'approveDisposal(hoodie)' => ['approveDisposal', $dispose],
            'auditLog()' => ['auditLog', []], 'pendingSignups()' => ['pendingSignups', []], 'resetPassword()' => ['resetPassword', ['email' => 'x@qcu.edu.ph']], 'fileClaim(umbrella)' => ['fileClaim', $claimIn], 'fileReport(lost)' => ['fileReport', $lost], 'syncBuffered(lost)' => ['syncBuffered', $sync]],
        $kasther => ['auditLog()' => ['auditLog', []], 'pendingSignups()' => ['pendingSignups', []], 'resetPassword()' => ['resetPassword', ['email' => 'x@qcu.edu.ph']], 'fileClaim(umbrella)' => ['fileClaim', $claimIn], 'fileReport(lost)' => ['fileReport', $lost]],
        $reese => ['approveDisposal(hoodie)' => ['approveDisposal', $dispose], 'fileClaim(umbrella)' => ['fileClaim', $claimIn], 'fileReport(lost)' => ['fileReport', $lost]],
    ];
    $ok = fn($v) => true;
    // array_key_exists, not isset: a leaked key holding null must still fail.
    $allowed = [
        $ryan => ['item(umbrella)' => ['item', ['id' => $umbrella], fn($i) => !array_key_exists('distinguishing_marks', $i) && array_key_exists('custody', $i) && $i['custody'] === null && array_key_exists('reporter', $i) && $i['reporter'] === null && !array_key_exists('reporter_id', $i)],
            'item(Green tumbler)' => ['item', ['id' => $rid('Green tumbler')], fn($i) => array_key_exists('distinguishing_marks', $i)]],
        $jellica => ['item(motorcycle key)' => ['item', ['id' => $key], fn($i) => !array_key_exists('distinguishing_marks', $i) && isset($i['questions'][0]) && !array_key_exists('expected_answer', $i['questions'][0])
                && ($i['custody'] ?? null) !== null && ($i['reporter'] ?? null) !== null],
            'registry()' => ['registry', [], $ok], 'turnoverQueue()' => ['turnoverQueue', [], $ok],
            'releaseQueue()' => ['releaseQueue', [], fn($q) => count($q['history'] ?? []) > 0 && !array_filter($q['history'], fn($h) => array_key_exists('distinguishing_marks', $h['item'] ?? []))],
            'hotspots()' => ['hotspots', [], $ok]],
        $kasther => ['item(motorcycle key)' => ['item', ['id' => $key], fn($i) => ($i['questions'][0]['expected_answer'] ?? null) === 'Ride safe'], 'pendingClaims()' => ['pendingClaims', [], $ok]],
        $reese => ['auditLog()' => ['auditLog', [], $ok], 'pendingSignups()' => ['pendingSignups', [], $ok], 'disposalQueue()' => ['disposalQueue', [], $ok]],
    ];

    $cases = [];
    $label = fn(array $a, string $call) => "{$a['first_name']} ({$a['role_name']}): $call";
    foreach ($blocked as $id => $calls) {
        $a = find_actor($db, $id);
        foreach ($calls as $call => [$fn, $in]) $cases[] = ['label' => $label($a, $call), 'run' => fn() => denied(fn() => ('action_' . $fn)($db, $a, $in))];
    }
    foreach ($allowed as $id => $calls) {
        $a = find_actor($db, $id);
        foreach ($calls as $call => [$fn, $in, $pred]) $cases[] = ['label' => $label($a, $call), 'run' => fn() => allowed(fn() => ('action_' . $fn)($db, $a, $in), $pred)];
    }
    return $cases;
}

/** Runs each case. A lost transaction (deadlock, implicit commit) aborts: later writes would autocommit for real. */
function run_permission_cases(PDO $db, array $cases): array {
    $passed = 0; $failed = [];
    foreach ($cases as $c) {
        try { $c['run'](); $passed++; }
        catch (CheckFailed) { $failed[] = $c['label']; }
        catch (ApiError $e) { $failed[] = "{$c['label']} ({$e->getMessage()})"; }
        catch (Throwable $e) { error_log($e->getMessage()); $failed[] = "{$c['label']} (Something went wrong. Try again.)"; }
        if (!$db->inTransaction()) throw new RuntimeException('The check lost its transaction.');
    }
    return ['passed' => $passed, 'failed' => $failed];
}

function action_checkPermissions(PDO $db, ?array $actor, array $in): array {
    if (!(config()['testing'] ?? false)) throw new ApiError(404, 'Not found.');
    require_actor($actor);
    if ($db->inTransaction()) throw new RuntimeException('A transaction is already open.');
    $db->beginTransaction();
    try { return run_permission_cases($db, permission_cases($db)); }
    finally { if ($db->inTransaction()) $db->rollBack(); }
}
