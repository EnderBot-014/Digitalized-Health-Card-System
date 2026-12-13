<?php
include 'connection.php';
require __DIR__ . '/config.php';
$user = require_login();

// ---- Filters ---------------------------------------------------------------------
$q        = trim((string) ($_GET['q'] ?? ''));
$status   = (string) ($_GET['status'] ?? '');
$color    = strtoupper((string) ($_GET['color'] ?? ''));
$barangay = trim((string) ($_GET['barangay'] ?? ''));
$cFrom    = valid_ymd($_GET['from'] ?? null) ?? '';
$cTo      = valid_ymd($_GET['to'] ?? null) ?? '';
if (!in_array($status, ['In Progress', 'Pending', 'Claimed'], true)) {
    $status = '';
}
if (!in_array($color, CARD_COLORS, true)) {
    $color = '';
}

// Applications that already have a health card number (ready, claimed, or put on hold afterwards)
$where  = ["(status IN ('In Progress', 'Claimed') OR (status = 'Pending' AND HealthCard_Number IS NOT NULL))"];
$params = [];
if ($q !== '') {
    $where[] = '(full_name LIKE ? OR HealthCard_Number LIKE ? OR OR_Number LIKE ?)';
    array_push($params, like_term($q), like_term($q), like_term($q));
}
if ($status !== '') {
    $where[]  = 'status = ?';
    $params[] = $status;
}
if ($color !== '') {
    $where[]  = 'card_color = ?';
    $params[] = $color;
}
if ($barangay !== '') {
    $where[]  = 'barangay = ?';
    $params[] = $barangay;
}
add_date_range($where, $params, 'claimed_at');
$whereSql = 'WHERE ' . implode(' AND ', $where);

$cnt = db()->prepare("SELECT COUNT(*) FROM Application $whereSql");
$cnt->execute($params);
$p = paginate((int) $cnt->fetchColumn());

$stmt = db()->prepare(
    "SELECT id, HealthCard_Number, OR_Number, card_color, full_name, age, gender, barangay, status, claimed_at
       FROM Application $whereSql
      ORDER BY FIELD(status, 'In Progress', 'Pending', 'Claimed'), updated_at DESC, id DESC
      LIMIT " . (int) $p['perPage'] . ' OFFSET ' . (int) $p['offset']
);
$stmt->execute($params);
$rows = $stmt->fetchAll();
$self = basename($_SERVER['REQUEST_URI'] ?? 'releasing.php');

$filterOpen  = filters_active(['status', 'color', 'barangay', 'from', 'to']);
$activeCount = count(array_filter([$status, $color, $barangay, $cFrom, $cTo], static fn ($v) => $v !== ''));

$pageTitle = 'Releasing';
$activeNav = 'releasing';
require __DIR__ . '/header.php';
?>
<div class="page-head">
    <div><h1>Releasing</h1></div>
</div>

<section class="card">
    <form class="table-controls" method="get" action="releasing.php">
        <div class="input-icon">
            <?= icon('search', 16) ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, card # or OR #" aria-label="Search this table">
        </div>
        <button type="button" class="btn btn-light" id="filtersBtn" aria-expanded="<?= $filterOpen ? 'true' : 'false' ?>">
            <?= icon('filter', 16) ?> Filters <?php if ($activeCount): ?><span class="badge-count"><?= $activeCount ?></span><?php endif; ?>
        </button>
        <div class="filter-panel" id="filterPanel" <?= $filterOpen ? '' : 'hidden' ?>>
            <label>Status
                <select name="status">
                    <option value="">All statuses</option>
                    <?php foreach (['In Progress', 'Pending', 'Claimed'] as $s): ?>
                        <option <?= $status === $s ? 'selected' : '' ?>><?= $s ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Card color
                <select name="color">
                    <option value="">All colors</option>
                    <?php foreach (CARD_COLORS as $c): ?>
                        <option value="<?= $c ?>" <?= $color === $c ? 'selected' : '' ?>><?= $c ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Barangay <?= barangay_select('barangay', $barangay, 'All barangays') ?></label>
            <label>Claimed from <?= date_field('from', $cFrom, ['id' => 'f_from', 'max' => 'today']) ?></label>
            <label>Claimed to <?= date_field('to', $cTo, ['id' => 'f_to', 'max' => 'today']) ?></label>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <a class="btn btn-light btn-sm" href="releasing.php">Reset</a>
            </div>
        </div>
    </form>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Health Card #</th><th>Name</th><th>Card</th><th>Age</th><th>Gender</th><th>Barangay</th>
                    <th>Status</th><th>Claimed Date</th><th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="9" class="empty">No health cards to release.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= $r['HealthCard_Number'] ? e($r['HealthCard_Number']) : '<span class="muted">Not issued</span>' ?></td>
                    <td><?= e($r['full_name']) ?></td>
                    <td><?= color_chip($r['card_color']) ?></td>
                    <td><?= (int) $r['age'] ?></td>
                    <td><?= e($r['gender']) ?></td>
                    <td><?= e($r['barangay']) ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td><?= $r['status'] === 'Claimed' && $r['claimed_at']
                            ? e(date('M j, Y', strtotime($r['claimed_at'])))
                            : '<span class="muted">&mdash;</span>' ?></td>
                    <td class="actions">
                        <a class="btn btn-light btn-sm" href="encode_application.php?id=<?= (int) $r['id'] ?>"><?= icon('edit', 14) ?> Edit</a>
                        <?php if ($r['status'] === 'In Progress'): ?>
                            <form method="post" action="update_status.php" class="inline-form" data-confirm="Mark this health card as claimed?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="application_id" value="<?= (int) $r['id'] ?>">
                                <input type="hidden" name="action" value="claim">
                                <input type="hidden" name="return" value="<?= e($self) ?>">
                                <button type="submit" class="btn btn-primary btn-sm">Mark claimed</button>
                            </form>
                        <?php elseif ($r['status'] === 'Pending'): ?>
                            <form method="post" action="update_status.php" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="application_id" value="<?= (int) $r['id'] ?>">
                                <input type="hidden" name="action" value="resume">
                                <input type="hidden" name="return" value="<?= e($self) ?>">
                                <button type="submit" class="btn btn-light btn-sm">Resume</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php render_table_footer($p); ?>
</section>
<?php require __DIR__ . '/footer.php'; ?>
