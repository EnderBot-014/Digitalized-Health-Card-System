<?php
include 'connection.php';
/** verify.php - OTP entry screen (used for login and sensitive profile changes). */
require __DIR__ . '/config.php';

$uid = (int) ($_SESSION['pending_user_id'] ?? 0);
if ($uid === 0) {
    redirect('login.php');
}
$stmt = db()->prepare('SELECT email FROM Users WHERE id = ?');
$stmt->execute([$uid]);
$email = $stmt->fetchColumn();
if ($email === false) {
    unset($_SESSION['pending_user_id'], $_SESSION['pending_purpose']);
    redirect('login.php');
}

$purpose = $_SESSION['pending_purpose'] ?? 'login';
$flash   = flash_get();
$debug   = APP_DEBUG ? ($_SESSION['debug_otp'] ?? null) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify your identity - <?= e(OFFICE_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-body">
<main class="auth-card">
    <div class="auth-brand">
        <?= logo_svg(64) ?>
        <h1><?= e(OFFICE_NAME) ?></h1>
        <p class="muted"><?= e(OFFICE_TAGLINE) ?></p>
    </div>

    <h2>Verify it's you</h2>
    <p class="muted">
        We sent a 6-digit code to <strong><?= e(mask_email((string) $email)) ?></strong>.
        It is valid for <?= (int) OTP_TTL_MINUTES ?> minutes.
        <?= $purpose === 'profile' ? 'Enter it to confirm your profile change.' : '' ?>
    </p>

    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <?php if ($debug): ?>
        <div class="alert alert-info">DEBUG MODE - e-mail failed. Code: <strong><?= e($debug) ?></strong></div>
    <?php endif; ?>

    <form action="process_otp.php" method="post" autocomplete="off">
        <?= csrf_field() ?>
        <div class="field">
            <label for="code">Verification code</label>
            <input type="text" id="code" name="code" class="otp-input" inputmode="numeric"
                   pattern="[0-9]{6}" maxlength="6" required autofocus placeholder="000000"
                   autocomplete="one-time-code">
        </div>
        <button type="submit" class="btn btn-primary btn-block">Verify</button>
    </form>

    <div class="row-between auth-links">
        <form action="process_otp.php" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="resend" value="1">
            <button type="submit" class="link-btn">Resend code</button>
        </form>
        <a class="link" href="<?= $purpose === 'profile' ? 'user_settings.php' : 'logout.php' ?>">Cancel</a>
    </div>
</main>
<script src="assets/js/script.js"></script>
</body>
</html>
