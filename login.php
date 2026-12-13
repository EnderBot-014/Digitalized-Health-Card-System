<?php
include 'connection.php';
require __DIR__ . '/config.php';

if (current_user() !== null) {
    redirect('dashboard.php');
}
$flash    = flash_get();
$forgot   = isset($_GET['forgot']);
$register = isset($_GET['register']);
$old      = $_SESSION['reg_old'] ?? [];
unset($_SESSION['reg_old']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $register ? 'Create account' : 'Login' ?> - <?= e(OFFICE_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-body">
<main class="auth-card">
    <div class="auth-brand">
        <?= logo_svg(64) ?>
        <h1><?= e(OFFICE_NAME) ?></h1>
        <p class="muted"><?= e(OFFICE_TAGLINE) ?></p>
    </div>

    <?php if ($register): ?>
        <h2>Create account</h2>
        <p class="muted">Request staff access to the Digitalized Health Card System. An administrator must approve your account before you can sign in.</p>
    <?php else: ?>
        <h2>Welcome back</h2>
        <p class="muted">Sign in to access the Digitalized Health Card System</p>
    <?php endif; ?>

    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <?php if ($forgot && !$register): ?>
        <div class="alert alert-info" role="status">
            Passwords are reset by an administrator. Please contact the Office of the City Health IT desk.
        </div>
    <?php endif; ?>

    <?php if ($register): ?>
    <form action="register.php" method="post" autocomplete="off">
        <?= csrf_field() ?>
        <div class="field">
            <label for="reg_name">Full name</label>
            <input type="text" id="reg_name" name="name" required maxlength="100" autofocus
                   autocomplete="name" value="<?= e($old['name'] ?? '') ?>" placeholder="Enter your full name">
        </div>
        <div class="field">
            <label for="reg_username">Username</label>
            <input type="text" id="reg_username" name="username" required maxlength="50"
                   pattern="[A-Za-z0-9._\-]{3,50}" autocomplete="username"
                   value="<?= e($old['username'] ?? '') ?>" placeholder="3-50 letters, numbers, . _ -">
        </div>
        <div class="field">
            <label for="reg_email">Email</label>
            <input type="email" id="reg_email" name="email" required maxlength="190"
                   autocomplete="email" value="<?= e($old['email'] ?? '') ?>" placeholder="name@example.com">
        </div>
        <div class="field">
            <label for="reg_password">Password</label>
            <input type="password" id="reg_password" name="password" required minlength="8"
                   autocomplete="new-password" placeholder="At least 8 characters">
        </div>
        <div class="field">
            <label for="reg_confirm">Confirm password</label>
            <input type="password" id="reg_confirm" name="password_confirm" required minlength="8"
                   autocomplete="new-password" placeholder="Re-enter your password">
        </div>
        <button type="submit" class="btn btn-primary btn-block">Create account</button>
    </form>
    <p class="auth-note muted">Already have an account? <a href="login.php" class="link">Sign in</a></p>

    <?php else: ?>
    <form action="authenticate.php" method="post" autocomplete="off" novalidate>
        <?= csrf_field() ?>
        <div class="field">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" required autofocus
                   autocomplete="username" placeholder="Enter your username">
        </div>
        <div class="field">
            <label for="password">Password</label>
            <div class="input-affix">
                <input type="password" id="password" name="password" required
                       autocomplete="current-password" placeholder="Enter your password">
                <button type="button" class="affix-btn" id="togglePassword" aria-label="Show password">
                    <span class="eye-on"><?= icon('eye', 18) ?></span>
                    <span class="eye-off" hidden><?= icon('eye-off', 18) ?></span>
                </button>
            </div>
        </div>
        <div class="row-between">
            <label class="check"><input type="checkbox" name="remember" value="1"> Remember me</label>
            <a href="login.php?forgot=1" class="link">Forgot password?</a>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Login</button>
    </form>
    <p class="auth-note muted">Don't have an account? <a href="login.php?register=1" class="link">Create account</a></p>

    <?php if (SHOW_PROTOTYPE_NOTE): ?>
        <p class="auth-note muted">Prototype access: enter any username and password.</p>
    <?php endif; ?>
    <?php endif; ?>
</main>
<script src="assets/js/script.js"></script>
</body>
</html>
