<?php
class ApiError extends Exception {
    public function __construct(int $status, string $message) { parent::__construct($message, $status); }
}

function fail_payload(string $message): array { return ['ok' => false, 'error' => $message]; }

/** Returns [status, payload]. Uses ACTIONS from api/index.php. */
function handle_request(array $server, string $body, callable $dbFactory): array {
    if (($server['REQUEST_METHOD'] ?? '') !== 'POST') return [405, fail_payload('Bad request.')];
    if (($server['HTTP_X_IFIND'] ?? '') !== '1') return [400, fail_payload('Bad request.')];
    parse_str($server['QUERY_STRING'] ?? '', $q);
    $name = $q['action'] ?? null;
    if (!is_string($name) || !isset(ACTIONS[$name])) return [404, fail_payload('Not found.')];
    if (trim($body) === '') $in = [];
    else {
        try { $in = json_decode($body, true, 64, JSON_THROW_ON_ERROR); } catch (JsonException) { $in = null; }
        if (!is_array($in)) return [400, fail_payload('Bad request.')];
    }
    try { $db = $dbFactory(); } catch (PDOException) {
        return [503, fail_payload('The database is not running. Start MySQL in XAMPP.')];
    } catch (Throwable $e) {
        error_log((string)$e);
        return [500, fail_payload('Something went wrong. Try again.')];
    }
    try {
        $actor = current_actor($db);
        // A reset password is known to the administrator, so nothing else works until the user replaces it.
        if (($actor['must_change_password'] ?? 0) && !in_array($name, ['me', 'signOut', 'changePassword'], true)) throw new ApiError(403, 'Choose a new password first.');
        set_audit_context($db, $actor['user_id'] ?? null, client_ip($server));
        $data = (ACTIONS[$name])($db, $actor, $in);
        return [200, ['ok' => true, 'data' => $data]];
    } catch (ApiError $e) {
        if ($db->inTransaction()) $db->rollBack();
        return [$e->getCode(), fail_payload($e->getMessage())];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log((string)$e);
        return [500, fail_payload('Something went wrong. Try again.')];
    }
}
