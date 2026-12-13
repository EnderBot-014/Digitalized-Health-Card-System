<?php
include 'connection.php';
/**
 * update_preferences.php
 *  - AJAX (sidebar toggles): dark_mode and/or sidebar_collapsed, saved immediately.
 *  - Form post (user_settings.php): dark mode + theme color are saved immediately.
 *    A changed display name, e-mail or password is a sensitive profile update: it is
 *    validated, held in the session, and applied only after the 6-digit OTP sent to the
 *    CURRENT e-mail address is confirmed (verify.php / process_otp.php).
 */
require __DIR__ . '/config.php';
$user = require_login();
require_post();
csrf_verify();

$pdo  = db();
$full = !empty($_POST['full_form']);

// ---- AJAX toggles from the sidebar ------------------------------------------------
if (!$full) {
    $sets = [];
    $params = [];
    if (isset($_POST['dark_mode'])) {
        $sets[]   = 'dark_mode = ?';
        $params[] = $_POST['dark_mode'] === '1' ? 1 : 0;
    }
    if (isset($_POST['sidebar_collapsed'])) {
        $sets[]   = 'sidebar_collapsed = ?';
        $params[] = $_POST['sidebar_collapsed'] === '1' ? 1 : 0;
    }
    if ($sets) {
        $params[] = $user['id'];
        $pdo->prepare('UPDATE Users SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
    }
    if (is_ajax()) {
        json_response(['ok' => true]);
    }
    redirect('user_settings.php');
}

// ---- Settings form ------------------------------------------------------------------
$name    = trim((string) ($_POST['display_name'] ?? ''));
$email   = strtolower(trim((string) ($_POST['email'] ?? '')));
$current = (string) ($_POST['current_password'] ?? '');
$newPw   = (string) ($_POST['new_password'] ?? '');
$confirm = (string) ($_POST['confirm_password'] ?? '');

$errors = [];
if ($name === '' || mb_strlen($name) > 100) {
    $errors[] = 'Enter a display name (up to 100 characters).';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
    $errors[] = 'Enter a valid e-mail address.';
} elseif (strcasecmp($email, (string) $user['email']) !== 0) {
    $dup = $pdo->prepare('SELECT COUNT(*) FROM Users WHERE email = ? AND id <> ?');
    $dup->execute([$email, $user['id']]);
    if ((int) $dup->fetchColumn() > 0) {
        $errors[] = 'That e-mail address is already used by another account.';
    }
}

$changePassword = ($newPw !== '' || $confirm !== '' || $current !== '');
if ($changePassword) {
    $hash = $pdo->prepare('SELECT password_hash FROM Users WHERE id = ?');
    $hash->execute([$user['id']]);
    if ($current === '' || !password_verify($current, (string) $hash->fetchColumn())) {
        $errors[] = 'Your current password is incorrect.';
    }
    if (mb_strlen($newPw) < MIN_PASSWORD_LENGTH) {
        $errors[] = 'The new password must be at least ' . MIN_PASSWORD_LENGTH . ' characters.';
    }
    if ($newPw !== $confirm) {
        $errors[] = 'The new passwords do not match.';
    }
    if ($newPw !== '' && $newPw === $current) {
        $errors[] = 'The new password must be different from the current one.';
    }
}

if ($errors) {
    $_SESSION['settings_old'] = ['name' => $name, 'email' => $email];
    flash_set('error', implode(' ', $errors));
    redirect('user_settings.php');
}

// Non-sensitive preferences are saved right away
$sets   = ['dark_mode = ?'];
$params = [empty($_POST['dark_mode']) ? 0 : 1];
$theme  = strtoupper((string) ($_POST['theme_color'] ?? ''));
if (in_array($theme, ['BLUE', 'GREEN', 'RED', 'YELLOW'], true)) {
    $sets[]   = 'theme_color = ?';
    $params[] = $theme;
}
$params[] = $user['id'];
$pdo->prepare('UPDATE Users SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);

// Sensitive changes go through the OTP
$pending = [];
if ($name !== $user['name']) {
    $pending['name'] = $name;
}
if (strcasecmp($email, (string) $user['email']) !== 0) {
    $pending['email'] = $email;
}
if ($changePassword) {
    $pending['password_hash'] = password_hash($newPw, PASSWORD_DEFAULT);
}

if (!$pending) {
    flash_set('success', 'Your preferences have been saved.');
    redirect('user_settings.php');
}

$_SESSION['pending_profile'] = $pending;
$_SESSION['pending_user_id'] = (int) $user['id'];
$_SESSION['pending_purpose'] = 'profile';

if (!issue_otp($user, 'profile') && !APP_DEBUG) {
    unset($_SESSION['pending_profile'], $_SESSION['pending_user_id'], $_SESSION['pending_purpose']);
    flash_set('error', 'Preferences saved, but the verification e-mail for your profile change could not be sent.');
    redirect('user_settings.php');
}
flash_set('info', 'Preferences saved. Enter the code we e-mailed you to confirm your profile change.');
redirect('verify.php');
