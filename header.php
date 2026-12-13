<?php
/**
 * header.php - opens the page: <head>, sidebar and the top bar.
 * Expects: $user (from require_login()), $pageTitle, $activeNav, optional $tipKey.
 */
$pageTitle = $pageTitle ?? 'Dashboard';
$activeNav = $activeNav ?? '';
$tipKey    = $tipKey ?? $activeNav;
$palette   = theme_palette($user['theme_color']);
$bodyClass = trim(($user['dark_mode'] ? 'dark ' : '') . ($user['sidebar_collapsed'] ? 'sidebar-collapsed' : ''));
$flash = flash_get();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> - <?= e(OFFICE_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        :root {
            --accent: <?= $palette['accent'] ?>;
            --accent-dark: <?= $palette['dark'] ?>;
            --accent-soft: <?= $palette['soft'] ?>;
        }
    </style>
</head>
<body class="<?= e($bodyClass) ?>">
<div class="app">
    <?php require __DIR__ . '/sidebar.php'; ?>

    <div class="main">
        <header class="topbar">
            <form class="topbar-search" action="dashboard.php" method="get" role="search">
                <?= icon('search', 16) ?>
                <input type="hidden" name="cat" value="ALL">
                <input type="search" name="q" placeholder="Search name or OR / card number"
                       value="<?= e($_GET['cat'] ?? '') === 'ALL' ? e($_GET['q'] ?? '') : '' ?>"
                       aria-label="Search name or OR / card number">
            </form>

            <div class="topbar-right">
                <div class="topbar-meta">
                    <strong><?= e(APP_NAME) ?></strong>
                    <span class="muted" id="liveDate"><?= date('F j, Y') ?></span>
                    <span class="clock" id="liveClock" title="Current time (Philippine Time)"><?= date('h:i:s A') ?></span>
                </div>
                <div class="topbar-greeting"><?= e(greeting()) ?>, <?= e($user['name']) ?></div>

                <div class="cal-wrap">
                    <button type="button" class="icon-btn" id="calBtn" aria-haspopup="dialog" aria-expanded="false"
                            aria-label="Open calendar" title="Calendar"><?= icon('calendar', 20) ?></button>
                    <div class="cal-pop cal-pop-right" id="calPop" role="dialog" aria-label="Calendar" hidden></div>
                </div>

                <div class="avatar-wrap">
                    <button type="button" class="avatar" id="avatarBtn" aria-haspopup="true" aria-expanded="false"
                            title="<?= e($user['name']) ?>"><?= e(initials($user['name'])) ?></button>
                    <div class="avatar-menu" id="avatarMenu" hidden>
                        <div class="avatar-menu-name"><?= e($user['name']) ?><small><?= e($user['role']) ?></small></div>
                        <a href="user_settings.php"><?= icon('settings', 16) ?> User Settings</a>
                        <a href="logout.php"><?= icon('logout', 16) ?> Sign out</a>
                    </div>
                </div>
            </div>
        </header>

        <main class="content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div>
            <?php endif; ?>
