<?php
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/uploads.php';

function str_in(mixed $v): string { return is_string($v) || is_int($v) || is_float($v) ? trim((string)$v) : ''; }

function normalize_text(mixed $v): string { return preg_replace('/\s+/u', ' ', mb_strtolower(str_in($v))); }

function words(string $s): array {
    return array_values(array_unique(array_filter(preg_split('/[^a-z0-9]+/', normalize_text($s)), fn($w) => strlen($w) > 2)));
}

/** JS Math.round(x*100)/100. PHP round() pre-rounds and differs (0.285). */
function round_score(float $s): float { return floor($s * 100 + 0.5) / 100; }

function ref_code(array $r): string { return ($r['report_type'] === 'lost' ? 'L' : 'F') . '-' . str_pad((string)$r['report_id'], 4, '0', STR_PAD_LEFT); }

function row_exists(PDO $db, string $table, string $col, mixed $id): bool {
    $id = filter_var($id, FILTER_VALIDATE_INT);
    if ($id === false) return false;
    $st = $db->prepare("SELECT 1 FROM `$table` WHERE `$col` = ?"); // table and column are literals at every call site
    $st->execute([$id]);
    return (bool)$st->fetchColumn();
}

/** Parses a client date to Asia/Manila, or null if it isn't a plain ISO date or datetime. */
function parse_report_date(mixed $v): ?DateTimeImmutable {
    if (!is_string($v)) return null;
    $s = trim($v);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/', $s)) return null;
    try { $d = new DateTimeImmutable($s); } catch (Exception) { return null; }
    if (strlen($s) === 10 && $d->format('Y-m-d') !== $s) return null; // PHP rolls 02-31 over to March
    return $d->setTimezone(new DateTimeZone('Asia/Manila'));
}

/** Returns the usable questions. Same checks, order and messages as the old validateReport. */
function validate_report(PDO $db, array $p): array {
    $type = $p['report_type'] ?? null;
    if ($type !== 'lost' && $type !== 'found') throw new ApiError(400, 'Choose whether the item was lost or found.');
    if (mb_strlen(str_in($p['item_name'] ?? null)) < 3) throw new ApiError(400, 'Add the item name (at least 3 characters).');
    if (!row_exists($db, 'item_category', 'category_id', $p['category_id'] ?? null)) throw new ApiError(400, 'Choose a category.');
    if (!row_exists($db, 'campus_location', 'location_id', $p['location_id'] ?? null)) throw new ApiError(400, 'Choose a building.');
    $details = mb_strlen(str_in($p['location_details'] ?? null));
    if ($details > 200) throw new ApiError(400, 'Keep the exact spot under 200 characters.');
    if ($type === 'found' && $details < 3) throw new ApiError(400, 'Say where exactly you found it.');
    $date = parse_report_date($p['date_occurred'] ?? null);
    if (!$date) throw new ApiError(400, 'Add the date.');
    if ($date > new DateTimeImmutable()) throw new ApiError(400, "The date can't be in the future.");
    $questions = [];
    foreach (is_array($p['questions'] ?? null) ? $p['questions'] : [] as $q) {
        if (!is_array($q)) continue;
        $t = is_string($q['question_text'] ?? null) ? trim($q['question_text']) : '';
        $a = is_string($q['expected_answer'] ?? null) ? trim($q['expected_answer']) : '';
        if ($t !== '' && $a !== '') $questions[] = ['question_text' => $t, 'expected_answer' => $a];
    }
    if ($type === 'found' && !$questions) throw new ApiError(400, 'Add at least one verification question for a found item.');
    return $questions;
}

function find_report(PDO $db, mixed $id): ?array {
    $id = filter_var($id, FILTER_VALIDATE_INT);
    if ($id === false) return null;
    $st = $db->prepare('SELECT * FROM item_report WHERE report_id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** $r must be a plain SELECT * FROM item_report row: every column is spread into the output. */
function report_view(PDO $db, array $r, ?array $viewer): array {
    $vid = $viewer ? (int)$viewer['user_id'] : null;
    $mine = $vid !== null && (int)$r['reporter_id'] === $vid;
    $seesPrivate = can($viewer, 'seePrivate') || ($mine && can($viewer, 'myItems'));
    $isOffice = can($viewer, 'officeWork');
    $one = function (string $sql, array $args) use ($db) { $st = $db->prepare($sql); $st->execute($args); return $st; };
    $loc = $one('SELECT building_name FROM campus_location WHERE location_id = ?', [$r['location_id']])->fetchColumn();
    $cat = $one('SELECT category_name FROM item_category WHERE category_id = ?', [$r['category_id']])->fetchColumn();
    $building = $loc !== false ? $loc : '—';
    $photos = $one('SELECT * FROM item_photo WHERE report_id = ? ORDER BY photo_id', [$r['report_id']])->fetchAll();
    foreach ($photos as &$ph) $ph['file_path'] = 'api/file.php?kind=item&id=' . $ph['photo_id'];
    unset($ph);
    $questions = $one('SELECT question_id, question_text, is_required, expected_answer FROM verification_question WHERE report_id = ? ORDER BY question_id', [$r['report_id']])->fetchAll();
    if (!$seesPrivate) foreach ($questions as &$q) unset($q['expected_answer']);
    unset($q);
    $view = $r + [
        'ref' => ref_code($r),
        'category' => $cat !== false ? $cat : '—',
        'building' => $building,
        'location' => implode(', ', array_filter([$building, $r['location_details']], fn($x) => $x !== null && $x !== '')),
        'photos' => $photos,
        'questions' => $questions,
        'custody' => $isOffice ? ($one('SELECT * FROM custody_record WHERE report_id = ?', [$r['report_id']])->fetch() ?: null) : null,
        'reporter' => null,
    ];
    if ($isOffice) {
        $n = $one('SELECT first_name, last_name FROM `user` WHERE user_id = ?', [$r['reporter_id']])->fetch();
        $view['reporter'] = $n ? "{$n['first_name']} {$n['last_name']}" : '—';
    }
    if (!$seesPrivate) unset($view['distinguishing_marks']);
    if (!$isOffice && !$mine) unset($view['reporter_id']);
    return $view;
}

/** Scores a stored report against open reports of the opposite type. Returns the new [lost_id, found_id] pairs. */
function generate_matches(PDO $db, array $report): array {
    $opposite = $report['report_type'] === 'lost' ? 'found' : 'lost';
    $mine = words($report['item_name'] . ' ' . $report['item_description']);
    $st = $db->prepare("SELECT * FROM item_report WHERE report_type = ? AND item_status IN ('open','pending_surrender','in_custody') AND is_archived = 0 ORDER BY report_id");
    $st->execute([$opposite]);
    $new = [];
    foreach ($st->fetchAll() as $o) {
        $theirs = words($o['item_name'] . ' ' . $o['item_description']);
        $shared = count(array_intersect($mine, $theirs));
        $union = count(array_unique([...$mine, ...$theirs])) ?: 1;
        $score = 0.4 * ((int)$report['category_id'] === (int)$o['category_id']) + 0.2 * ((int)$report['location_id'] === (int)$o['location_id']) + 0.4 * ($shared / $union);
        if ($score < 0.5) continue;
        [$lost, $found] = $report['report_type'] === 'lost' ? [$report, $o] : [$o, $report];
        $ex = $db->prepare('SELECT 1 FROM match_suggestion WHERE lost_report_id = ? AND found_report_id = ?');
        $ex->execute([$lost['report_id'], $found['report_id']]);
        if ($ex->fetchColumn()) continue;
        $db->prepare("INSERT INTO match_suggestion (lost_report_id, found_report_id, match_score, match_status) VALUES (?,?,?,'suggested')")
            ->execute([$lost['report_id'], $found['report_id'], round_score($score)]);
        $new[] = [(int)$lost['report_id'], (int)$found['report_id']];
    }
    return $new;
}

/** Inserts the report and everything hanging off it. $paths are already-saved photo files. */
function insert_report(PDO $db, array $actor, array $p, array $questions, array $paths): array {
    $type = $p['report_type'];
    $name = mb_substr(str_in($p['item_name']), 0, 120);
    $db->prepare('INSERT INTO item_report (reporter_id, category_id, location_id, location_details, report_type, item_name, item_description, distinguishing_marks, date_occurred, item_status, is_archived)
        VALUES (?,?,?,?,?,?,?,?,?,?,0)')->execute([
        $actor['user_id'], filter_var($p['category_id'], FILTER_VALIDATE_INT), filter_var($p['location_id'], FILTER_VALIDATE_INT),
        mb_substr(str_in($p['location_details'] ?? null), 0, 200), $type, $name,
        mb_substr(str_in($p['item_description'] ?? null), 0, 1000), mb_substr(str_in($p['distinguishing_marks'] ?? null), 0, 500),
        parse_report_date($p['date_occurred'])->format('Y-m-d H:i:s'), $type === 'lost' ? 'open' : 'pending_surrender']);
    $id = (int)$db->lastInsertId();
    foreach ($paths as $path) $db->prepare('INSERT INTO item_photo (report_id, file_path) VALUES (?,?)')->execute([$id, $path]);
    foreach (array_slice($questions, 0, 3) as $q) {
        $db->prepare('INSERT INTO verification_question (report_id, question_text, expected_answer, is_required) VALUES (?,?,?,1)')
            ->execute([$id, mb_substr($q['question_text'], 0, 200), mb_substr($q['expected_answer'], 0, 120)]);
    }
    if ($type === 'found') notify_roles($db, ['Custodian', 'Security Guard'], 'turnover', "A found \"$name\" was reported. Expect a turnover.", ['report_id' => $id]);
    $report = find_report($db, $id);
    foreach (generate_matches($db, $report) as [$lostId, $foundId]) {
        $lost = find_report($db, $lostId);
        notify($db, (int)$lost['reporter_id'], 'match', "A found item may match your lost \"{$lost['item_name']}\". Open Browse found items to take a look.", ['report_id' => $foundId]);
    }
    return $report;
}

/** Validates, saves photos, then writes. Files are removed again if the write fails. */
function file_report_for(PDO $db, array $actor, array $p, ?callable $after = null): array {
    $questions = validate_report($db, $p);
    $paths = save_uploads(is_array($p['photos'] ?? null) ? $p['photos'] : [], 'items');
    try {
        return write_tx($db, $actor, function () use ($db, $actor, $p, $questions, $paths, $after) {
            $report = insert_report($db, $actor, $p, $questions, $paths);
            if ($after) $after();
            return $report;
        });
    } catch (Throwable $e) {
        delete_uploads($paths);
        throw $e;
    }
}

function action_lookups(PDO $db, ?array $actor, array $in): array {
    return ['categories' => $db->query('SELECT * FROM item_category ORDER BY category_id')->fetchAll(),
        'locations' => $db->query('SELECT * FROM campus_location ORDER BY location_id')->fetchAll()];
}

function action_catalog(PDO $db, ?array $actor, array $in): array {
    require_actor($actor);
    $sql = "SELECT * FROM item_report WHERE report_type = 'found' AND is_archived = 0 AND item_status IN ('in_custody','claim_pending','pending_surrender')";
    $args = [];
    foreach (['category' => 'category_id', 'location' => 'location_id'] as $key => $col) {
        $v = filter_var($in[$key] ?? null, FILTER_VALIDATE_INT);
        if ($v !== false) { $sql .= " AND $col = ?"; $args[] = $v; }
    }
    $term = normalize_text($in['q'] ?? null);
    if ($term !== '') {
        $sql .= " AND CONCAT_WS(' ', item_name, item_description, location_details) LIKE ?";
        $args[] = '%' . addcslashes($term, '\\%_') . '%';
    }
    $st = $db->prepare("$sql ORDER BY date_reported DESC, report_id DESC");
    $st->execute($args);
    return array_map(fn($r) => report_view($db, $r, $actor), $st->fetchAll());
}

function action_item(PDO $db, ?array $actor, array $in): array {
    require_actor($actor);
    $r = find_report($db, $in['id'] ?? null);
    if (!$r) throw new ApiError(404, 'That item no longer exists.');
    if ($r['report_type'] === 'lost' && !can($actor, 'officeWork') && (int)$r['reporter_id'] !== (int)$actor['user_id']) throw new ApiError(403, DENIED);
    return report_view($db, $r, $actor);
}

function action_fileReport(PDO $db, ?array $actor, array $in): array {
    require_can($actor, ($in['report_type'] ?? null) === 'lost' ? 'reportLost' : 'logFound');
    return file_report_for($db, $actor, $in);
}

function action_syncBuffered(PDO $db, ?array $actor, array $in): array {
    $p = is_array($in['payload'] ?? null) ? $in['payload'] : [];
    require_can($actor, ($p['report_type'] ?? null) === 'lost' ? 'reportLost' : 'logFound');
    $log = [];
    foreach (['report_type', 'item_name', 'category_id', 'location_id', 'location_details', 'date_occurred', 'item_description', 'distinguishing_marks'] as $k) {
        if (array_key_exists($k, $p)) $log[$k] = is_string($p[$k]) && strlen($p[$k]) > 160 ? '[file data]' : (is_scalar($p[$k]) ? $p[$k] : null);
    }
    $log['photos'] = count(is_array($p['photos'] ?? null) ? $p['photos'] : []) . ' photo(s)';
    $queued = parse_report_date($in['queued_at'] ?? null) ?? new DateTimeImmutable();
    return file_report_for($db, $actor, $p, function () use ($db, $actor, $in, $log, $queued) {
        $db->prepare("INSERT INTO offline_sync_log (user_id, device_id, payload, sync_status, queued_at, synced_at) VALUES (?,?,?,'synced',?,NOW())")
            ->execute([$actor['user_id'], mb_substr(str_in($in['device_id'] ?? null), 0, 64), json_encode($log, JSON_UNESCAPED_UNICODE), $queued->format('Y-m-d H:i:s')]);
    });
}

function my_matches(PDO $db, array $actor): array {
    $st = $db->prepare("SELECT m.lost_report_id, m.found_report_id, m.match_status FROM match_suggestion m
        JOIN item_report l ON l.report_id = m.lost_report_id JOIN item_report f ON f.report_id = m.found_report_id
        WHERE m.match_status IN ('suggested','confirmed') AND l.reporter_id = ? AND l.item_status = 'open'
          AND f.is_archived = 0 AND f.item_status IN ('in_custody','claim_pending')
        ORDER BY (m.match_status = 'confirmed') DESC, m.match_score DESC, m.match_id");
    $st->execute([$actor['user_id']]);
    return array_map(fn($m) => ['confirmed' => $m['match_status'] === 'confirmed',
        'lost' => report_view($db, find_report($db, $m['lost_report_id']), $actor),
        'found' => report_view($db, find_report($db, $m['found_report_id']), $actor)], $st->fetchAll());
}

function action_myMatches(PDO $db, ?array $actor, array $in): array { return my_matches($db, require_actor($actor)); }

function action_myActiveClaim(PDO $db, ?array $actor, array $in): ?array {
    $actor = require_actor($actor);
    $id = filter_var($in['reportId'] ?? null, FILTER_VALIDATE_INT);
    if ($id === false) return null;
    $st = $db->prepare("SELECT * FROM claim WHERE report_id = ? AND claimant_id = ? AND claim_status IN ('pending','approved') ORDER BY claim_id LIMIT 1");
    $st->execute([$id, $actor['user_id']]);
    return $st->fetch() ?: null;
}
