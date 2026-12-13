<?php
/**
 * setup.php - one-time hosting check for ProFreeHost (or any shared host).
 *
 * Open  setup.php?key=YOUR-SETUP-KEY  (SETUP_KEY in config.local.php). It tests PHP, the database,
 * the uploads folder, outbound mail ports, the PDF library and can send a test e-mail.
 * DELETE this file from the server when everything is green.
 */
require __DIR__ . '/config.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

$key = (string) ($_REQUEST['key'] ?? '');
if (SETUP_KEY === '' || !hash_equals((string) SETUP_KEY, $key)) {
    http_response_code(404);
    exit('Not found.');
}

$checks = [];   // [label, status (ok|warn|fail), detail]
function add_check(string $label, string $status, string $detail = ''): void
{
    global $checks;
    $checks[] = [$label, $status, $detail];
}

// ---- PHP ---------------------------------------------------------------------
add_check('PHP version', PHP_VERSION_ID >= 80000 ? 'ok' : 'fail',
    PHP_VERSION . (PHP_VERSION_ID >= 80000 ? '' : ' - the system needs PHP 8.0 or newer. Choose a newer PHP version in the control panel (PHP settings).'));
foreach (['pdo_mysql' => true, 'mbstring' => true, 'dom' => true, 'fileinfo' => true, 'openssl' => true, 'zlib' => true, 'curl' => false, 'gd' => false] as $ext => $required) {
    $has = extension_loaded($ext);
    add_check("PHP extension: $ext", $has ? 'ok' : ($required ? 'fail' : 'warn'),
        $has ? '' : ($required ? 'Required - enable it in the control panel PHP settings.'
                              : ($ext === 'curl' ? 'Only needed for MAIL_DRIVER = brevo.' : 'Optional.')));
}
$toBytes = static function (string $v): int {
    $n = (int) $v;
    return match (strtolower(substr(trim($v), -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
};
$upload = $toBytes((string) ini_get('upload_max_filesize'));
$post   = $toBytes((string) ini_get('post_max_size'));
add_check('Upload limit', ($upload >= MAX_UPLOAD_BYTES && $post >= MAX_UPLOAD_BYTES * 2) ? 'ok' : 'warn',
    'upload_max_filesize=' . ini_get('upload_max_filesize') . ', post_max_size=' . ini_get('post_max_size')
    . ' (the form accepts an X-ray and a Fecalysis file of up to 5 MB each, so 10M or more is best).');
add_check('HTTPS', is_https() ? 'ok' : 'warn', is_https() ? '' : 'This page was opened over plain HTTP. Staff sign in with passwords, so use https:// (enable the free/self-signed SSL in the control panel).');

// ---- Files ---------------------------------------------------------------------
$probe = rtrim(UPLOAD_DIR, '/') . '/.write-test-' . bin2hex(random_bytes(4));
$ok    = is_dir(UPLOAD_DIR) && @file_put_contents($probe, 'x') !== false;
if ($ok) {
    @unlink($probe);
}
add_check('uploads/ folder writable', $ok ? 'ok' : 'fail', $ok ? '' : 'Create the folder "uploads" next to this file and set its permissions to 755 (or 775/777 if uploads still fail).');
add_check('config.local.php', is_file(__DIR__ . '/config.local.php') ? 'ok' : 'warn',
    is_file(__DIR__ . '/config.local.php') ? '' : 'Not found: the system is using the defaults in config.php. Copy config.local.sample.php to config.local.php.');

// ---- Database ------------------------------------------------------------------
$pdo = null;
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . (int) DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
    add_check('Database connection', 'ok', DB_USER . '@' . DB_HOST . ' / ' . DB_NAME . ' (server ' . $pdo->getAttribute(PDO::ATTR_SERVER_VERSION) . ')');
} catch (Throwable $ex) {
    add_check('Database connection', 'fail', $ex->getMessage() . '  - Copy the exact host, database name and user from the MySQL page of the control panel into config.local.php.');
}
if ($pdo) {
    $need = ['Users', 'Application', 'UploadedDocument', 'LabRequirement', 'SeminarBooking', 'TrackingLog', 'Barangay', 'AccountLog'];
    $have = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $miss = array_values(array_udiff($need, $have, 'strcasecmp'));
    add_check('Tables imported', $miss ? 'fail' : 'ok', $miss ? 'Missing: ' . implode(', ', $miss) . '. Import schema.sql with phpMyAdmin.' : count($need) . ' tables found');
    if (!$miss) {
        $admins = (int) $pdo->query("SELECT COUNT(*) FROM Users WHERE role = 'Admin' AND is_verified = 1")->fetchColumn();
        add_check('Administrator accounts', $admins > 0 ? 'ok' : 'fail', $admins . ' active administrator(s)');
        $nb = (int) $pdo->query('SELECT COUNT(*) FROM Barangay')->fetchColumn();
        add_check('Barangay list', $nb > 0 ? 'ok' : 'warn', $nb > 0 ? $nb . ' barangays' : 'Empty: the application form needs this list (re-import schema.sql).');
        $trg = $pdo->query('SHOW TRIGGERS')->fetchAll();
        add_check('Old database triggers', $trg ? 'warn' : 'ok',
            $trg ? 'Triggers exist, so changes would be logged twice. Run migration_v3_hosting.sql.' : 'None (correct: the PHP code writes the audit trail).');
        $engine = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Application'")->fetchColumn();
        add_check('Storage engine', 'ok', (string) $engine . ($engine === 'InnoDB' ? '' : ' - transactions and foreign keys are not available; the code compensates for this.'));
        try {
            $pdo->exec("SET time_zone = '+08:00'");   // same as the application does on every connection
            $off = $pdo->query("SELECT @@session.time_zone")->fetchColumn();
            add_check('Database clock', 'ok', 'Server time ' . $pdo->query('SELECT NOW()')->fetchColumn() . ' (time zone ' . $off . '); PHP time ' . date('Y-m-d H:i:s') . ' ' . date_default_timezone_get());
        } catch (Throwable $ex) {
            add_check('Database clock', 'warn', $ex->getMessage());
        }
    }
}

// ---- Outbound connections (e-mail) -----------------------------------------------
$probeHost = static function (string $host, int $port): string {
    $errno = 0;
    $err   = '';
    $fp    = @fsockopen($host, $port, $errno, $err, 6);
    if ($fp) {
        fclose($fp);
        return '';
    }
    return $err !== '' ? $err : "error $errno";
};
$target = MAIL_DRIVER === 'brevo' ? ['api.brevo.com', 443] : [MAIL_HOST, (int) MAIL_PORT];
if (MAIL_DRIVER !== 'mail') {
    $r = $probeHost($target[0], $target[1]);
    add_check("Outbound connection to {$target[0]}:{$target[1]}", $r === '' ? 'ok' : 'fail',
        $r === '' ? '' : $r . ' - the host blocks this port. Try MAIL_DRIVER = brevo (port 443), or another SMTP port the host allows.');
}
add_check('E-mail driver', 'ok', MAIL_DRIVER . (MAIL_DRIVER === 'smtp' ? ' via ' . MAIL_HOST . ':' . MAIL_PORT : ''));

// ---- PDF -----------------------------------------------------------------------
try {
    $autoload = __DIR__ . '/libs/dompdf/vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('libs/dompdf/vendor/autoload.php is missing (upload the whole libs/dompdf folder).');
    }
    require_once $autoload;
    $work = is_dir(__DIR__ . '/cache') && is_writable(__DIR__ . '/cache') ? __DIR__ . '/cache' : sys_get_temp_dir();
    $opt = new \Dompdf\Options();
    $opt->set('defaultFont', 'Helvetica');
    $opt->set('isRemoteEnabled', false);
    $opt->set('tempDir', $work);
    $opt->set('fontCache', $work);
    $dompdf = new \Dompdf\Dompdf($opt);
    $dompdf->loadHtml('<p style="font-family:Helvetica">Setup check</p>', 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    $bytes = strlen($dompdf->output());
    add_check('PDF reports (Dompdf)', $bytes > 500 ? 'ok' : 'fail', $bytes . ' bytes generated');
    add_check('cache/ folder writable', $work === __DIR__ . '/cache' ? 'ok' : 'warn',
        $work === __DIR__ . '/cache' ? '' : 'Not writable, so the system temp folder is used. Reports still work; create the folder "cache" and set permissions 755 for faster reports.');
} catch (Throwable $ex) {
    add_check('PDF reports (Dompdf)', 'fail', $ex->getMessage());
}

// ---- Test e-mail -------------------------------------------------------------------
$mailResult = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['test_to'])) {
    $to = trim((string) $_POST['test_to']);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $mailResult = ['fail', 'Enter a valid e-mail address.'];
    } elseif (send_mail($to, 'Setup test', 'Health Card system test e-mail', '<p>If you can read this, the Digitalized Health Card System can send login codes.</p>')) {
        $mailResult = ['ok', 'Sent to ' . $to . '. Check the inbox and the spam folder.'];
    } else {
        $mailResult = ['fail', 'Not sent: ' . mail_last_error()];
    }
}

$bad = count(array_filter($checks, static fn ($c) => $c[1] === 'fail'));
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex"><title>Hosting check</title>
<style>
body{font:15px/1.5 system-ui,Arial,sans-serif;max-width:860px;margin:2rem auto;padding:0 1rem;color:#111}
table{border-collapse:collapse;width:100%}td,th{padding:.5rem .6rem;border-bottom:1px solid #ddd;text-align:left;vertical-align:top}
.ok{color:#166534;font-weight:700}.warn{color:#92400e;font-weight:700}.fail{color:#b91c1c;font-weight:700}
.box{padding:.8rem 1rem;border-radius:8px;margin:1rem 0}.box.ok{background:#dcfce7}.box.fail{background:#fee2e2}
input[type=email]{padding:.5rem;width:18rem;max-width:100%}button{padding:.5rem 1rem}
small{color:#555}
</style></head><body>
<h1>Hosting check</h1>
<div class="box <?= $bad ? 'fail' : 'ok' ?>"><?= $bad ? $bad . ' problem(s) to fix below.' : 'Everything required is working.' ?>
    <?= $bad ? '' : ' Delete <code>setup.php</code> from the server now.' ?></div>
<table>
<?php foreach ($checks as [$label, $status, $detail]): ?>
    <tr><th><?= e($label) ?></th><td class="<?= e($status) ?>"><?= strtoupper(e($status)) ?></td><td><?= e($detail) ?></td></tr>
<?php endforeach; ?>
</table>

<h2>Send a test e-mail</h2>
<?php if ($mailResult): ?><div class="box <?= e($mailResult[0]) ?>"><?= e($mailResult[1]) ?></div><?php endif; ?>
<form method="post">
    <input type="hidden" name="key" value="<?= e($key) ?>">
    <input type="email" name="test_to" placeholder="you@example.com" required>
    <button type="submit">Send test</button><br>
    <small>Uses the settings in config.local.php. Gmail needs an App password, and MAIL_FROM must be the same Gmail address.</small>
</form>
</body></html>
