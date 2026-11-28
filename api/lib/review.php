<?php
require_once __DIR__ . '/custody.php';

/** The three claimant columns the office screens read. Never the whole user row: it holds password_hash. */
function claimant_of(array &$c): array {
    $out = ['first_name' => $c['first_name'], 'last_name' => $c['last_name'], 'school_id_no' => $c['school_id_no']];
    unset($c['first_name'], $c['last_name'], $c['school_id_no']);
    return $out;
}

const CLAIM_WITH_CLAIMANT = 'SELECT c.*, u.first_name, u.last_name, u.school_id_no FROM claim c JOIN `user` u ON u.user_id = c.claimant_id';

function action_pendingClaims(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'reviewClaims');
    $out = [];
    foreach (rows($db, CLAIM_WITH_CLAIMANT . " WHERE c.claim_status = 'pending' ORDER BY c.date_filed, c.claim_id") as $c) {
        $claimant = ['user_id' => $c['claimant_id']] + claimant_of($c);
        $answers = array_map(fn($a) => $a + ['question' => row1($db, 'SELECT * FROM verification_question WHERE question_id = ?', [$a['question_id']])],
            rows($db, 'SELECT * FROM claim_answer WHERE claim_id = ? ORDER BY answer_id', [$c['claim_id']]));
        $proofs = array_map(fn($p) => ['file_path' => 'api/file.php?kind=proof&id=' . $p['proof_id']] + $p,
            rows($db, 'SELECT * FROM claim_proof WHERE claim_id = ? ORDER BY proof_id', [$c['claim_id']]));
        $competing = (int)row1($db, "SELECT COUNT(*) AS n FROM claim WHERE report_id = ? AND claim_id <> ? AND claim_status = 'pending'", [$c['report_id'], $c['claim_id']])['n'];
        $out[] = $c + ['claimant' => $claimant, 'item' => report_view($db, find_report($db, $c['report_id']), $actor), 'answers' => $answers, 'proofs' => $proofs, 'competing' => $competing];
    }
    return $out;
}

function action_reviewClaim(PDO $db, ?array $actor, array $in): null {
    require_can($actor, 'reviewClaims');
    $id = id_in($in, 'claimId');
    $decision = $in['decision'] ?? null;
    $remarks = $in['remarks'] ?? null;
    write_tx($db, $actor, function () use ($db, $actor, $id, $decision, $remarks) {
        $c = row1($db, 'SELECT * FROM claim WHERE claim_id = ? FOR UPDATE', [$id]);
        if (!$c || $c['claim_status'] !== 'pending') throw new ApiError(400, 'This claim was already reviewed.');
        if ((int)$c['claimant_id'] === (int)$actor['user_id']) throw new ApiError(400, "You can't review your own claim.");
        if (!in_array($decision, ['approved', 'rejected'], true)) throw new ApiError(400, 'Choose approve or reject.');
        $note = str_in($remarks);
        if ($decision === 'rejected' && mb_strlen($note) < 5) throw new ApiError(400, 'Add a reason so the claimant knows why.');
        $r = row1($db, 'SELECT * FROM item_report WHERE report_id = ? FOR UPDATE', [$c['report_id']]); // fileClaim locks this row too
        $set = $db->prepare('UPDATE claim SET claim_status = ?, reviewed_by = ?, date_reviewed = NOW(), admin_remarks = ? WHERE claim_id = ?');
        $set->execute([$decision, $actor['user_id'], $note === '' ? null : mb_substr($note, 0, 500), $id]);
        $others = rows($db, "SELECT * FROM claim WHERE report_id = ? AND claim_id <> ? AND claim_status = 'pending' FOR UPDATE", [$c['report_id'], $id]);
        if ($decision === 'approved') {
            $db->prepare("UPDATE item_report SET item_status = 'awaiting_release' WHERE report_id = ?")->execute([$r['report_id']]);
            foreach ($others as $o) {
                $set->execute(['rejected', $actor['user_id'], 'Another claim for this item was approved.', $o['claim_id']]);
                notify($db, (int)$o['claimant_id'], 'claim', "Your claim for \"{$r['item_name']}\" was not approved.", ['claim_id' => $o['claim_id'], 'channel' => 'email']);
            }
            notify($db, (int)$c['claimant_id'], 'claim', "Your claim for \"{$r['item_name']}\" was approved. " . PICKUP_TEXT, ['claim_id' => $id, 'channel' => 'email']);
        } else {
            if (!$others) $db->prepare("UPDATE item_report SET item_status = 'in_custody' WHERE report_id = ?")->execute([$r['report_id']]);
            notify($db, (int)$c['claimant_id'], 'claim', "Your claim for \"{$r['item_name']}\" was not approved. Reason: $note", ['claim_id' => $id, 'channel' => 'email']);
        }
    });
    return null;
}

function action_releaseQueue(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'officeWork');
    $ready = array_map(function ($c) use ($db, $actor) {
        $claimant = claimant_of($c);
        return $c + ['claimant' => $claimant, 'item' => report_view($db, find_report($db, $c['report_id']), $actor)];
    }, rows($db, CLAIM_WITH_CLAIMANT . " WHERE c.claim_status = 'approved' ORDER BY c.claim_id"));
    $history = array_map(function ($l) use ($db, $actor) {
        $report = find_report($db, $l['report_id']);
        unset($l['report_id']);
        $l['digital_signature'] = $l['digital_signature'] === '' ? null : 'api/file.php?kind=signature&id=' . $l['retrieval_id'];
        return $l + ['item' => report_view($db, $report, $actor)];
    }, rows($db, "SELECT l.*, CONCAT(u.first_name, ' ', u.last_name) AS releaser, c.report_id FROM retrieval_log l
        JOIN `user` u ON u.user_id = l.released_by JOIN claim c ON c.claim_id = l.claim_id ORDER BY l.date_released DESC, l.retrieval_id DESC"));
    return ['ready' => $ready, 'history' => $history];
}

function action_claimForRelease(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'officeWork');
    $c = row1($db, CLAIM_WITH_CLAIMANT . " WHERE c.claim_id = ? AND c.claim_status = 'approved'", [id_in($in, 'claimId')]);
    if (!$c) throw new ApiError(400, 'This claim is not ready for release.');
    $claimant = claimant_of($c);
    return ['claim' => $c, 'claimant' => $claimant, 'item' => report_view($db, find_report($db, $c['report_id']), $actor)];
}

function action_releaseItem(PDO $db, ?array $actor, array $in): null {
    require_can($actor, 'officeWork');
    $id = id_in($in, 'claimId');
    $form = is_array($in['form'] ?? null) ? $in['form'] : [];
    $path = null;
    try {
        write_tx($db, $actor, function () use ($db, $actor, $id, $form, &$path) {
            $c = row1($db, 'SELECT * FROM claim WHERE claim_id = ? FOR UPDATE', [$id]);
            if (!$c || $c['claim_status'] !== 'approved') throw new ApiError(400, 'This claim is not ready for release.');
            if ((int)$c['claimant_id'] === (int)$actor['user_id']) throw new ApiError(400, "You can't release an item to yourself.");
            $name = str_in($form['full_name'] ?? null);
            if (mb_strlen($name) < 3) throw new ApiError(400, "Enter the claimant's full name.");
            $age = filter_var($form['age'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 10, 'max_range' => 100]]);
            if ($age === false) throw new ApiError(400, 'Enter a valid age.');
            $sid = str_in($form['school_id'] ?? null);
            if ($sid === '') throw new ApiError(400, 'Enter the school ID number you checked.');
            if (empty($form['id_checked'])) throw new ApiError(400, 'Confirm that you checked the ID in person.');
            $sig = $form['signature'] ?? null;
            if (!is_string($sig) || !preg_match('#^data:image/(png|jpe?g|gif|webp);base64,#', $sig)) throw new ApiError(400, 'The claimant needs to sign before release.');
            $r = row1($db, 'SELECT * FROM item_report WHERE report_id = ? FOR UPDATE', [$c['report_id']]);
            row1($db, 'SELECT custody_id FROM custody_record WHERE report_id = ? FOR UPDATE', [$c['report_id']]);
            $path = save_upload($sig, 'signatures', ['image/png']);
            $db->prepare('INSERT INTO retrieval_log (claim_id, released_by, claimant_full_name, claimant_age, claimant_school_id, digital_signature) VALUES (?,?,?,?,?,?)')
                ->execute([$id, $actor['user_id'], mb_substr($name, 0, 120), $age, mb_substr($sid, 0, 30), $path]);
            $db->prepare("UPDATE claim SET claim_status = 'released' WHERE claim_id = ?")->execute([$id]);
            $db->prepare("UPDATE item_report SET item_status = 'returned' WHERE report_id = ?")->execute([$r['report_id']]);
            $db->prepare("UPDATE custody_record SET disposal_status = 'released' WHERE report_id = ?")->execute([$r['report_id']]);
            $db->prepare("UPDATE item_report l JOIN match_suggestion m ON m.lost_report_id = l.report_id SET l.item_status = 'resolved'
                WHERE m.found_report_id = ? AND m.match_status <> 'dismissed' AND l.reporter_id = ? AND l.item_status = 'open'")->execute([$r['report_id'], $c['claimant_id']]);
            notify($db, (int)$c['claimant_id'], 'release', "You picked up \"{$r['item_name']}\". This case is now closed.", ['claim_id' => $id]);
        });
    } catch (Throwable $e) {
        if ($path !== null) delete_uploads([$path]);
        throw $e;
    }
    return null;
}

function action_matches(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'reviewMatches');
    return array_map(fn($m) => $m + ['lost' => report_view($db, find_report($db, $m['lost_report_id']), $actor), 'found' => report_view($db, find_report($db, $m['found_report_id']), $actor)],
        rows($db, "SELECT * FROM match_suggestion ORDER BY (match_status = 'suggested') DESC, match_score DESC, match_id"));
}

function action_setMatch(PDO $db, ?array $actor, array $in): null {
    require_can($actor, 'reviewMatches');
    $status = $in['status'] ?? null;
    if (!in_array($status, ['confirmed', 'dismissed'], true)) throw new ApiError(400, 'Choose same item or not a match.');
    $id = id_in($in, 'matchId');
    write_tx($db, $actor, function () use ($db, $actor, $id, $status) {
        $m = row1($db, 'SELECT * FROM match_suggestion WHERE match_id = ? FOR UPDATE', [$id]);
        if (!$m || $m['match_status'] !== 'suggested') throw new ApiError(400, 'This suggestion was already handled.');
        $db->prepare('UPDATE match_suggestion SET match_status = ? WHERE match_id = ?')->execute([$status, $id]);
        if ($status === 'confirmed') {
            $lost = find_report($db, $m['lost_report_id']);
            $found = find_report($db, $m['found_report_id']);
            notify($db, (int)$lost['reporter_id'], 'match', "We think we have your \"{$lost['item_name']}\". Find " . ref_code($found) . ' in Browse found items and file a claim.', ['report_id' => $found['report_id']]);
        }
    });
    return null;
}
