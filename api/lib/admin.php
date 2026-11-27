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

function action_resetDemo(PDO $db, ?array $actor, array $in): null {
    if (!(config()['testing'] ?? false)) throw new ApiError(404, 'Not found.');
    if (require_actor($actor)['role_name'] !== 'Administrator') throw new ApiError(403, DENIED);
    require_once __DIR__ . '/../../database/reset.php';
    reset_database(config()['db']['name']);
    end_session();
    return null;
}
