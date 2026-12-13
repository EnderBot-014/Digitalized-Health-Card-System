<?php
include 'connection.php';
require __DIR__ . '/config.php';
$user = require_login();

$themes = [
    'BLUE'   => '#2563eb',
    'GREEN'  => '#15803d',
    'RED'    => '#dc2626',
    'YELLOW' => '#ca8a04',
];

// Values to show again if the last save was rejected
$old = $_SESSION['settings_old'] ?? [];
unset($_SESSION['settings_old']);
$nameValue  = $old['name']  ?? $user['name'];
$emailValue = $old['email'] ?? $user['email'];

$pageTitle = 'User Settings';
$activeNav = 'settings';
require __DIR__ . '/header.php';
?>
<div class="page-head">
    <div><h1>User Settings</h1></div>
</div>

<form method="post" action="update_preferences.php" class="settings-stack" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="full_form" value="1">

    <section class="card form-card">
        <div class="card-head">
            <h2>Profile</h2>
            <p class="muted">Choose how your name appears and which e-mail address receives your sign-in codes.</p>
        </div>
        <div class="field">
            <label for="display_name">Display name</label>
            <input type="text" id="display_name" name="display_name" required maxlength="100"
                   value="<?= e($nameValue) ?>" autocomplete="name">
        </div>
        <div class="field">
            <label for="email">E-mail</label>
            <input type="email" id="email" name="email" required maxlength="190"
                   value="<?= e($emailValue) ?>" autocomplete="email">
            <small class="muted">Changing your name, e-mail or password needs a 6-digit code sent to <?= e(mask_email($user['email'])) ?>.</small>
        </div>
    </section>

    <section class="card form-card">
        <div class="card-head">
            <h2>Password</h2>
            <p class="muted">Leave these boxes empty to keep your current password.</p>
        </div>
        <div class="field">
            <label for="current_password">Current password</label>
            <input type="password" id="current_password" name="current_password" autocomplete="current-password">
        </div>
        <div class="form-grid">
            <div class="field">
                <label for="new_password">New password</label>
                <input type="password" id="new_password" name="new_password" minlength="<?= MIN_PASSWORD_LENGTH ?>"
                       autocomplete="new-password" placeholder="At least <?= MIN_PASSWORD_LENGTH ?> characters">
            </div>
            <div class="field">
                <label for="confirm_password">Confirm new password</label>
                <input type="password" id="confirm_password" name="confirm_password" minlength="<?= MIN_PASSWORD_LENGTH ?>"
                       autocomplete="new-password">
            </div>
        </div>
    </section>

    <section class="card form-card">
        <div class="card-head">
            <h2>Workspace preferences</h2>
            <p class="muted">These settings follow your account on any computer.</p>
        </div>
        <label class="switch-row switch-row-lg" for="pref_dark">
            <span>
                <strong>Dark mode</strong>
                <small class="muted">Use a dark background for the main workspace.</small>
            </span>
            <span class="switch">
                <input type="checkbox" id="pref_dark" name="dark_mode" value="1" <?= $user['dark_mode'] ? 'checked' : '' ?>>
                <span class="slider"></span>
            </span>
        </label>
    </section>

    <section class="card form-card">
        <div class="card-head">
            <h2>Theme Color</h2>
            <p class="muted">Select the accent color used for buttons, links, the calendar and the active menu item.</p>
        </div>
        <div class="theme-options" role="radiogroup" aria-label="Theme color">
            <?php foreach ($themes as $name => $hex): ?>
                <label class="theme-option">
                    <input type="radio" name="theme_color" value="<?= $name ?>" <?= $user['theme_color'] === $name ? 'checked' : '' ?>>
                    <span class="swatch" style="background:<?= $hex ?>"></span>
                    <span><?= $name ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    </section>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save changes</button>
    </div>
</form>
<?php require __DIR__ . '/footer.php'; ?>
