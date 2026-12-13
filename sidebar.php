<?php
/** sidebar.php - dark left navigation. Uses $user and $activeNav from header.php. */
$navItems = [
    'dashboard'  => ['Dashboard',     'dashboard.php',     'dashboard'],
    'processing' => ['Processing',    'processing.php',    'processing'],
    'releasing'  => ['Releasing',     'releasing.php',     'releasing'],
    'pending'    => ['Pending',       'pending.php',       'pending'],
    'booking'    => ['Booking',       'booking.php',       'booking'],
    'reports'    => ['Reports',       'reports.php',       'reports'],
    'settings'   => ['User Settings', 'user_settings.php', 'settings'],
];
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-top">
        <div class="brand">
            <?= logo_svg(44) ?>
            <div class="brand-text">
                <strong><?= e(OFFICE_NAME) ?></strong>
                <small><?= e(OFFICE_TAGLINE) ?></small>
            </div>
        </div>
        <button type="button" class="icon-btn sidebar-toggle" id="sidebarToggle" aria-label="Toggle sidebar">
            <?= icon('menu', 20) ?>
        </button>
    </div>

    <nav class="nav" aria-label="Main">
        <?php foreach ($navItems as $key => [$label, $href, $ico]): ?>
            <a href="<?= e($href) ?>" class="nav-item<?= $activeNav === $key ? ' active' : '' ?>"
               <?= $activeNav === $key ? 'aria-current="page"' : '' ?> title="<?= e($label) ?>">
                <?= icon($ico, 18) ?><span><?= e($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-bottom">
        <?php if (($user['role'] ?? '') === 'Admin'): ?>
            <a href="users.php" class="nav-item nav-item-bottom<?= $activeNav === 'users' ? ' active' : '' ?>"
               <?= $activeNav === 'users' ? 'aria-current="page"' : '' ?> title="Manage Accounts">
                <?= icon('user', 18) ?><span>Manage Accounts</span>
            </a>
        <?php endif; ?>
        <label class="switch-row" for="darkToggle">
            <span class="switch-label">Dark mode</span>
            <span class="switch">
                <input type="checkbox" id="darkToggle" <?= $user['dark_mode'] ? 'checked' : '' ?>>
                <span class="slider"></span>
            </span>
        </label>
    </div>
</aside>
