<?php
require_once __DIR__ . '/items.php';

function answer_key(mixed $v): string { return preg_replace('/[^a-z0-9]/', '', mb_strtolower(str_in($v))); } // "K.M." matches "KM"
// Contains-matches must be close in length, or padding/fragments would pass ("san" for "Mark Santos").
function answer_matches(string $given, string $expected): bool {
    $g = answer_key($given); $e = answer_key($expected);
    if ($e === '') return false; // non-ASCII-only answer normalises to nothing; leave it to the reviewer
    if ($g === $e) return true;
    return strlen($g) >= 3 && ((str_contains($g, $e) && strlen($g) <= strlen($e) + 8) || (str_contains($e, $g) && 2 * strlen($g) >= strlen($e)));
}

function action_fileClaim(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'claim');
    $answers = is_array($in['answers'] ?? null) ? $in['answers'] : [];
    $statement = str_in($in['statement'] ?? null);
    $reportId = filter_var($in['reportId'] ?? null, FILTER_VALIDATE_INT);
    $paths = [];
    try {
        return write_tx($db, $actor, function () use ($db, $actor, $answers, $statement, $reportId, $in, &$paths) {
            $st = $db->prepare('SELECT * FROM item_report WHERE report_id = ? FOR UPDATE');
            $st->execute([$reportId === false ? 0 : $reportId]);
            $report = $st->fetch();
            if (!$report || $report['report_type'] !== 'found') throw new ApiError(404, 'That item no longer exists.');
            if (!in_array($report['item_status'], ['in_custody', 'claim_pending'], true)) throw new ApiError(400, 'This item is not open for claims yet.');
            if ((int)$report['reporter_id'] === (int)$actor['user_id']) throw new ApiError(400, "You can't claim an item you turned in.");
            $dup = $db->prepare("SELECT 1 FROM claim WHERE report_id = ? AND claimant_id = ? AND claim_status = 'pending'");
            $dup->execute([$report['report_id'], $actor['user_id']]);
            if ($dup->fetchColumn()) throw new ApiError(400, 'You already have a claim in review for this item.');
            if (mb_strlen($statement) < 30) throw new ApiError(400, 'Describe why the item is yours (at least 30 characters).');
            $qs = $db->prepare('SELECT * FROM verification_question WHERE report_id = ? ORDER BY question_id');
            $qs->execute([$report['report_id']]);
            $questions = $qs->fetchAll();
            foreach ($questions as $q) {
                if ($q['is_required'] && str_in($answers[$q['question_id']] ?? null) === '') throw new ApiError(400, "Answer: \"{$q['question_text']}\"");
            }
            $paths = save_uploads(is_array($in['proofs'] ?? null) ? $in['proofs'] : [], 'proofs');

            $db->prepare("INSERT INTO claim (report_id, claimant_id, claim_status, ownership_statement) VALUES (?,?,'pending',?)")
                ->execute([$report['report_id'], $actor['user_id'], mb_substr($statement, 0, 1500)]);
            $claimId = (int)$db->lastInsertId();
            foreach ($questions as $q) {
                $given = mb_substr(str_in($answers[$q['question_id']] ?? null), 0, 120); // grade what the reviewer sees
                $db->prepare('INSERT INTO claim_answer (claim_id, question_id, submitted_answer, is_correct) VALUES (?,?,?,?)')
                    ->execute([$claimId, $q['question_id'], $given, (int)answer_matches($given, str_in($q['expected_answer']))]);
            }
            foreach ($paths as $p) $db->prepare("INSERT INTO claim_proof (claim_id, proof_type, file_path) VALUES (?, 'photo', ?)")->execute([$claimId, $p]);
            if ($report['item_status'] === 'in_custody') $db->prepare("UPDATE item_report SET item_status = 'claim_pending' WHERE report_id = ?")->execute([$report['report_id']]);
            notify($db, (int)$actor['user_id'], 'claim', "Your claim for \"{$report['item_name']}\" was received and is in review.", ['claim_id' => $claimId]);
            notify_roles($db, CAN['reviewClaims'], 'claim', "New claim to review: \"{$report['item_name']}\".", ['claim_id' => $claimId]);
            $c = $db->prepare('SELECT * FROM claim WHERE claim_id = ?');
            $c->execute([$claimId]);
            return $c->fetch();
        });
    } catch (Throwable $e) {
        delete_uploads($paths);
        throw $e;
    }
}

function action_myActivity(PDO $db, ?array $actor, array $in): array {
    $actor = require_self($actor, $in);
    $st = $db->prepare('SELECT * FROM item_report WHERE reporter_id = ? ORDER BY date_reported DESC, report_id DESC');
    $st->execute([$actor['user_id']]);
    $reports = array_map(fn($r) => report_view($db, $r, $actor), $st->fetchAll());
    $st = $db->prepare('SELECT * FROM claim WHERE claimant_id = ? ORDER BY date_filed DESC, claim_id DESC');
    $st->execute([$actor['user_id']]);
    $claims = array_map(fn($c) => $c + ['item' => report_view($db, find_report($db, $c['report_id']), $actor)], $st->fetchAll());
    return ['reports' => $reports, 'claims' => $claims, 'matches' => my_matches($db, $actor)];
}
