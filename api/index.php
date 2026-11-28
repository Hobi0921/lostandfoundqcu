<?php
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/http.php';
require_once __DIR__ . '/lib/permissions.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/items.php';
require_once __DIR__ . '/lib/claims.php';
require_once __DIR__ . '/lib/custody.php';
require_once __DIR__ . '/lib/review.php';
require_once __DIR__ . '/lib/admin.php';
require_once __DIR__ . '/lib/selfcheck.php';

const ACTIONS = ['signIn' => 'action_signIn', 'signUp' => 'action_signUp', 'signOut' => 'action_signOut', 'me' => 'action_me', 'changePassword' => 'action_changePassword'] + [
    'lookups' => 'action_lookups', 'catalog' => 'action_catalog', 'item' => 'action_item', 'fileReport' => 'action_fileReport',
    'syncBuffered' => 'action_syncBuffered', 'myMatches' => 'action_myMatches', 'myActiveClaim' => 'action_myActiveClaim',
    'fileClaim' => 'action_fileClaim', 'myActivity' => 'action_myActivity', 'notifications' => 'action_notifications',
    'unreadCount' => 'action_unreadCount', 'markRead' => 'action_markRead', 'markAllRead' => 'action_markAllRead',
] + [
    'consoleCounts' => 'action_consoleCounts', 'turnoverQueue' => 'action_turnoverQueue', 'registry' => 'action_registry',
    'itemForReceive' => 'action_itemForReceive', 'receiveItem' => 'action_receiveItem', 'pendingClaims' => 'action_pendingClaims',
    'reviewClaim' => 'action_reviewClaim', 'releaseQueue' => 'action_releaseQueue', 'claimForRelease' => 'action_claimForRelease',
    'releaseItem' => 'action_releaseItem', 'matches' => 'action_matches', 'setMatch' => 'action_setMatch',
    'disposalQueue' => 'action_disposalQueue', 'approveDisposal' => 'action_approveDisposal', 'hotspots' => 'action_hotspots',
    'auditLog' => 'action_auditLog', 'syncLog' => 'action_syncLog',
    'pendingSignups' => 'action_pendingSignups', 'reviewSignup' => 'action_reviewSignup', 'resetPassword' => 'action_resetPassword',
    'checkPermissions' => 'action_checkPermissions', 'resetDemo' => 'action_resetDemo',
];

/** MariaDB gives 'YYYY-MM-DD HH:MM:SS'; the screens parse ISO with new Date(), which older Safari fails on for the space form. */
function iso_dates(mixed $v): mixed {
    if (is_array($v)) return array_map('iso_dates', $v);
    if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $v)) return str_replace(' ', 'T', $v) . '+08:00';
    return $v;
}

if (PHP_SAPI !== 'cli') {
    start_session($_SERVER);
    [$status, $payload] = handle_request($_SERVER, file_get_contents('php://input') ?: '', 'db');
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(iso_dates($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}
