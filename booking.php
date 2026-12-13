<?php
include 'connection.php';
require __DIR__ . '/config.php';
$user = require_login();

// ---- Filters ---------------------------------------------------------------------
$q        = trim((string) ($_GET['q'] ?? ''));
$from     = valid_ymd($_GET['from'] ?? null) ?? '';
$to       = valid_ymd($_GET['to'] ?? null) ?? '';
$sStatus  = (string) ($_GET['sstatus'] ?? '');
$barangay = trim((string) ($_GET['barangay'] ?? ''));
if (!in_array($sStatus, ['Scheduled', 'Attended'], true)) {
    $sStatus = '';
}

// Only applicants who chose to book the seminar appear here.
$where  = ["a.card_color = 'YELLOW'"];
$params = [];
if ($q !== '') {
    $where[] = '(a.full_name LIKE ? OR a.OR_Number LIKE ? OR a.contact_number LIKE ?)';
    array_push($params, like_term($q), like_term($q), like_term($q));
}
if ($from !== '') {
    $where[]  = 's.seminar_date >= ?';
    $params[] = $from;
}
if ($to !== '') {
    $where[]  = 's.seminar_date <= ?';
    $params[] = $to;
}
if ($sStatus !== '') {
    $where[]  = 's.status = ?';
    $params[] = $sStatus;
}
if ($barangay !== '') {
    $where[]  = 'a.barangay = ?';
    $params[] = $barangay;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);
$joinSql  = 'FROM SeminarBooking s JOIN Application a ON a.id = s.application_id';

$cnt = db()->prepare("SELECT COUNT(*) $joinSql $whereSql");
$cnt->execute($params);
$p = paginate((int) $cnt->fetchColumn());

$stmt = db()->prepare(
    "SELECT a.id, a.OR_Number, a.full_name, a.age, a.gender, a.barangay, a.contact_number,
            s.seminar_date, s.status AS seminar_status, (s.seminar_date <= CURDATE()) AS date_reached
       $joinSql $whereSql
      ORDER BY (s.status = 'Attended') ASC, s.seminar_date ASC, a.id DESC
      LIMIT " . (int) $p['perPage'] . ' OFFSET ' . (int) $p['offset']
);
$stmt->execute($params);
$rows = $stmt->fetchAll();
$self = basename($_SERVER['REQUEST_URI'] ?? 'booking.php');

$filterOpen  = filters_active(['from', 'to', 'sstatus', 'barangay']);
$activeCount = count(array_filter([$from, $to, $sStatus, $barangay], static fn ($v) => $v !== ''));

$pageTitle = 'Booking';
$activeNav = 'booking';
require __DIR__ . '/header.php';
?>
<div class="page-head">
    <div><h1>Booking</h1></div>
</div>

<section class="card">
    <form class="table-controls" method="get" action="booking.php">
        <div class="input-icon">
            <?= icon('search', 16) ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, OR # or contact" aria-label="Search this table">
        </div>
        <button type="button" class="btn btn-light" id="filtersBtn" aria-expanded="<?= $filterOpen ? 'true' : 'false' ?>">
            <?= icon('filter', 16) ?> Filters <?php if ($activeCount): ?><span class="badge-count"><?= $activeCount ?></span><?php endif; ?>
        </button>
        <div class="filter-panel" id="filterPanel" <?= $filterOpen ? '' : 'hidden' ?>>
            <label>Seminar from <?= date_field('from', $from, ['id' => 'f_from']) ?></label>
            <label>Seminar to <?= date_field('to', $to, ['id' => 'f_to']) ?></label>
            <label>Attendance
                <select name="sstatus">
                    <option value="">All</option>
                    <option value="Scheduled" <?= $sStatus === 'Scheduled' ? 'selected' : '' ?>>Not yet attended</option>
                    <option value="Attended" <?= $sStatus === 'Attended' ? 'selected' : '' ?>>Attended</option>
                </select>
            </label>
            <label>Barangay <?= barangay_select('barangay', $barangay, 'All barangays') ?></label>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <a class="btn btn-light btn-sm" href="booking.php">Reset</a>
            </div>
        </div>
    </form>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>OR #</th><th>Name</th><th>Age</th><th>Gender</th><th>Barangay</th>
                    <th>Contact Number</th><th>Scheduled Date</th><th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="8" class="empty">No seminar bookings yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e($r['OR_Number']) ?></td>
                    <td><?= e($r['full_name']) ?></td>
                    <td><?= (int) $r['age'] ?></td>
                    <td><?= e($r['gender']) ?></td>
                    <td><?= e($r['barangay']) ?></td>
                    <td><?= $r['contact_number'] ? e($r['contact_number']) : '<span class="muted">&mdash;</span>' ?></td>
                    <td><?= e(date('D, M j, Y', strtotime($r['seminar_date']))) ?> <?= status_badge($r['seminar_status']) ?></td>
                    <td class="actions">
                        <?php if ($r['seminar_status'] === 'Scheduled'): ?>
                            <?php if ((int) $r['date_reached'] === 1): ?>
                                <form method="post" action="schedule_seminar.php" class="inline-form" data-confirm="Mark <?= e($r['full_name']) ?> as attended?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="application_id" value="<?= (int) $r['id'] ?>">
                                    <input type="hidden" name="action" value="attended">
                                    <input type="hidden" name="return" value="<?= e($self) ?>">
                                    <button type="submit" class="btn btn-primary btn-sm">Attended</button>
                                </form>
                            <?php else: ?>
                                <span class="btn btn-light btn-sm is-disabled" title="Available on the seminar date">Attended</span>
                            <?php endif; ?>
                            <button type="button" class="btn btn-light btn-sm js-schedule"
                                    data-id="<?= (int) $r['id'] ?>" data-name="<?= e($r['full_name']) ?>"
                                    data-date="<?= e($r['seminar_date']) ?>" data-contact="<?= e((string) $r['contact_number']) ?>">
                                <?= icon('booking', 14) ?> Reschedule
                            </button>
                        <?php else: ?>
                            <form method="post" action="schedule_seminar.php" class="inline-form" data-confirm="Undo attendance for <?= e($r['full_name']) ?>?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="application_id" value="<?= (int) $r['id'] ?>">
                                <input type="hidden" name="action" value="unattend">
                                <input type="hidden" name="return" value="<?= e($self) ?>">
                                <button type="submit" class="btn btn-light btn-sm">Undo</button>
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

<div class="modal" id="scheduleModal" hidden>
    <div class="modal-backdrop" data-close></div>
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="scheduleTitle">
        <h2 id="scheduleTitle">Reschedule Food Safety Seminar</h2>
        <p class="muted">Applicant: <strong id="scheduleName"></strong></p>
        <form method="post" action="schedule_seminar.php">
            <?= csrf_field() ?>
            <input type="hidden" name="application_id" id="scheduleAppId">
            <input type="hidden" name="action" value="schedule">
            <input type="hidden" name="return" value="<?= e($self) ?>">
            <div class="field">
                <label for="seminarDate">Seminar date (Wednesdays and Fridays)</label>
                <?= date_field('seminar_date', '', ['id' => 'seminarDate', 'weekdays' => '3,5', 'min' => 'today', 'required' => true]) ?>
            </div>
            <div class="field">
                <label for="seminarContact">Contact number</label>
                <input type="tel" id="seminarContact" name="contact_number" maxlength="20" required>
            </div>
            <div class="form-actions">
                <button type="button" class="btn btn-light" data-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save schedule</button>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
