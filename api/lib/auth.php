<?php
// Real bcrypt (cost 10) so an unknown email costs the same time as a wrong password.
const DUMMY_HASH = '$2y$10$gVn.N0.8iJdSFej0CZk3vu6Ws81wIzF7h2uJ9Bdm.ZB.H1jIyH2GK';

function cookie_secure(array $server): bool {
    if (!empty($server['HTTPS']) && strtolower($server['HTTPS']) !== 'off') return true;
    return in_array($server['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && strtolower($server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function start_session(array $server): void {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '28800');
    session_name('ifind');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => cookie_secure($server)]);
    session_start();
}

function end_session(): void {
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
}

function find_actor(PDO $db, int $id): ?array {
    $st = $db->prepare('SELECT u.user_id, u.role_id, u.institutional_email, u.school_id_no, u.last_name, u.first_name, u.department, u.contact_no, u.account_status, u.date_registered, u.must_change_password, r.role_name
        FROM `user` u JOIN role r ON r.role_id = u.role_id WHERE u.user_id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function current_actor(PDO $db): ?array {
    $id = $_SESSION['user_id'] ?? null;
    if (!is_int($id)) return null;
    $row = find_actor($db, $id);
    if (!$row || $row['institutional_email'] !== ($_SESSION['email'] ?? null) || $row['account_status'] !== 'active') {
        end_session();
        return null;
    }
    return $row;
}

function set_audit_context(PDO $db, ?int $userId, string $ip): void {
    $db->prepare('SET @app_user_id = ?, @app_ip = ?')->execute([$userId, $ip]);
}

function me_payload(?array $actor): array {
    return ['user' => $actor, 'role' => $actor['role_name'] ?? null,
        'can' => $actor ? actions_for_role($actor['role_name']) : [], 'testing' => (bool)(config()['testing'] ?? false)];
}

function action_me(PDO $db, ?array $actor, array $in): array { return me_payload($actor); }

function action_signOut(PDO $db, ?array $actor, array $in): null { end_session(); return null; }

// Behind cloudflared every request comes from loopback; trust its header only then.
function client_ip(array $server): string {
    $ip = $server['REMOTE_ADDR'] ?? '';
    return in_array($ip, ['127.0.0.1', '::1'], true) ? ($server['HTTP_CF_CONNECTING_IP'] ?? $ip) : $ip;
}

/** Public sign-up: always a Student, always pending until an administrator approves it (the email is not verified, the ID photo is the check). */
function action_signUp(PDO $db, ?array $actor, array $in): null {
    $email = strtolower(str_in($in['email'] ?? null));
    $first = str_in($in['firstName'] ?? null); $last = str_in($in['lastName'] ?? null);
    $sid = str_in($in['schoolId'] ?? null); $dept = str_in($in['department'] ?? null);
    $password = is_string($in['password'] ?? null) ? $in['password'] : '';
    $photo = is_array($in['photo'] ?? null) && is_string($in['photo']['dataUrl'] ?? null) ? $in['photo']['dataUrl'] : '';
    if (!preg_match('/^[a-z0-9._-]{1,64}@qcu\.edu\.ph$/', $email)) throw new ApiError(400, 'Use your @qcu.edu.ph email.');
    if ($first === '' || $last === '' || mb_strlen($first) > 100 || mb_strlen($last) > 100) throw new ApiError(400, 'Enter your first and last name.');
    if (!preg_match('/^\d{2}-\d{4,6}$/', $sid)) throw new ApiError(400, 'Enter your school ID number, like 25-9001.');
    if (mb_strlen($dept) > 150) throw new ApiError(400, 'Keep the department under 150 characters.');
    if (strlen($password) < 8 || strlen($password) > 72) throw new ApiError(400, 'Use a password of 8 to 72 characters.'); // bcrypt ignores bytes past 72
    if ($photo === '') throw new ApiError(400, 'Add a photo of your school ID.');

    // Counts every try, so an anonymous visitor can't fill the disk with uploads.
    $key = 'signup|' . client_ip($_SERVER);
    $st = $db->prepare('SELECT COUNT(*) FROM sign_in_attempt WHERE email = ? AND attempted_at > NOW() - INTERVAL 1 HOUR');
    $st->execute([$key]);
    if ((int)$st->fetchColumn() >= 5) throw new ApiError(429, 'Too many sign-up tries. Wait an hour and try again.');
    $db->prepare('INSERT INTO sign_in_attempt (email) VALUES (?)')->execute([$key]);

    $taken = new ApiError(400, 'That email already has an account.');
    $st = $db->prepare('SELECT 1 FROM `user` WHERE institutional_email = ?');
    $st->execute([$email]);
    if ($st->fetchColumn()) throw $taken;

    $path = save_upload($photo, 'ids', IMAGE_MIMES);
    try {
        $db->prepare("INSERT INTO `user` (role_id, institutional_email, password_hash, school_id_no, last_name, first_name, department, school_id_photo, account_status)
            VALUES ((SELECT role_id FROM role WHERE role_name = 'Student'), ?, ?, ?, ?, ?, ?, ?, 'pending')")
            ->execute([$email, password_hash($password, PASSWORD_DEFAULT), $sid, $last, $first, $dept !== '' ? $dept : null, $path]);
    } catch (PDOException $e) {
        delete_uploads([$path]);
        throw $e->getCode() === '23000' ? $taken : $e; // two sign-ups for one email at once
    }
    return null;
}

function action_signIn(PDO $db, ?array $actor, array $in): array {
    $email = is_string($in['email'] ?? null) ? strtolower(trim($in['email'])) : '';
    $password = is_string($in['password'] ?? null) ? $in['password'] : '';

    // The lock is per email and caller, so a stranger's wrong tries can't lock the real user out.
    $key = $email . '|' . client_ip($_SERVER);
    $st = $db->prepare('SELECT COUNT(*) FROM sign_in_attempt WHERE email = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE');
    $st->execute([$key]);
    if ((int)$st->fetchColumn() >= 5) throw new ApiError(429, 'Too many tries. Wait 15 minutes and try again.');

    $st = $db->prepare('SELECT user_id, institutional_email, password_hash, account_status FROM `user` WHERE institutional_email = ?');
    $st->execute([$email]);
    $row = $st->fetch();
    // Always verify, so unknown emails and NULL hashes take the same time.
    $ok = password_verify($password, $row['password_hash'] ?? DUMMY_HASH) && $row && $row['password_hash'] !== null;
    if (!$ok) {
        $db->prepare('INSERT INTO sign_in_attempt (email) VALUES (?)')->execute([$key]);
        throw new ApiError(400, 'Wrong email or password.');
    }
    if ($row['account_status'] === 'pending') throw new ApiError(403, 'Your account is waiting for approval from the MIS Office.');
    if ($row['account_status'] !== 'active') throw new ApiError(403, 'This account is suspended. Contact the MIS Office.');

    $db->prepare('DELETE FROM sign_in_attempt WHERE email = ?')->execute([$key]);
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
    $_SESSION = ['user_id' => (int)$row['user_id'], 'email' => $row['institutional_email']];
    return me_payload(find_actor($db, (int)$row['user_id']));
}

/** Any signed-in user. Also how a reset password is replaced, so the administrator stops knowing it. */
function action_changePassword(PDO $db, ?array $actor, array $in): null {
    $actor = require_actor($actor);
    $current = is_string($in['current'] ?? null) ? $in['current'] : '';
    $new = is_string($in['new'] ?? null) ? $in['new'] : '';
    $st = $db->prepare('SELECT password_hash FROM `user` WHERE user_id = ?');
    $st->execute([$actor['user_id']]);
    $hash = $st->fetchColumn();
    if (!is_string($hash) || !password_verify($current, $hash)) throw new ApiError(400, 'Your current password is wrong.');
    if (strlen($new) < 8 || strlen($new) > 72) throw new ApiError(400, 'Use a password of 8 to 72 characters.');
    if ($new === $current) throw new ApiError(400, 'Choose a different password.');
    $db->prepare('UPDATE `user` SET password_hash = ?, must_change_password = 0 WHERE user_id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), $actor['user_id']]);
    return null;
}
