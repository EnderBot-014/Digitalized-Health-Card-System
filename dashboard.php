<?php
include 'connection.php';
require __DIR__ . '/config.php';
$user = require_login();

$pdo = db();

// ---- Metrics -----------------------------------------------------------------
$m = $pdo->query(
    "SELECT COUNT(*) AS total,
            SUM(status = 'Processing') AS processing,
            SUM(status = 'Claimed')    AS released,
            SUM(status = 'Pending')    AS pending
       FROM Application"
)->fetch();
$total      = (int) $m['total'];
$processing = (int) $m['processing'];
$released   = (int) $m['released'];
$pending    = (int) $m['pending'];
$pct = static fn (int $n): string => $total > 0 ? number_format($n / $total * 100, 1) . '%' : '0%';

// ---- Table filters -------------------------------------------------------------
$cat = strtoupper((string) ($_GET['cat'] ?? 'GREEN'));
if (!in_array($cat, array_merge(CARD_COLORS, ['ALL']), true)) {
    $cat = 'GREEN';
}
$q        = trim((string) ($_GET['q'] ?? ''));
$fStatus  = (string) ($_GET['status'] ?? '');
$fBgy     = trim((string) ($_GET['barangay'] ?? ''));
$statuses = ['Processing', 'In Progress', 'Pending', 'Claimed'];
if (!in_array($fStatus, $statuses, true)) {
    $fStatus = '';
}

$where  = [];
$params = [];
if ($cat !== 'ALL') {
    $where[]  = 'card_color = ?';
    $params[] = $cat;
}
if ($q !== '') {
    $where[] = '(full_name LIKE ? OR OR_Number LIKE ? OR HealthCard_Number LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
if ($fStatus !== '') {
    $where[]  = 'status = ?';
    $params[] = $fStatus;
}
if ($fBgy !== '') {
    $where[]  = 'barangay = ?';
    $params[] = $fBgy;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$cnt = $pdo->prepare("SELECT COUNT(*) FROM Application $whereSql");
$cnt->execute($params);
$p = paginate((int) $cnt->fetchColumn());

$stmt = $pdo->prepare(
    "SELECT OR_Number, HealthCard_Number, full_name, age, gender, barangay, status, card_color
       FROM Application $whereSql
      ORDER BY created_at DESC, id DESC
      LIMIT " . (int) $p['perPage'] . ' OFFSET ' . (int) $p['offset']
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$barangays   = known_barangays();
$filterOpen  = ($fStatus !== '' || $fBgy !== '');

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/header.php';
?>
<div class="page-head">
    <div><h1>Dashboard</h1></div>
    <a class="btn btn-primary" href="encode_application.php"><?= icon('plus', 16) ?> New application</a>
</div>

<section class="metrics">
    <div class="card metric">
        <span class="metric-label">Total Applications</span>
        <span class="metric-value"><?= number_format($total) ?></span>
    </div>
    <div class="card metric">
        <span class="metric-label">Applications in Processing</span>
        <span class="metric-value"><?= number_format($processing) ?></span>
        <span class="metric-sub"><?= $pct($processing) ?> of total</span>
    </div>
    <div class="card metric">
        <span class="metric-label">Health Cards Released</span>
        <span class="metric-value"><?= number_format($released) ?></span>
        <span class="metric-sub"><?= $pct($released) ?> of total</span>
    </div>
    <div class="card metric">
        <span class="metric-label">Pending Applications</span>
        <span class="metric-value text-red"><?= number_format($pending) ?></span>
        <span class="metric-sub">Requires follow-up</span>
    </div>
</section>

<section class="card">
    <div class="card-head">
        <h2>Health card records</h2>
        <p class="muted">Select a card category to review records.</p>
    </div>

    <div class="cat-tabs">
        <a class="cat-tab cat-green<?= $cat === 'GREEN' ? ' active' : '' ?>" href="dashboard.php?cat=GREEN">GREEN</a>
        <a class="cat-tab cat-yellow<?= $cat === 'YELLOW' ? ' active' : '' ?>" href="dashboard.php?cat=YELLOW">YELLOW</a>
        <a class="cat-tab cat-gray<?= $cat === 'GRAY' ? ' active' : '' ?>" href="dashboard.php?cat=GRAY">GRAY</a>
        <span class="cat-tab cat-pink" aria-disabled="true">PINK <small>In Development</small></span>
    </div>

    <form class="table-controls" method="get" action="dashboard.php">
        <input type="hidden" name="cat" value="<?= e($cat) ?>">
        <div class="input-icon">
            <?= icon('search', 16) ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search this table" aria-label="Search this table">
        </div>
        <button type="button" class="btn btn-light" id="filtersBtn" aria-expanded="<?= $filterOpen ? 'true' : 'false' ?>">
            <?= icon('filter', 16) ?> Filters
        </button>
        <div class="filter-panel" id="filterPanel" <?= $filterOpen ? '' : 'hidden' ?>>
            <label>Status
                <select name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($statuses as $s): ?>
                        <option value="<?= e($s) ?>" <?= $fStatus === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Barangay
                <select name="barangay">
                    <option value="">All barangays</option>
                    <?php foreach ($barangays as $b): ?>
                        <option value="<?= e($b) ?>" <?= $fBgy === $b ? 'selected' : '' ?>><?= e($b) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <a class="btn btn-light btn-sm" href="dashboard.php?cat=<?= e($cat) ?>">Reset</a>
            </div>
        </div>
    </form>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>OR #</th><th>Health Card #</th><th>Name</th><th>Age</th>
                    <th>Gender</th><th>Barangay</th><th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="7" class="empty">No records found.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e($r['OR_Number']) ?></td>
                    <td><?= $r['HealthCard_Number'] ? e($r['HealthCard_Number']) : '<span class="muted">&mdash;</span>' ?></td>
                    <td><?= e($r['full_name']) ?></td>
                    <td><?= (int) $r['age'] ?></td>
                    <td><?= e($r['gender']) ?></td>
                    <td><?= e($r['barangay']) ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php render_table_footer($p); ?>
</section>
<?php require __DIR__ . '/footer.php'; ?>
