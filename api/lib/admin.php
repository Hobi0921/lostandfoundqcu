<?php
require_once __DIR__ . '/custody.php';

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

/** For a user who forgot their password and showed their school ID at the MIS Office. The temporary password is returned once and never stored. */
function action_resetPassword(PDO $db, ?array $actor, array $in): array {
    require_can($actor, 'resetPasswords');
    $email = strtolower(str_in($in['email'] ?? null));
    if ($email === $actor['institutional_email']) throw new ApiError(400, 'Change your own password from the menu instead.');
    $temp = bin2hex(random_bytes(6));
    write_tx($db, $actor, function () use ($db, $email, $temp) {
        $row = row1($db, "SELECT user_id FROM `user` WHERE institutional_email = ? AND account_status = 'active' FOR UPDATE", [$email]);
        if (!$row) throw new ApiError(400, 'No active account has that email.');
        $db->prepare('UPDATE `user` SET password_hash = ?, must_change_password = 1 WHERE user_id = ?')->execute([password_hash($temp, PASSWORD_DEFAULT), $row['user_id']]);
        // Attempts are keyed "email|ip" and the admin doesn't know the ip; LEFT() compares exactly, where LIKE would treat "_" in an email as a wildcard.
        $db->prepare("DELETE FROM sign_in_attempt WHERE LEFT(email, CHAR_LENGTH(?) + 1) = CONCAT(?, '|')")->execute([$email, $email]);
    });
    return ['password' => $temp];
}
