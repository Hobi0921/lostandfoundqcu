<?php
// Dev-server router (php -S). Blocks private paths despite Windows quirks: case, 8.3 names, ::$DATA, trailing dots, backslashes.
function router_blocks(string $path): bool {
    $path = strtolower(str_replace('\\', '/', $path));
    if (strpbrk($path, ":~\0") !== false) return true;
    $segs = [];
    foreach (explode('/', $path) as $s) {
        if ($s !== '' && $s[0] === '.') return true; // before trimming, or ".." would vanish
        $s = rtrim($s, '. ');
        if ($s !== '') $segs[] = $s;
    }
    if (!$segs) return false;
    if (str_starts_with($segs[0], 'config') || in_array($segs[0], ['database', 'uploads', 'tests', 'router.php'], true)) return true; // config* also catches backups like config.php.bak
    return $segs[0] === 'api' && ($segs[1] ?? '') === 'lib';
}

if (PHP_SAPI === 'cli-server') {
    $uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '');
    if (router_blocks($uri) || router_blocks($_SERVER['SCRIPT_NAME'] ?? '')) {
        http_response_code(404);
        header('Content-Type: text/plain');
        echo 'Not found';
        return true;
    }
    return false;
}
