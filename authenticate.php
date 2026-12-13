<?php
include 'connection.php';
/** authenticate.php - step 1 of login: check credentials, then send the OTP. */
require __DIR__ . '/config.php';
require_post();
csrf_verify();

const MAX_FAILED_LOGINS = 5;
const LOCK_MINUTES = 15;

$username = trim((string) ($_POST['username'] ?? ''));
$password = (string) ($_POST['password'] ?? '');
$remember = !empty($_POST['remember']);

if ($username === '' || $password === '') {
    flash_set('error', 'Enter your username and password.');
    redirect('login.php');
}

$pdo  = db();
$stmt = $pdo->prepare(
    'SELECT *, (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked
       FROM Users WHERE username = ? OR email = ? LIMIT 1'
);
$stmt->execute([$username, $username]);
$user = $stmt->fetch();

$genericError = 'Incorrect username or password.';

if (!$user) {
    password_verify($password, '$2y$10$usesomesillystringforsaltandnotarealhashxxxxxxxxxxxxxxxxx'); // timing
    flash_set('error', $genericError);
    redirect('login.php');
}

if ((int) $user['is_locked'] === 1) {
    flash_set('error', 'Too many failed attempts. Try again in a few minutes.');
    redirect('login.php');
}

if (!password_verify($password, $user['password_hash'])) {
    $fails = (int) $user['failed_logins'] + 1;
    if ($fails >= MAX_FAILED_LOGINS) {
        $pdo->prepare('UPDATE Users SET failed_logins = 0, locked_until = DATE_ADD(NOW(), INTERVAL ' . LOCK_MINUTES . ' MINUTE) WHERE id = ?')
            ->execute([$user['id']]);
    } else {
        $pdo->prepare('UPDATE Users SET failed_logins = ? WHERE id = ?')->execute([$fails, $user['id']]);
    }
    flash_set('error', $genericError);
    redirect('login.php');
}

if ((int) $user['is_verified'] !== 1) {
    flash_set('error', 'This account is not active. Contact your administrator.');
    redirect('login.php');
}

$pdo->prepare('UPDATE Users SET failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$user['id']]);

if (!issue_otp($user, 'login') && !APP_DEBUG) {
    flash_set('error', 'We could not send the verification e-mail. Please try again or contact your administrator.');
    redirect('login.php');
}

session_regenerate_id(true);
$_SESSION['pending_user_id'] = (int) $user['id'];
$_SESSION['pending_purpose'] = 'login';
$_SESSION['pending_remember'] = $remember;
redirect('verify.php');
