<?php
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/http.php';
require_once __DIR__ . '/lib/permissions.php';
require_once __DIR__ . '/lib/auth.php';

const ACTIONS = ['signIn' => 'action_signIn', 'signOut' => 'action_signOut', 'me' => 'action_me'];

if (PHP_SAPI !== 'cli') {
    start_session($_SERVER);
    [$status, $payload] = handle_request($_SERVER, file_get_contents('php://input') ?: '', 'db');
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}
