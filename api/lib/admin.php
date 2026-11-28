<?php
require_once __DIR__ . '/custody.php';

// Only the database triggers write audit rows, so these are the only entity names there are (Task 6's dropdown).
const AUDIT_ENTITIES = ['item_report', 'claim', 'custody_record', 'retrieval_log'];

function action_auditLog(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'auditLog');
    $entity = is_string($in['entity'] ?? null) ? $in['entity'] : '';
    return rows($db, "SELECT a.*, COALESCE(CONCAT(u.first_name, ' ', u.last_name), 'System') AS actor FROM audit_log a LEFT JOIN `user` u ON u.user_id = a.user_id"
        . ($entity !== '' ? ' WHERE a.entity_name = ?' : '') . ' ORDER BY a.audit_id DESC LIMIT 200', $entity !== '' ? [$entity] : []);
}

function action_syncLog(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'auditLog');
    return rows($db, "SELECT s.*, CONCAT(u.first_name, ' ', u.last_name) AS actor FROM offline_sync_log s JOIN `user` u ON u.user_id = s.user_id ORDER BY s.sync_id DESC");
}

function action_pendingSignups(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'reviewSignups');
    // same_id_*: another account already holds this school ID number, the one hard fact an administrator can't see in the photo.
    return rows($db, "SELECT u.user_id, u.first_name, u.last_name, u.institutional_email, u.school_id_no, u.department, u.date_registered,
        (SELECT CONCAT(o.first_name, ' ', o.last_name) FROM `user` o WHERE o.school_id_no = u.school_id_no AND o.user_id <> u.user_id ORDER BY o.user_id LIMIT 1) AS same_id_name,
        (SELECT o.account_status FROM `user` o WHERE o.school_id_no = u.school_id_no AND o.user_id <> u.user_id ORDER BY o.user_id LIMIT 1) AS same_id_status
        FROM `user` u WHERE u.account_status = 'pending' ORDER BY u.user_id");
}

/** Approve activates the account. Reject deletes the request and its photo so the person can try again. */
function action_reviewSignup(PDO $db, ?array $actor, array $in): null {
    require_can($actor, 'reviewSignups');
    $id = filter_var($in['userId'] ?? null, FILTER_VALIDATE_INT);
    $decision = $in['decision'] ?? null;
    if ($id === false || !in_array($decision, ['approved', 'rejected'], true)) throw new ApiError(400, 'Choose approve or reject.');
    $photo = write_tx($db, $actor, function () use ($db, $id, $decision) {
        $row = row1($db, "SELECT school_id_photo FROM `user` WHERE user_id = ? AND account_status = 'pending' FOR UPDATE", [$id]);
        if (!$row) throw new ApiError(400, 'That request was already reviewed.');
        if ($decision === 'approved') { $db->prepare("UPDATE `user` SET account_status = 'active' WHERE user_id = ?")->execute([$id]); return null; }
        $db->prepare('DELETE FROM `user` WHERE user_id = ?')->execute([$id]);
        return $row['school_id_photo'];
    });
    if ($photo) delete_uploads([$photo]);
    return null;
}

function action_resetDemo(PDO $db, ?array $actor, array $in): null {
    if (!(config()['testing'] ?? false)) throw new ApiError(404, 'Not found.');
    if (require_actor($actor)['role_name'] !== 'Administrator') throw new ApiError(403, DENIED);
    require_once __DIR__ . '/../../database/reset.php';
    reset_database(config()['db']['name']);
    end_session();
    return null;
}
