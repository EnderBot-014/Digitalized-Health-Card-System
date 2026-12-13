<?php
include 'connection.php';
require __DIR__ . '/config.php';
$user = require_login();

// ---- Filters ---------------------------------------------------------------------
$q          = trim((string) ($_GET['q'] ?? ''));
$from       = valid_ymd($_GET['from'] ?? null) ?? '';
$to         = valid_ymd($_GET['to'] ?? null) ?? '';
$color      = strtoupper((string) ($_GET['color'] ?? ''));
$occupation = trim((string) ($_GET['occupation'] ?? ''));
$workplace  = trim((string) ($_GET['workplace'] ?? ''));
$barangay   = trim((string) ($_GET['barangay'] ?? ''));
if (!in_array($color, CARD_COLORS, true)) {
    $color = '';
}

$where  = ["status = 'Processing'"];
$params = [];
if ($q !== '') {
    $where[] = '(full_name LIKE ? OR OR_Number LIKE ?)';
    array_push($params, like_term($q), like_term($q));
}
add_date_range($where, $params, 'created_at');
if ($color !== '') {
    $where[]  = 'card_color = ?';
    $params[] = $color;
}
if ($occupation !== '') {
    $where[]  = 'occupation LIKE ?';
    $params[] = like_term($occupation);
}
if ($workplace !== '') {
    $where[]  = 'workplace LIKE ?';
    $params[] = like_term($workplace);
}
if ($barangay !== '') {
    $where[]  = 'barangay = ?';
    $params[] = $barangay;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$cnt = db()->prepare("SELECT COUNT(*) FROM Application $whereSql");
$cnt->execute($params);
$p = paginate((int) $cnt->fetchColumn());

$stmt = db()->prepare(
    "SELECT id, created_at, OR_Number, card_color, full_name, age, gender, occupation, workplace, barangay
       FROM Application $whereSql
      ORDER BY created_at DESC, id DESC
      LIMIT " . (int) $p['perPage'] . ' OFFSET ' . (int) $p['offset']
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$filterKeys = ['from', 'to', 'color', 'occupation', 'workplace', 'barangay'];
$filterOpen = filters_active($filterKeys);
$activeCount = count(array_filter([$from, $to, $color, $occupation, $workplace, $barangay], static fn ($v) => $v !== ''));

$pageTitle = 'Processing';
$activeNav = 'processing';
require __DIR__ . '/header.php';
?>
<div class="page-head">
    <div><h1>Processing</h1></div>
    <a class="btn btn-primary" href="encode_application.php"><?= icon('plus', 16) ?> New application</a>
</div>

<section class="card">
    <form class="table-controls" method="get" action="processing.php">
        <div class="input-icon">
            <?= icon('search', 16) ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name or OR #" aria-label="Search this table">
        </div>
        <button type="button" class="btn btn-light" id="filtersBtn" aria-expanded="<?= $filterOpen ? 'true' : 'false' ?>">
            <?= icon('filter', 16) ?> Filters <?php if ($activeCount): ?><span class="badge-count"><?= $activeCount ?></span><?php endif; ?>
        </button>
        <div class="filter-panel" id="filterPanel" <?= $filterOpen ? '' : 'hidden' ?>>
            <label>Processed from <?= date_field('from', $from, ['id' => 'f_from', 'max' => 'today']) ?></label>
            <label>Processed to <?= date_field('to', $to, ['id' => 'f_to', 'max' => 'today']) ?></label>
            <label>Card color
                <select name="color">
                    <option value="">All colors</option>
                    <?php foreach (CARD_COLORS as $c): ?>
                        <option value="<?= $c ?>" <?= $color === $c ? 'selected' : '' ?>><?= $c ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Occupation <input type="search" name="occupation" value="<?= e($occupation) ?>" placeholder="Search occupation"></label>
            <label>Workplace <input type="search" name="workplace" value="<?= e($workplace) ?>" placeholder="Search workplace"></label>
            <label>Barangay <?= barangay_select('barangay', $barangay, 'All barangays') ?></label>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <a class="btn btn-light btn-sm" href="processing.php">Reset</a>
            </div>
        </div>
    </form>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Processed Date</th><th>OR #</th><th>Name</th><th>Card</th><th>Age</th><th>Gender</th>
                    <th>Occupation</th><th>Workplace</th><th>Barangay</th><th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="10" class="empty">No applications in processing.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e(date('M j, Y', strtotime($r['created_at']))) ?></td>
                    <td><?= e($r['OR_Number']) ?></td>
                    <td><?= e($r['full_name']) ?></td>
                    <td><?= color_chip($r['card_color']) ?></td>
                    <td><?= (int) $r['age'] ?></td>
                    <td><?= e($r['gender']) ?></td>
                    <td><?= $r['occupation'] !== null && $r['occupation'] !== '' ? e($r['occupation']) : '<span class="muted">&mdash;</span>' ?></td>
                    <td><?= $r['workplace'] !== null && $r['workplace'] !== '' ? e($r['workplace']) : '<span class="muted">&mdash;</span>' ?></td>
                    <td><?= e($r['barangay']) ?></td>
                    <td><a class="link-action" href="encode_application.php?id=<?= (int) $r['id'] ?>"><?= icon('edit', 14) ?> Edit</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php render_table_footer($p); ?>
</section>
<?php require __DIR__ . '/footer.php'; ?>
