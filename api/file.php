<?php
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/http.php';
require_once __DIR__ . '/lib/permissions.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/custody.php';

/** The stored row (with file_path) when this actor may see the file, else null. */
function file_allowed(PDO $db, ?array $actor, string $kind, int $id): ?array {
    if ($actor === null) return null;
    $uid = (int)$actor['user_id'];
    switch ($kind) {
        case 'item':
            $row = row1($db, 'SELECT p.file_path, r.report_type, r.reporter_id FROM item_photo p JOIN item_report r ON r.report_id = p.report_id WHERE p.photo_id = ?', [$id]);
            if (!$row) return null;
            // Same rule as action_item: lost reports are private to their reporter and the office.
            if ($row['report_type'] === 'lost' && (int)$row['reporter_id'] !== $uid && !can($actor, 'officeWork')) return null;
            return $row;
        case 'proof':
            $row = row1($db, 'SELECT p.file_path, c.claimant_id FROM claim_proof p JOIN claim c ON c.claim_id = p.claim_id WHERE p.proof_id = ?', [$id]);
            return $row && ((int)$row['claimant_id'] === $uid || can($actor, 'reviewClaims')) ? $row : null;
        case 'idphoto':
            return can($actor, 'reviewSignups') ? row1($db, 'SELECT school_id_photo AS file_path FROM `user` WHERE user_id = ?', [$id]) : null;
        case 'signature':
            return can($actor, 'officeWork') ? row1($db, 'SELECT digital_signature AS file_path FROM retrieval_log WHERE retrieval_id = ?', [$id]) : null;
    }
    return null;
}

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    $notFound = function () { http_response_code(404); header('Content-Type: text/plain'); header('X-Content-Type-Options: nosniff'); echo 'Not found'; exit; };
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) $notFound();
    $kind = $_GET['kind'] ?? null;
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if (!is_string($kind) || $id === false || $id < 1) $notFound();
    try {
        start_session($_SERVER);
        $db = db();
        $actor = current_actor($db);
        session_write_close();
        $row = file_allowed($db, $actor, $kind, $id);
    } catch (Throwable $e) { error_log((string)$e); $notFound(); }
    $folder = ['item' => 'items', 'proof' => 'proofs', 'signature' => 'signatures', 'idphoto' => 'ids'][$kind] ?? '';
    $path = $row['file_path'] ?? '';
    if (!preg_match('#^uploads/(items|proofs|signatures|ids)/[0-9a-f]{32}\.(jpg|png|webp)$#', $path, $m) || $m[1] !== $folder) $notFound();
    $file = dirname(__DIR__) . '/' . $path;
    if (!is_file($file)) $notFound();
    header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$m[2]]);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: private, max-age=300');
    if ($_SERVER['REQUEST_METHOD'] === 'GET') readfile($file);
}
