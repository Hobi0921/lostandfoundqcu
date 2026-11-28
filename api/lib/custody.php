<?php
require_once __DIR__ . '/items.php';

const STORAGE_LOCATION = 'storage locker, New Academic Building';
// Days an unclaimed item is kept, by category name; anything else is 90.
const RETENTION_DAYS = ['Electronics' => 180, 'IDs and cards' => 180, 'Keys' => 180, 'Clothing' => 60, 'Tumblers and bottles' => 60, 'Umbrellas' => 60];
const PICKUP_TEXT = 'Pick it up from the guard on duty at the New Academic Building. Bring your school ID.';

function retention_for(PDO $db, int $categoryId): int {
    $st = $db->prepare('SELECT category_name FROM item_category WHERE category_id = ?');
    $st->execute([$categoryId]);
    return RETENTION_DAYS[$st->fetchColumn()] ?? 90;
}

function rows(PDO $db, string $sql, array $args = []): array { $st = $db->prepare($sql); $st->execute($args); return $st->fetchAll(); }
function row1(PDO $db, string $sql, array $args = []): ?array { return rows($db, $sql, $args)[0] ?? null; }
function id_in(array $in, string $key): int { $v = filter_var($in[$key] ?? null, FILTER_VALIDATE_INT); return $v === false ? 0 : $v; }

function action_consoleCounts(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'officeWork');
    $r = $db->query("SELECT
        (SELECT COUNT(*) FROM item_report WHERE item_status = 'pending_surrender') AS turnovers,
        (SELECT COUNT(*) FROM claim WHERE claim_status = 'pending') AS claims,
        (SELECT COUNT(*) FROM claim WHERE claim_status = 'approved') AS releases,
        (SELECT COUNT(*) FROM match_suggestion WHERE match_status = 'suggested') AS matches,
        (SELECT COUNT(*) FROM custody_record WHERE disposal_status IN ('retained','pending_disposal') AND DATEDIFF(retention_deadline, CURDATE()) < 0) AS disposals,
        (SELECT COUNT(*) FROM `user` WHERE account_status = 'pending') AS signups")->fetch();
    return array_map('intval', $r);
}

function action_turnoverQueue(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'officeWork');
    return array_map(fn($r) => report_view($db, $r, $actor), rows($db, "SELECT * FROM item_report WHERE item_status = 'pending_surrender' ORDER BY report_id"));
}

function action_registry(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'officeWork');
    $list = rows($db, "SELECT c.*, CONCAT(u.first_name, ' ', u.last_name) AS receiver, DATEDIFF(c.retention_deadline, CURDATE()) AS daysLeft
        FROM custody_record c JOIN `user` u ON u.user_id = c.received_by ORDER BY c.date_deposited DESC, c.custody_id");
    return array_map(fn($c) => ['daysLeft' => (int)$c['daysLeft'], 'item' => report_view($db, find_report($db, $c['report_id']), $actor)] + $c, $list);
}

function action_itemForReceive(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'officeWork');
    $r = find_report($db, $in['reportId'] ?? null);
    if (!$r) throw new ApiError(404, 'That item no longer exists.');
    return report_view($db, $r, $actor);
}

function action_receiveItem(PDO $db, ?array $actor, array $in): null {
    require_can($actor, 'officeWork');
    $id = id_in($in, 'reportId');
    write_tx($db, $actor, function () use ($db, $actor, $id) {
        $r = row1($db, 'SELECT * FROM item_report WHERE report_id = ? FOR UPDATE', [$id]);
        if (!$r || $r['item_status'] !== 'pending_surrender') throw new ApiError(400, 'This item was already received.');
        $db->prepare("INSERT INTO custody_record (report_id, received_by, storage_location, retention_deadline, disposal_status)
            VALUES (?,?,?, CURDATE() + INTERVAL ? DAY, 'retained')")
            ->execute([$id, $actor['user_id'], STORAGE_LOCATION, retention_for($db, (int)$r['category_id'])]);
        $db->prepare("UPDATE item_report SET item_status = 'in_custody' WHERE report_id = ?")->execute([$id]);
        notify($db, (int)$r['reporter_id'], 'turnover', "Thanks for turning in \"{$r['item_name']}\". It's now listed for its owner to claim.", ['report_id' => $id]);
    });
    return null;
}

function action_disposalQueue(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'viewDisposal');
    $list = rows($db, "SELECT c.*, DATEDIFF(c.retention_deadline, CURDATE()) AS daysLeft, CONCAT(u.first_name, ' ', u.last_name) AS approverOne
        FROM custody_record c LEFT JOIN `user` u ON u.user_id = c.approved_by_one
        WHERE c.disposal_status IN ('retained','pending_disposal') ORDER BY daysLeft, c.custody_id");
    return array_map(fn($c) => array_merge($c, ['daysLeft' => (int)$c['daysLeft'], 'item' => report_view($db, find_report($db, $c['report_id']), $actor),
        'approvedByMe' => $c['approved_by_one'] !== null && (int)$c['approved_by_one'] === (int)$actor['user_id']]), $list);
}

/** Two different custodians sign off, after the deadline. Returns 'first' or 'final'. */
function action_approveDisposal(PDO $db, ?array $actor, array $in): string {
    require_can($actor, 'approveDisposal');
    $id = id_in($in, 'custodyId');
    return write_tx($db, $actor, function () use ($db, $actor, $id) {
        $c = row1($db, 'SELECT *, DATEDIFF(retention_deadline, CURDATE()) AS days_left FROM custody_record WHERE custody_id = ? FOR UPDATE', [$id]);
        if (!$c || !in_array($c['disposal_status'], ['retained', 'pending_disposal'], true)) throw new ApiError(400, 'This item is no longer in storage.');
        if ((int)$c['days_left'] >= 0) throw new ApiError(400, 'The retention period ends on ' . date('M j, Y', strtotime($c['retention_deadline'])) . '.');
        $r = row1($db, 'SELECT * FROM item_report WHERE report_id = ? FOR UPDATE', [$c['report_id']]);
        if (in_array($r['item_status'], ['claim_pending', 'awaiting_release'], true)) throw new ApiError(400, 'This item has an open claim. Resolve it first.');
        if ($c['approved_by_one'] === null) {
            $db->prepare("UPDATE custody_record SET approved_by_one = ?, disposal_status = 'pending_disposal' WHERE custody_id = ?")->execute([$actor['user_id'], $id]);
            return 'first';
        }
        if ((int)$c['approved_by_one'] === (int)$actor['user_id']) throw new ApiError(400, 'A different custodian must give the second approval.');
        $db->prepare("UPDATE custody_record SET approved_by_two = ?, disposal_status = 'disposed', date_disposed = NOW() WHERE custody_id = ?")->execute([$actor['user_id'], $id]);
        $db->prepare("UPDATE item_report SET item_status = 'disposed', is_archived = 1 WHERE report_id = ?")->execute([$r['report_id']]);
        return 'final';
    });
}

function action_hotspots(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'officeWork');
    // COUNT(*) subqueries, not SUM(cond): SUM comes back as a string here and the screen adds lost + found.
    $loc = rows($db, "SELECT l.building_name AS label,
        (SELECT COUNT(*) FROM item_report r WHERE r.location_id = l.location_id AND r.report_type = 'lost') AS lost,
        (SELECT COUNT(*) FROM item_report r WHERE r.location_id = l.location_id AND r.report_type = 'found') AS found
        FROM campus_location l ORDER BY lost + found DESC, l.location_id");
    $cat = rows($db, 'SELECT c.category_name AS label, (SELECT COUNT(*) FROM item_report r WHERE r.category_id = c.category_id) AS count
        FROM item_category c HAVING count > 0 ORDER BY count DESC, c.category_id');
    $n = fn(string $w) => (int)$db->query("SELECT COUNT(*) FROM item_report WHERE report_type = 'found'$w")->fetchColumn();
    return [
        'byLocation' => array_map(fn($l) => ['label' => $l['label'], 'lost' => (int)$l['lost'], 'found' => (int)$l['found']], $loc),
        'byCategory' => array_map(fn($c) => ['label' => $c['label'], 'count' => (int)$c['count']], $cat),
        'closed' => $n(" AND item_status = 'returned'"), 'totalFound' => $n(''),
    ];
}
