<?php
const UPLOAD_ERROR = 'Only JPG, PNG or WebP images up to 2 MB.';
const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

/** Saves a base64 data: URL under uploads/<kind>/ and returns the relative path. The extension comes from the sniffed type, never the client. */
function save_upload(string $dataUrl, string $kind, array $allowedMimes): string {
    $bad = fn() => new ApiError(400, UPLOAD_ERROR);
    if (!in_array($kind, ['items', 'proofs', 'signatures', 'ids'], true)) throw new RuntimeException("Bad upload kind $kind");
    if (!str_starts_with($dataUrl, 'data:')) throw $bad();
    $comma = strpos($dataUrl, ',');
    if ($comma === false || !str_ends_with(substr($dataUrl, 0, $comma), ';base64')) throw $bad();
    $b64 = substr($dataUrl, $comma + 1);
    if (strlen($b64) > 2796204) throw $bad();
    $bytes = base64_decode($b64, true);
    if ($bytes === false || $bytes === '' || strlen($bytes) > 2 * 1024 * 1024) throw $bad();
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if ($ext === null || !in_array($mime, $allowedMimes, true)) throw $bad();
    $dir = dirname(__DIR__, 2) . "/uploads/$kind";
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Cannot create upload folder.');
    $name = bin2hex(random_bytes(16)) . ".$ext";
    if (file_put_contents("$dir/$name", $bytes, LOCK_EX) !== strlen($bytes)) throw new RuntimeException('Upload write failed.');
    return "uploads/$kind/$name";
}

/** Saves up to $max images; if one fails, removes the ones already saved and rethrows. */
function save_uploads(array $files, string $kind, int $max = 3): array {
    $saved = [];
    try {
        foreach (array_slice(array_values($files), 0, $max) as $f) {
            $saved[] = save_upload(is_array($f) && is_string($f['dataUrl'] ?? null) ? $f['dataUrl'] : '', $kind, IMAGE_MIMES);
        }
    } catch (Throwable $e) {
        delete_uploads($saved);
        throw $e;
    }
    return $saved;
}

function delete_uploads(array $paths): void {
    foreach ($paths as $p) @unlink(dirname(__DIR__, 2) . '/' . $p);
}
