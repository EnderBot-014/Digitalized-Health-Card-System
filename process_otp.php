<?php
include 'connection.php';
/** process_otp.php - validates (or re-sends) the OTP for login and profile changes. */
require __DIR__ . '/config.php';
require_post();
csrf_verify();

$uid     = (int) ($_SESSION['pending_user_id'] ?? 0);
$purpose = (string) ($_SESSION['pending_purpose'] ?? '');
if ($uid === 0 || !in_array($purpose, ['login', 'profile'], true)) {
    redirect('login.php');
}

$pdo  = db();
$stmt = $pdo->prepare(
    'SELECT *, (otp_expires_at IS NOT NULL AND otp_expires_at > NOW()) AS otp_valid,
              TIMESTAMPDIFF(SECOND, otp_sent_at, NOW()) AS since_sent
       FROM Users WHERE id = ? AND is_verified = 1'
);
$stmt->execute([$uid]);
$user = $stmt->fetch();
if (!$user) {
    unset($_SESSION['pending_user_id'], $_SESSION['pending_purpose']);
    redirect('login.php');
}

// ---- Resend ---------------------------------------------------------------
if (!empty($_POST['resend'])) {
    if ($user['since_sent'] !== null && (int) $user['since_sent'] < 30) {
        flash_set('error', 'Please wait a few seconds before requesting another code.');
    } elseif (issue_otp($user, $purpose) || APP_DEBUG) {
        flash_set('success', 'A new code has been sent.');
    } else {
        flash_set('error', 'We could not send the e-mail. Please try again later.');
    }
    redirect('verify.php');
}

// ---- Check the code ---------------------------------------------------------
$code = preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));

if ($user['otp_code'] === null || $user['otp_purpose'] !== $purpose || (int) $user['otp_valid'] !== 1) {
    flash_set('error', 'That code has expired. Request a new one.');
    redirect('verify.php');
}
if ((int) $user['otp_attempts'] >= OTP_MAX_ATTEMPTS) {
    $pdo->prepare('UPDATE Users SET otp_code = NULL, otp_expires_at = NULL WHERE id = ?')->execute([$uid]);
    flash_set('error', 'Too many incorrect codes. Request a new one.');
    redirect('verify.php');
}

$pdo->prepare('UPDATE Users SET otp_attempts = otp_attempts + 1 WHERE id = ?')->execute([$uid]);

if (strlen($code) !== 6 || !password_verify($code, $user['otp_code'])) {
    flash_set('error', 'Incorrect code. Check the e-mail and try again.');
    redirect('verify.php');
}

// Success: burn the OTP
$pdo->prepare('UPDATE Users SET otp_code = NULL, otp_purpose = NULL, otp_expires_at = NULL, otp_attempts = 0 WHERE id = ?')
    ->execute([$uid]);
unset($_SESSION['debug_otp']);

if ($purpose === 'login') {
    $remember = !empty($_SESSION['pending_remember']);
    session_regenerate_id(true);
    $_SESSION['user_id']       = $uid;
    $_SESSION['remember']      = $remember;
    $_SESSION['last_activity'] = time();
    unset($_SESSION['pending_user_id'], $_SESSION['pending_purpose'], $_SESSION['pending_remember']);

    $pdo->prepare('UPDATE Users SET last_login_at = NOW() WHERE id = ?')->execute([$uid]);

    if ($remember) {
        setcookie(session_name(), session_id(), [
            'expires'  => time() + 30 * 86400,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => is_https(),
        ]);
    }
    redirect('dashboard.php');
}

// purpose === 'profile': apply the change that was waiting for confirmation
if ((int) ($_SESSION['user_id'] ?? 0) !== $uid) {
    redirect('login.php');
}
$pending = $_SESSION['pending_profile'] ?? null;
unset($_SESSION['pending_user_id'], $_SESSION['pending_purpose'], $_SESSION['pending_profile']);

if (is_array($pending) && $pending) {
    $sets = [];
    $vals = [];
    $done = [];
    if (isset($pending['name'])) {
        $sets[] = 'name = ?';
        $vals[] = $pending['name'];
        $done[] = 'display name';
    }
    if (isset($pending['email'])) {
        $sets[] = 'email = ?';
        $vals[] = $pending['email'];
        $done[] = 'e-mail';
    }
    if (isset($pending['password_hash'])) {
        $sets[] = 'password_hash = ?';
        $vals[] = $pending['password_hash'];
        $done[] = 'password';
    }
    if ($sets) {
        $vals[] = $uid;
        try {
            $pdo->prepare('UPDATE Users SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
            if (isset($pending['password_hash'])) {
                session_regenerate_id(true);   // new session id after a credential change
            }
            $last = array_pop($done);
            $list = $done ? implode(', ', $done) . ' and ' . $last : $last;
            flash_set('success', 'Your ' . $list . ' ' . ($done ? 'were' : 'was') . ' updated.');
        } catch (PDOException $ex) {
            flash_set('error', $ex->getCode() === '23000'
                ? 'That e-mail address was taken in the meantime. Nothing was changed.'
                : 'Your profile could not be updated. Please try again.');
            if ($ex->getCode() !== '23000') {
                error_log('process_otp: ' . $ex->getMessage());
            }
        }
    }
}
redirect('user_settings.php');
