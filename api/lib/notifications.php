<?php
function notify(PDO $db, int $userId, string $type, string $message, array $extra = []): void {
    $db->prepare('INSERT INTO notification (user_id, report_id, claim_id, notif_type, channel, message) VALUES (?,?,?,?,?,?)')
        ->execute([$userId, $extra['report_id'] ?? null, $extra['claim_id'] ?? null, $type, $extra['channel'] ?? 'in_app', $message]);
}

function notify_roles(PDO $db, array $roles, string $type, string $message, array $extra = []): void {
    $st = $db->prepare('SELECT u.user_id FROM `user` u JOIN role r ON r.role_id = u.role_id
        WHERE u.account_status = \'active\' AND r.role_name IN (' . implode(',', array_fill(0, count($roles), '?')) . ') ORDER BY u.user_id');
    $st->execute(array_values($roles));
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) notify($db, (int)$id, $type, $message, $extra);
}

function require_self(?array $actor, array $in): array {
    $actor = require_actor($actor);
    if (($in['userId'] ?? null) !== (int)$actor['user_id']) throw new ApiError(403, DENIED);
    return $actor;
}

function action_notifications(PDO $db, ?array $actor, array $in): array {
    $actor = require_self($actor, $in);
    $st = $db->prepare('SELECT * FROM notification WHERE user_id = ? ORDER BY date_sent DESC, notification_id DESC');
    $st->execute([$actor['user_id']]);
    return $st->fetchAll();
}

function action_unreadCount(PDO $db, ?array $actor, array $in): int {
    $actor = require_self($actor, $in);
    $st = $db->prepare('SELECT COUNT(*) FROM notification WHERE user_id = ? AND is_read = 0');
    $st->execute([$actor['user_id']]);
    return (int)$st->fetchColumn();
}

function action_markRead(PDO $db, ?array $actor, array $in): null {
    $actor = require_actor($actor);
    $ids = array_values(array_filter(is_array($in['ids'] ?? null) ? $in['ids'] : [], 'is_int'));
    if (!$ids) return null;
    write_tx($db, $actor, function () use ($db, $actor, $ids) {
        $db->prepare('UPDATE notification SET is_read = 1 WHERE user_id = ? AND is_read = 0 AND notification_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')
            ->execute([$actor['user_id'], ...$ids]);
    });
    return null;
}

function action_markAllRead(PDO $db, ?array $actor, array $in): null {
    $actor = require_actor($actor);
    write_tx($db, $actor, fn() => $db->prepare('UPDATE notification SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$actor['user_id']]));
    return null;
}
