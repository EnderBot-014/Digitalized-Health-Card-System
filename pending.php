<?php
include 'connection.php';
require __DIR__ . '/config.php';
$user = require_login();

// ---- AJAX lookup: pending.php?lookup=<OR or Health Card #> --------------------
if (isset($_GET['lookup'])) {
    $term = trim((string) $_GET['lookup']);
    $stmt = db()->prepare(
        'SELECT id, OR_Number, HealthCard_Number, card_color, full_name, age, gender, barangay, status
           FROM Application WHERE OR_Number = ? OR HealthCard_Number = ? LIMIT 1'
    );
    $stmt->execute([$term, $term]);
    $row = $stmt->fetch();
    if (!$row) {
        json_response(['found' => false, 'message' => 'No application matches that OR / Health Card #.']);
    }
    if ($row['status'] === 'Pending') {
        json_response(['found' => false, 'message' => 'That application is already pending.']);
    }
    json_response(['found' => true, 'application' => $row]);
}

// ---- Filters ---------------------------------------------------------------------
$q        = trim((string) ($_GET['q'] ?? ''));
$color    = strtoupper((string) ($_GET['color'] ?? ''));
$stageF   = (string) ($_GET['stage'] ?? '');
$barangay = trim((string) ($_GET['barangay'] ?? ''));
$from     = valid_ymd($_GET['from'] ?? null) ?? '';
$to       = valid_ymd($_GET['to'] ?? null) ?? '';
if (!in_array($color, CARD_COLORS, true)) {
    $color = '';
}
if (!in_array($stageF, ['before', 'after'], true)) {
    $stageF = '';
}

$where  = ["status = 'Pending'"];
$params = [];
if ($q !== '') {
    $where[] = '(full_name LIKE ? OR OR_Number LIKE ? OR HealthCard_Number LIKE ? OR pending_reason LIKE ?)';
    array_push($params, like_term($q), like_term($q), like_term($q), like_term($q));
}
if ($color !== '') {
    $where[]  = "FIND_IN_SET(?, COALESCE(NULLIF(pending_colors, ''), card_color)) > 0";
    $params[] = $color;
}
if ($stageF === 'before') {
    $where[] = 'HealthCard_Number IS NULL';
} elseif ($stageF === 'after') {
    $where[] = 'HealthCard_Number IS NOT NULL';
}
if ($barangay !== '') {
    $where[]  = 'barangay = ?';
    $params[] = $barangay;
}
add_date_range($where, $params, 'COALESCE(pending_at, updated_at)');
$whereSql = 'WHERE ' . implode(' AND ', $where);

$cnt = db()->prepare("SELECT COUNT(*) FROM Application $whereSql");
$cnt->execute($params);
$p = paginate((int) $cnt->fetchColumn());

$stmt = db()->prepare(
    "SELECT id, COALESCE(pending_at, updated_at) AS since, OR_Number, HealthCard_Number, card_color, pending_colors,
            full_name, age, gender, barangay, pending_reason
       FROM Application $whereSql
      ORDER BY since DESC, id DESC
      LIMIT " . (int) $p['perPage'] . ' OFFSET ' . (int) $p['offset']
);
$stmt->execute($params);
$rows = $stmt->fetchAll();
$self = basename($_SERVER['REQUEST_URI'] ?? 'pending.php');

$filterOpen  = filters_active(['color', 'stage', 'barangay', 'from', 'to']);
$activeCount = count(array_filter([$color, $stageF, $barangay, $from, $to], static fn ($v) => $v !== ''));

$pageTitle = 'Pending';
$activeNav = 'pending';
require __DIR__ . '/header.php';
?>
<div class="page-head">
    <div><h1>Pending</h1></div>
    <button type="button" class="btn btn-primary" data-open="#newPendingModal"><?= icon('plus', 16) ?> New Pending</button>
</div>

<section class="card">
    <form class="table-controls" method="get" action="pending.php">
        <div class="input-icon">
            <?= icon('search', 16) ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, OR #, card # or reason" aria-label="Search this table">
        </div>
        <button type="button" class="btn btn-light" id="filtersBtn" aria-expanded="<?= $filterOpen ? 'true' : 'false' ?>">
            <?= icon('filter', 16) ?> Filters <?php if ($activeCount): ?><span class="badge-count"><?= $activeCount ?></span><?php endif; ?>
        </button>
        <div class="filter-panel" id="filterPanel" <?= $filterOpen ? '' : 'hidden' ?>>
            <label>Card color
                <select name="color">
                    <option value="">All colors</option>
                    <?php foreach (CARD_COLORS as $c): ?>
                        <option value="<?= $c ?>" <?= $color === $c ? 'selected' : '' ?>><?= $c ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Found
                <select name="stage">
                    <option value="">Before and after card</option>
                    <option value="before" <?= $stageF === 'before' ? 'selected' : '' ?>>Before health card</option>
                    <option value="after" <?= $stageF === 'after' ? 'selected' : '' ?>>After health card</option>
                </select>
            </label>
            <label>Barangay <?= barangay_select('barangay', $barangay, 'All barangays') ?></label>
            <label>Pending from <?= date_field('from', $from, ['id' => 'f_from', 'max' => 'today']) ?></label>
            <label>Pending to <?= date_field('to', $to, ['id' => 'f_to', 'max' => 'today']) ?></label>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <a class="btn btn-light btn-sm" href="pending.php">Reset</a>
            </div>
        </div>
    </form>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Pending Since</th><th>OR #</th><th>Health Card #</th><th>Name</th><th>Age</th><th>Gender</th>
                    <th>Barangay</th><th>Card Color</th><th>Reason</th><th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="10" class="empty">No pending applications.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e(date('M j, Y', strtotime($r['since']))) ?></td>
                    <td><?= e($r['OR_Number']) ?></td>
                    <td><?= $r['HealthCard_Number'] ? e($r['HealthCard_Number']) : '<span class="muted">Not issued</span>' ?></td>
                    <td><?= e($r['full_name']) ?></td>
                    <td><?= (int) $r['age'] ?></td>
                    <td><?= e($r['gender']) ?></td>
                    <td><?= e($r['barangay']) ?></td>
                    <td><?= color_chips($r['pending_colors'], $r['card_color']) ?></td>
                    <td class="cell-wrap"><?= e($r['pending_reason']) ?></td>
                    <td class="actions">
                        <a class="btn btn-light btn-sm" href="encode_application.php?id=<?= (int) $r['id'] ?>"><?= icon('edit', 14) ?> Edit</a>
                        <form method="post" action="update_status.php" class="inline-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="application_id" value="<?= (int) $r['id'] ?>">
                            <input type="hidden" name="action" value="resume">
                            <input type="hidden" name="return" value="<?= e($self) ?>">
                            <button type="submit" class="btn btn-primary btn-sm">Resume</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php render_table_footer($p); ?>
</section>

<div class="modal" id="newPendingModal" hidden>
    <div class="modal-backdrop" data-close></div>
    <div class="modal-box wide" role="dialog" aria-modal="true" aria-labelledby="newPendingTitle">
        <button type="button" class="icon-btn modal-x" data-close aria-label="Close"><?= icon('x', 18) ?></button>
        <h2 id="newPendingTitle">Mark an application as pending</h2>
        <form method="post" action="mark_pending.php" id="pendingForm" style="margin-top:14px">
            <?= csrf_field() ?>
            <input type="hidden" name="application_id" id="pendingAppId" value="">
            <input type="hidden" name="return" value="pending.php">

            <div class="field">
                <label for="pendingSearch">OR / Health Card #</label>
                <div class="input-icon">
                    <?= icon('search', 16) ?>
                    <input type="search" id="pendingSearch" placeholder="Enter OR number or Health Card # and press Enter" autocomplete="off">
                </div>
                <small class="field-msg" id="pendingMsg" role="status"></small>
            </div>

            <div class="field">
                <label>Health Card Color <span class="hint">(select every color involved)</span></label>
                <div class="chip-choices" id="pendingColors">
                    <?php foreach (CARD_COLORS as $c): ?>
                        <label class="chip-toggle t-<?= strtolower($c) ?>">
                            <input type="checkbox" name="colors[]" value="<?= $c ?>"><span><?= $c ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-grid cols-4">
                <div class="field span-2"><label for="pf_name">Name</label><input id="pf_name" type="text" disabled></div>
                <div class="field"><label for="pf_age">Age</label><input id="pf_age" type="text" disabled></div>
                <div class="field"><label for="pf_gender">Gender</label><input id="pf_gender" type="text" disabled></div>
                <div class="field span-2"><label for="pf_barangay">Barangay</label><input id="pf_barangay" type="text" disabled></div>
                <div class="field span-2"><label for="pf_stage">Found</label><input id="pf_stage" type="text" disabled></div>
            </div>

            <div class="field">
                <label for="reason">Reason of Pending</label>
                <textarea id="reason" name="reason" rows="4" maxlength="1000" required
                          placeholder="Explain what is needed before this application can proceed"></textarea>
            </div>

            <div class="form-actions">
                <button type="button" class="btn btn-light" id="clearPending">Clear form</button>
                <button type="submit" class="btn btn-primary" id="markPendingBtn" disabled>Mark as pending</button>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
