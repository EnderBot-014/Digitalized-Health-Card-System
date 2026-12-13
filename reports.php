<?php
include 'connection.php';
require __DIR__ . '/config.php';
$user = require_login();

// A specific day (calendar) wins over the month list.
$day    = valid_ymd($_GET['day'] ?? null);
if ($day !== null && $day > date('Y-m-d')) {
    $day = null;                                   // reports for future dates are always empty
}
$period = report_period($_GET['month'] ?? null, $day);
$data   = report_data($period['start'], $period['end']);
$isDay  = $period['day'] !== null;

// Month dropdown: current month and the previous 23
$months = [];
$cursor = new DateTimeImmutable('first day of this month midnight');
for ($i = 0; $i < 24; $i++) {
    $d = $cursor->modify("-$i month");
    $months[$d->format('Y-m')] = $d->format('F Y');
}
if (!isset($months[$period['month']])) {
    $months[$period['month']] = (new DateTimeImmutable($period['start']))->format('F Y');
}
$summaryName = $isDay
    ? (new DateTimeImmutable($period['start']))->format('F j, Y')
    : (new DateTimeImmutable($period['start']))->format('F');
$pdfQuery = $isDay ? 'day=' . $period['day'] : 'month=' . $period['month'];
$dot = ['GREEN' => '#16a34a', 'YELLOW' => '#eab308', 'GRAY' => '#6b7280'];

$pageTitle = 'Reports';
$activeNav = 'reports';
require __DIR__ . '/header.php';
?>
<div class="page-head">
    <div><h1>Reports</h1></div>
    <div class="page-actions">
        <form method="get" action="reports.php" class="report-picker" data-autosubmit>
            <label class="sr-only" for="monthSelect">Month and year</label>
            <select name="month" id="monthSelect" class="select-inline"
                    onchange="document.getElementById('r_day').value=''; this.form.submit()">
                <?php foreach ($months as $val => $label): ?>
                    <option value="<?= e($val) ?>" <?= $val === $period['month'] ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <span class="muted">or</span>
            <label class="sr-only" for="r_day">Specific day</label>
            <?= date_field('day', $day ?? '', ['id' => 'r_day', 'max' => 'today', 'placeholder' => 'Pick a day']) ?>
            <?php if ($isDay): ?>
                <a class="link" href="reports.php?month=<?= e($period['month']) ?>">Clear day</a>
            <?php endif; ?>
        </form>
        <a class="btn btn-dark-green" target="_blank" rel="noopener"
           href="generate_pdf.php?<?= e($pdfQuery) ?>"><?= icon('printer', 16) ?> Print summary</a>
    </div>
</div>

<section class="card">
    <div class="card-head card-head-row">
        <h2><?= e($summaryName) ?> summary</h2>
        <span class="muted">As of <?= e(date('F j, Y')) ?></span>
    </div>
    <div class="table-wrap">
        <table class="table report-table">
            <thead>
                <tr><th>Health Card Category</th><th class="num">Applications</th><th class="num">Claimed</th><th class="num">Share of Total</th></tr>
            </thead>
            <tbody>
            <?php foreach ($data['rows'] as $r): ?>
                <tr>
                    <td><span class="dot" style="background:<?= $dot[$r['category']] ?>"></span><?= e($r['category']) ?></td>
                    <td class="num"><?= number_format($r['applications']) ?></td>
                    <td class="num"><?= number_format($r['claimed']) ?></td>
                    <td class="num"><?= number_format($r['share'], 1) ?>%</td>
                </tr>
            <?php endforeach; ?>
                <tr class="total-row">
                    <td>Total</td>
                    <td class="num"><?= number_format($data['total']['applications']) ?></td>
                    <td class="num"><?= number_format($data['total']['claimed']) ?></td>
                    <td class="num"><?= number_format($data['total']['share'], 1) ?>%</td>
                </tr>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/footer.php'; ?>
