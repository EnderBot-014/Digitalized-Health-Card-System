<?php
/**
 * config.php - settings, database connection and shared helpers.
 * Every page includes this file first.
 */
declare(strict_types=1);

// ---------------------------------------------------------------------------
// Settings
// Do NOT put your passwords in this file. Copy config.local.sample.php to
// config.local.php and fill it in there: it is loaded first, so it wins, and it
// survives future updates of this file.
// ---------------------------------------------------------------------------
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

/** define() that never overrides a value already set in config.local.php. */
function setting(string $name, $default): void
{
    if (!defined($name)) {
        define($name, $default);
    }
}

// Database. On ProFreeHost copy the host name from the MySQL page of your control
// panel: it is NOT "localhost" (it looks like sqlXXX.<something>), and the database
// name and user carry an account prefix (for example abcd_1234_healthcard).
setting('DB_HOST', 'localhost');
setting('DB_PORT', 3306);
setting('DB_NAME', 'healthcard');
setting('DB_USER', 'root');
setting('DB_PASS', '');

setting('APP_NAME', 'Digitalized Health Card System');
setting('OFFICE_NAME', 'Office of the City Health');
setting('OFFICE_TAGLINE', 'Nuestro deseo un ciudad sin enfermedad');

// Never enable in production: shows the OTP on screen if e-mail delivery fails.
setting('APP_DEBUG', false);
// Shows the prototype hint under the login button. Real credentials are still required.
setting('SHOW_PROTOTYPE_NOTE', false);
// Key that unlocks setup.php (the hosting check page). Leave empty to keep that page disabled.
setting('SETUP_KEY', 'abc123xyz789');

// How OTP e-mails are sent:
//   'smtp'  - PHPMailer over SMTP (Gmail app password, Brevo SMTP, ...). Needs the host to allow the port.
//   'brevo' - Brevo (Sendinblue) HTTPS API on port 443. Use this when the host blocks SMTP ports.
//   'mail'  - PHP's built-in mail(). Free hosts usually restrict or disable it.
setting('MAIL_DRIVER', 'smtp');
setting('MAIL_HOST', 'smtp.gmail.com');
setting('MAIL_PORT', 587);
setting('MAIL_SECURE', 'tls');                 // 'tls' (port 587) or 'ssl' (port 465)
setting('MAIL_USER', 'djoncrisczar@gmail.com');
setting('MAIL_PASS', 'zmvn gyvv bcpt khop');
setting('MAIL_API_KEY', '');                   // only for MAIL_DRIVER = 'brevo'
setting('MAIL_TIMEOUT', 12);                   // seconds; keeps login from hanging if the port is blocked
setting('MAIL_FROM', 'no-reply@cityhealth.gov');
setting('MAIL_FROM_NAME', 'City Health Office');

setting('UPLOAD_DIR', __DIR__ . '/uploads/');
setting('MAX_UPLOAD_BYTES', 5 * 1024 * 1024);  // 5 MB
setting('OTP_TTL_MINUTES', 10);
setting('OTP_MAX_ATTEMPTS', 5);
setting('PER_PAGE', 8);
setting('MIN_PASSWORD_LENGTH', 8);
setting('SEMINAR_WEEKDAYS', [3, 5]);           // ISO-8601: 3 = Wednesday, 5 = Friday
setting('SEMINAR_HORIZON_DAYS', 180);

// Never print PHP errors to visitors on a shared host; they are written to the error log instead.
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

date_default_timezone_set('Asia/Manila');

// ---------------------------------------------------------------------------
// Session
// ---------------------------------------------------------------------------
/** True for HTTPS requests, including ones that reach PHP through a proxy / Cloudflare. */
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string) (30 * 86400));  // idle timeout is enforced in current_user()
    ini_set('session.use_strict_mode', '1');
    session_name('HCSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => is_https(),
    ]);
    session_start();
}

// ---------------------------------------------------------------------------
// Database
// ---------------------------------------------------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';port=' . (int) DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
            try {
                $pdo->exec("SET time_zone = '+08:00'");   // keep DB and PHP clocks aligned (Asia/Manila)
            } catch (PDOException $e) {
                error_log('Could not set the database time zone: ' . $e->getMessage());
            }
        } catch (PDOException $e) {
            error_log('DB connection failed: ' . $e->getMessage());
            http_response_code(500);
            exit('The service is temporarily unavailable. Please contact the system administrator.');
        }
    }
    return $pdo;
}

/**
 * Remembers who is making changes so log_action() can record it.
 * (Earlier versions used a MySQL session variable read by database triggers; free hosts
 * disable triggers, so the logging is now done in PHP.)
 */
function set_audit_user(?int $userId = null): ?int
{
    static $id = null;
    if ($userId !== null) {
        $id = $userId;
    }
    return $id;
}

// ---------------------------------------------------------------------------
// Output / request helpers
// ---------------------------------------------------------------------------
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Invalid or expired form token. Go back, refresh the page and try again.');
    }
}

function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        exit('Method not allowed.');
    }
}

function is_ajax(): bool
{
    return (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/** Only allows redirects back to known internal pages. */
function safe_return(string $target, string $fallback = 'dashboard.php'): string
{
    $allowed = ['dashboard.php', 'processing.php', 'releasing.php', 'pending.php', 'booking.php',
                'reports.php', 'user_settings.php', 'encode_application.php', 'users.php'];
    $path = strtok($target, '?');
    return in_array($path, $allowed, true) ? $target : $fallback;
}

// ---------------------------------------------------------------------------
// Authentication
// ---------------------------------------------------------------------------
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        // Idle timeout: 30 minutes, unless "Remember me" was ticked (then 30 days).
        if (!empty($_SESSION['user_id'])) {
            $limit = !empty($_SESSION['remember']) ? 30 * 86400 : 1800;
            if (time() - (int) ($_SESSION['last_activity'] ?? 0) > $limit) {
                unset($_SESSION['user_id'], $_SESSION['remember'], $_SESSION['last_activity']);
            } else {
                $_SESSION['last_activity'] = time();
            }
        }
        if (!empty($_SESSION['user_id'])) {
            $stmt = db()->prepare(
                'SELECT id, username, name, email, role, theme_color, dark_mode, sidebar_collapsed
                   FROM Users WHERE id = ? AND is_verified = 1'
            );
            $stmt->execute([(int) $_SESSION['user_id']]);
            $user = $stmt->fetch() ?: null;
            if ($user === null) {
                unset($_SESSION['user_id']);
            }
        }
    }
    return $user;
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        if (is_ajax()) {
            json_response(['ok' => false, 'error' => 'Session expired.'], 401);
        }
        redirect('login.php');
    }
    set_audit_user((int) $user['id']);
    return $user;
}

// ---------------------------------------------------------------------------
// OTP + e-mail
// ---------------------------------------------------------------------------
/** Last e-mail error message of this request (shown by setup.php to help fix e-mail problems). */
function mail_last_error(?string $set = null): string
{
    static $msg = '';
    if ($set !== null) {
        $msg = $set;
    }
    return $msg;
}

/** Sends one HTML e-mail with the driver chosen by MAIL_DRIVER. Returns false (and logs why) on failure. */
function send_mail(string $toEmail, string $toName, string $subject, string $htmlBody): bool
{
    $driver = strtolower((string) MAIL_DRIVER);
    if ($driver === 'brevo') {
        return send_mail_brevo($toEmail, $toName, $subject, $htmlBody);
    }

    $base = __DIR__ . '/libs/PHPMailer/src/';
    if (!is_file($base . 'PHPMailer.php')) {
        error_log('PHPMailer not found in libs/PHPMailer/src/');
        mail_last_error('PHPMailer was not found in libs/PHPMailer/src/.');
        return false;
    }
    require_once $base . 'Exception.php';
    require_once $base . 'PHPMailer.php';
    require_once $base . 'SMTP.php';

    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        if ($driver === 'mail') {
            $mail->isMail();
        } else {
            $mail->isSMTP();
            $mail->Host       = MAIL_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = MAIL_USER;
            $mail->Password   = MAIL_PASS;
            $mail->SMTPSecure = MAIL_SECURE === 'ssl'
                ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = MAIL_PORT;
            $mail->Timeout    = (int) MAIL_TIMEOUT;   // a blocked port fails fast instead of hanging the login page
        }
        $mail->CharSet = 'UTF-8';
        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = trim(strip_tags($htmlBody));
        $mail->send();
        return true;
    } catch (Throwable $ex) {
        error_log('Mail failed (' . $driver . '): ' . $ex->getMessage());
        mail_last_error($ex->getMessage());
        return false;
    }
}

/**
 * Brevo transactional e-mail over HTTPS (port 443), for hosts that block SMTP.
 * MAIL_API_KEY is a Brevo "v3" API key; MAIL_FROM must be a sender verified in Brevo.
 */
function send_mail_brevo(string $toEmail, string $toName, string $subject, string $htmlBody): bool
{
    if (MAIL_API_KEY === '' || !function_exists('curl_init')) {
        error_log('Brevo mail needs MAIL_API_KEY and the PHP cURL extension.');
        mail_last_error('Brevo mail needs MAIL_API_KEY and the PHP cURL extension.');
        return false;
    }
    $payload = json_encode([
        'sender'      => ['name' => MAIL_FROM_NAME, 'email' => MAIL_FROM],
        'to'          => [['email' => $toEmail, 'name' => $toName]],
        'subject'     => $subject,
        'htmlContent' => $htmlBody,
        'textContent' => trim(strip_tags($htmlBody)),
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => (int) MAIL_TIMEOUT,
        CURLOPT_TIMEOUT        => (int) MAIL_TIMEOUT + 8,
        CURLOPT_HTTPHEADER     => [
            'accept: application/json',
            'content-type: application/json',
            'api-key: ' . MAIL_API_KEY,
        ],
    ]);
    $response = curl_exec($ch);
    $status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error    = curl_error($ch);
    curl_close($ch);

    if ($response === false || $status < 200 || $status >= 300) {
        error_log('Brevo mail failed: HTTP ' . $status . ' ' . $error . ' ' . substr((string) $response, 0, 300));
        mail_last_error('Brevo answered HTTP ' . $status . ' ' . $error . ' ' . substr((string) $response, 0, 200));
        return false;
    }
    return true;
}

/** Generates a 6-digit OTP, stores its hash (valid 10 minutes) and e-mails it. */
function issue_otp(array $user, string $purpose): bool
{
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $stmt = db()->prepare(
        'UPDATE Users
            SET otp_code = ?, otp_purpose = ?, otp_attempts = 0, otp_sent_at = NOW(),
                otp_expires_at = DATE_ADD(NOW(), INTERVAL ' . (int) OTP_TTL_MINUTES . ' MINUTE)
          WHERE id = ?'
    );
    $stmt->execute([password_hash($code, PASSWORD_DEFAULT), $purpose, (int) $user['id']]);

    $label = $purpose === 'profile' ? 'confirm your profile change' : 'finish signing in';
    $body  = '<div style="font-family:Arial,sans-serif;font-size:15px;color:#111">'
           . '<p>Hello ' . e($user['name']) . ',</p>'
           . '<p>Use this code to ' . e($label) . ' to the ' . e(APP_NAME) . ':</p>'
           . '<p style="font-size:32px;letter-spacing:8px;font-weight:bold;margin:16px 0">' . e($code) . '</p>'
           . '<p>It expires in ' . (int) OTP_TTL_MINUTES . ' minutes. If you did not request it, ignore this e-mail '
           . 'and tell your administrator.</p><p>' . e(OFFICE_NAME) . '</p></div>';

    $sent = send_mail((string) $user['email'], (string) $user['name'], 'Your verification code: ' . $code, $body);
    if (!$sent && APP_DEBUG) {
        $_SESSION['debug_otp'] = $code;
    }
    return $sent;
}

function mask_email(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    $visible = mb_substr($local, 0, 2);
    return $visible . str_repeat('*', max(1, mb_strlen($local) - 2)) . '@' . $domain;
}

// ---------------------------------------------------------------------------
// Presentation helpers
// ---------------------------------------------------------------------------
function theme_palette(string $name): array
{
    $themes = [
        'GREEN'  => ['accent' => '#15803d', 'dark' => '#14532d', 'soft' => '#dcfce7'],
        'BLUE'   => ['accent' => '#2563eb', 'dark' => '#1e3a8a', 'soft' => '#dbeafe'],
        'RED'    => ['accent' => '#dc2626', 'dark' => '#7f1d1d', 'soft' => '#fee2e2'],
        'YELLOW' => ['accent' => '#ca8a04', 'dark' => '#713f12', 'soft' => '#fef9c3'],
    ];
    return $themes[$name] ?? $themes['GREEN'];
}

function greeting(): string
{
    $h = (int) date('G');
    return $h < 12 ? 'Good morning' : ($h < 18 ? 'Good afternoon' : 'Good evening');
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $out !== '' ? $out : '?';
}

function icon(string $name, int $size = 18): string
{
    $paths = [
        'dashboard'  => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>',
        'processing' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'releasing'  => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
        'pending'    => '<circle cx="12" cy="12" r="10"/><line x1="10" y1="15" x2="10" y2="9"/><line x1="14" y1="15" x2="14" y2="9"/>',
        'booking'    => '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'reports'    => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        'settings'   => '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
        'menu'       => '<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'search'     => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'bell'       => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'filter'     => '<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>',
        'edit'       => '<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>',
        'printer'    => '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'eye'        => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'    => '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>',
        'users'      => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'plus'       =>'<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'logout'     => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'calendar'   => '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><rect x="7" y="14" width="3" height="3" fill="currentColor" stroke="none"/>',
        'user'       => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'trash'      => '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
        'help'       => '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'chevron-left'  => '<polyline points="15 18 9 12 15 6"/>',
        'chevron-right' => '<polyline points="9 18 15 12 9 6"/>',
        'x'          => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
    ];
    $p = $paths[$name] ?? '';
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" '
         . 'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . $p . '</svg>';
}

/** Circular logo (inline SVG so no image file is needed). */
function logo_svg(int $size = 44): string
{
    return '<svg class="logo" width="' . $size . '" height="' . $size . '" viewBox="0 0 48 48" role="img" aria-label="City Health logo">'
         . '<circle cx="24" cy="24" r="23" fill="#ffffff" stroke="#15803d" stroke-width="2"/>'
         . '<circle cx="24" cy="24" r="18" fill="#15803d"/>'
         . '<path d="M21 13h6v8h8v6h-8v8h-6v-8h-8v-6h8z" fill="#ffffff"/></svg>';
}

function status_badge(string $status): string
{
    $map = [
        'Pending'     => 'badge-pending',
        'Claimed'     => 'badge-claimed',
        'In Progress' => 'badge-progress',
        'Processing'  => 'badge-processing',
        'Scheduled'   => 'badge-progress',
        'Attended'    => 'badge-claimed',
    ];
    return '<span class="badge ' . ($map[$status] ?? 'badge-processing') . '">' . e($status) . '</span>';
}

// ---------------------------------------------------------------------------
// Pagination
// ---------------------------------------------------------------------------
function paginate(int $total, int $perPage = PER_PAGE): array
{
    $pages  = max(1, (int) ceil($total / $perPage));
    $page   = max(1, min($pages, (int) ($_GET['page'] ?? 1)));
    $offset = ($page - 1) * $perPage;
    return [
        'total'   => $total,
        'perPage' => $perPage,
        'pages'   => $pages,
        'page'    => $page,
        'offset'  => $offset,
        'from'    => $total === 0 ? 0 : $offset + 1,
        'to'      => min($total, $offset + $perPage),
    ];
}

/** Current URL with some query parameters replaced (null removes one). */
function url_with(array $overrides): string
{
    $q = array_merge($_GET, $overrides);
    foreach ($q as $k => $v) {
        if ($v === null || $v === '') {
            unset($q[$k]);
        }
    }
    $qs = http_build_query($q);
    return basename($_SERVER['PHP_SELF']) . ($qs !== '' ? '?' . $qs : '');
}

function render_table_footer(array $p): void
{
    ?>
    <div class="table-footer">
        <span class="muted">Showing <?= $p['from'] ?>-<?= $p['to'] ?> of <?= number_format($p['total']) ?> records</span>
        <nav class="pagination" aria-label="Pagination">
            <?php if ($p['page'] > 1): ?>
                <a class="btn btn-light btn-sm" href="<?= e(url_with(['page' => $p['page'] - 1])) ?>">Previous</a>
            <?php else: ?>
                <span class="btn btn-light btn-sm is-disabled">Previous</span>
            <?php endif; ?>
            <span class="page-indicator">Page <?= $p['page'] ?> of <?= $p['pages'] ?></span>
            <?php if ($p['page'] < $p['pages']): ?>
                <a class="btn btn-light btn-sm" href="<?= e(url_with(['page' => $p['page'] + 1])) ?>">Next</a>
            <?php else: ?>
                <span class="btn btn-light btn-sm is-disabled">Next</span>
            <?php endif; ?>
        </nav>
    </div>
    <?php
}

// ---------------------------------------------------------------------------
// Business rules
// ---------------------------------------------------------------------------
const CARD_COLORS = ['GREEN', 'YELLOW', 'GRAY'];

function log_action(int $applicationId, string $action): void
{
    $stmt = db()->prepare(
        'INSERT INTO TrackingLog (application_id, action, performed_by, logged_at)
         VALUES (?, ?, ?, NOW())'
    );
    $stmt->execute([$applicationId, $action, set_audit_user()]);
}

/** Records "Status changed: A -> B" (this used to be done by a database trigger). */
function log_status_change(int $applicationId, string $from, string $to): void
{
    if ($from !== $to) {
        log_action($applicationId, 'Status changed: ' . $from . ' -> ' . $to);
    }
}

/** Expiry date stored with a lab result: X-ray 6 months, Fecalysis 14 days (this used to be a trigger). */
function document_expiry(string $docType, ?DateTimeImmutable $from = null): string
{
    $from = $from ?? new DateTimeImmutable('now');
    return $from->modify($docType === 'XRAY' ? '+6 months' : '+14 days')->format('Y-m-d H:i:s');
}

/** Upcoming Wednesday/Friday dates (Y-m-d => "Wednesday, November 11, 2026"). */
function seminar_dates(int $limit = 12): array
{
    $out = [];
    $d = new DateTimeImmutable('today');
    for ($i = 0; $i <= SEMINAR_HORIZON_DAYS && count($out) < $limit; $i++) {
        $day = $d->modify("+{$i} day");
        if (in_array((int) $day->format('N'), SEMINAR_WEEKDAYS, true)) {
            $out[$day->format('Y-m-d')] = $day->format('l, F j, Y');
        }
    }
    return $out;
}

/** Server-side rule: Wednesdays and Fridays only, today or later, within the horizon. */
function is_valid_seminar_date(string $date): bool
{
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $errors = DateTimeImmutable::getLastErrors();
    if ($dt === false || ($errors && ($errors['warning_count'] || $errors['error_count']))) {
        return false;
    }
    if ($dt->format('Y-m-d') !== $date) {
        return false;
    }
    if (!in_array((int) $dt->format('N'), SEMINAR_WEEKDAYS, true)) {
        return false;
    }
    $today = new DateTimeImmutable('today');
    return $dt >= $today && $dt <= $today->modify('+' . SEMINAR_HORIZON_DAYS . ' day');
}

/**
 * Compares an application against LabRequirement.
 * Uploaded lab results must exist (X-ray, Fecalysis where required); each applicant has a
 * unique result, so no expiry is checked. The Food Safety Seminar never blocks release:
 * staff may book it now or continue processing without it.
 * @return array{required: string[], missing: string[], notes: string[]}
 */
function requirement_status(int $applicationId): array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT card_color FROM Application WHERE id = ?');
    $stmt->execute([$applicationId]);
    $color = $stmt->fetchColumn();
    if ($color === false) {
        return ['required' => [], 'missing' => ['Application not found'], 'notes' => []];
    }

    $req = $pdo->prepare('SELECT requirement FROM LabRequirement WHERE card_color = ?');
    $req->execute([$color]);
    $required = $req->fetchAll(PDO::FETCH_COLUMN);

    $labels = [
        'XRAY'      => 'X-ray',
        'FECALYSIS' => 'Fecalysis',
        'SEMINAR'   => 'Food Safety Seminar',
    ];
    $missing = [];
    $notes   = [];
    foreach ($required as $r) {
        if ($r === 'SEMINAR') {
            $q = $pdo->prepare('SELECT status FROM SeminarBooking WHERE application_id = ?');
            $q->execute([$applicationId]);
            $s = $q->fetchColumn();
            if ($s === false) {
                $notes[] = 'Food Safety Seminar not booked (optional, can be booked later).';
            } elseif ($s === 'Scheduled') {
                $notes[] = 'Food Safety Seminar booked, not yet attended.';
            }
        } else {
            $q = $pdo->prepare('SELECT COUNT(*) FROM UploadedDocument WHERE application_id = ? AND doc_type = ?');
            $q->execute([$applicationId, $r]);
            if ((int) $q->fetchColumn() === 0) {
                $missing[] = $labels[$r] . ' result not uploaded';
            }
        }
    }
    return [
        'required' => array_map(static fn ($r) => $labels[$r] ?? $r, $required),
        'missing'  => $missing,
        'notes'    => $notes,
    ];
}

/** Barangay masterlist (names, alphabetical). */
function barangay_list(): array
{
    static $list = null;
    if ($list === null) {
        $list = db()->query('SELECT name FROM Barangay ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    }
    return $list;
}

function known_barangays(): array
{
    return barangay_list();
}

function barangay_select(string $name, string $selected = '', string $emptyLabel = 'Select barangay', array $attrs = []): string
{
    $extra = '';
    foreach ($attrs as $k => $v) {
        $extra .= ' ' . e($k) . ($v === true ? '' : '="' . e($v) . '"');
    }
    $html = '<select name="' . e($name) . '"' . $extra . '><option value="">' . e($emptyLabel) . '</option>';
    foreach (barangay_list() as $b) {
        $html .= '<option value="' . e($b) . '"' . ($b === $selected ? ' selected' : '') . '>' . e($b) . '</option>';
    }
    return $html . '</select>';
}

// ---------------------------------------------------------------------------
// Date + filter helpers
// ---------------------------------------------------------------------------
/** Returns $s when it is a real YYYY-MM-DD date, otherwise null. */
function valid_ymd(?string $s): ?string
{
    if ($s === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    return ($d !== false && $d->format('Y-m-d') === $s) ? $s : null;
}

/**
 * Text input with a calendar button (see assets/js/script.js: [data-datepicker]).
 * $opts: id, weekdays ("3,5" = Wed/Fri, ISO numbers), min ("today" or Y-m-d), required.
 */
function date_field(string $name, ?string $value = '', array $opts = []): string
{
    $id  = $opts['id'] ?? ('d_' . preg_replace('/\W+/', '_', $name));
    $att = ' data-datepicker';
    foreach (['weekdays', 'min', 'max'] as $k) {
        if (!empty($opts[$k])) {
            $att .= ' data-' . $k . '="' . e($opts[$k]) . '"';
        }
    }
    if (!empty($opts['required'])) {
        $att .= ' required';
    }
    return '<div class="date-field">'
         . '<input type="text" id="' . e($id) . '" name="' . e($name) . '" value="' . e((string) $value) . '"'
         . ' placeholder="' . e($opts['placeholder'] ?? 'YYYY-MM-DD') . '" maxlength="10" autocomplete="off"'
         . ' inputmode="numeric"' . $att . '>'
         . '<button type="button" class="date-btn" data-date-for="' . e($id) . '" aria-label="Choose a date">'
         . icon('calendar', 16) . '</button></div>';
}

/** Adds "col >= from AND col < to+1day" for GET[$fromKey]/GET[$toKey]. */
function add_date_range(array &$where, array &$params, string $column, string $fromKey = 'from', string $toKey = 'to'): void
{
    $from = valid_ymd($_GET[$fromKey] ?? null);
    $to   = valid_ymd($_GET[$toKey] ?? null);
    if ($from !== null) {
        $where[]  = "$column >= ?";
        $params[] = $from . ' 00:00:00';
    }
    if ($to !== null) {
        $where[]  = "$column < ?";
        $params[] = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    }
}

/** LIKE pattern that treats %, _ and \ literally. */
function like_term(string $s): string
{
    return '%' . addcslashes($s, '%_\\') . '%';
}

/** True when any of the given GET keys carries a value (used to open the Filters panel). */
function filters_active(array $keys): bool
{
    foreach ($keys as $k) {
        if (isset($_GET[$k]) && trim((string) $_GET[$k]) !== '') {
            return true;
        }
    }
    return false;
}

function parse_colors(?string $csv): array
{
    $out = [];
    foreach (explode(',', (string) $csv) as $c) {
        $c = strtoupper(trim($c));
        if (in_array($c, CARD_COLORS, true) && !in_array($c, $out, true)) {
            $out[] = $c;
        }
    }
    return $out;
}

function color_chip(string $color): string
{
    return '<span class="chip chip-' . strtolower($color) . '"><i class="dot-sm"></i>' . e($color) . '</span>';
}

function color_chips(?string $csv, string $fallback = ''): string
{
    $colors = parse_colors($csv);
    if (!$colors && $fallback !== '') {
        $colors = [$fallback];
    }
    return implode(' ', array_map('color_chip', $colors));
}

// ---------------------------------------------------------------------------
// Section tips (the "?" button at the bottom right of every page)
// ---------------------------------------------------------------------------
function section_tips(string $key): array
{
    $tips = [
        'dashboard' => [
            'title'    => 'Dashboard',
            'overview' => [
                'The Dashboard is the big picture of every health card application the office has encoded. The four cards at the top show the total number of applications, how many are still in Processing, how many health cards have been released (claimed), and how many are Pending and need follow-up.',
                'Under them, the "Health card records" table lists applicants one card category at a time: GREEN, YELLOW or GRAY. PINK is reserved for a future card type and is not active yet.',
            ],
            'tip' => 'Looking for one person? Type a name, OR number or health card number in the top search bar. To act on a record, open Processing, Releasing or Pending from the menu.',
        ],
        'processing' => [
            'title'    => 'Processing',
            'overview' => [
                'Processing holds applicants whose requirements are still being checked. Front-desk staff encode the applicant here (nobody applies online), attach the lab results (X-ray, plus Fecalysis for YELLOW cards), and keep the record until the applicant has been issued a physical health card.',
                'Once the card exists, open the applicant with Edit, type the health card number in the Release checklist and send it to Releasing.',
            ],
            'tip' => 'Press "New application" to encode someone. Use Filters to narrow the list by processed date, card color, occupation, workplace or barangay.',
        ],
        'encode' => [
            'title'    => 'Encoding an application',
            'overview' => [
                'This form records the applicant and their lab results. GREEN and YELLOW cards need name, age, gender, occupation, workplace and barangay. GRAY cards only need name, age, gender and barangay. The processed date is stamped automatically.',
                'The Release checklist on the right shows what is still missing. When everything is uploaded and the applicant has their card, enter the health card number and send the record to Releasing. YELLOW applicants may also book the Food Safety Seminar from here.',
            ],
            'tip' => 'Spotted a lab result that was not checked thoroughly? Use "Mark for pending" and write what is wrong, so the case can be followed up from the Pending page.',
        ],
        'releasing' => [
            'title'    => 'Releasing',
            'overview' => [
                'Releasing lists applicants who already have a health card number. "In Progress" means the card is ready and waiting to be picked up, "Claimed" means the applicant has collected it (the claimed date is recorded), and "Pending" means the record was put on hold.',
            ],
            'tip' => 'When the applicant collects the card, press "Mark claimed". Made a typing mistake? Use Edit to correct the details or the card number.',
        ],
        'pending' => [
            'title'    => 'Pending',
            'overview' => [
                'Pending is the follow-up list. An application is placed here when something is wrong or missing, for example a lab result that needs to be re-checked. It can happen before the applicant has a health card or after one was already issued, which is why you can tick more than one card color.',
                'Each pending application keeps the reason that was written when it was put on hold.',
            ],
            'tip' => 'Press "New Pending", look the applicant up by OR or health card number, tick the colors involved and write the reason. When the issue is fixed, press "Resume" to put the application back where it was.',
        ],
        'booking' => [
            'title'    => 'Booking',
            'overview' => [
                'Booking lists YELLOW card applicants who chose to book the Food Safety Seminar. Seminars are held on Wednesdays and Fridays only, so the calendar only lets you pick those days.',
                'The contact number is collected here, because it is only needed for seminar reminders.',
            ],
            'tip' => 'On the seminar day, press "Attended" beside each person who showed up. Need a different date? Use Reschedule.',
        ],
        'reports' => [
            'title'    => 'Reports',
            'overview' => [
                'Reports summarize the applications received and the cards claimed for each color, with each color\'s share of the total. Pick a whole month from the list, or choose one exact day with the calendar.',
                'The PDF is the office\'s proof of work: it carries the "Office of the City Health" header and the same table you see on screen. Both Staff and Admin can print it.',
            ],
            'tip' => 'For an end-of-day proof of work, choose today\'s date in the calendar and press "Print summary".',
        ],
        'settings' => [
            'title'    => 'User Settings',
            'overview' => [
                'Here you can change your display name, e-mail and password, switch dark mode and pick the theme color used across the system.',
                'Changing your name, e-mail or password is a sensitive update, so a 6-digit code is sent to your current e-mail address first. The code is valid for 10 minutes.',
            ],
            'tip' => 'To change your password you must also type your current password. Leave the password boxes empty to keep it.',
        ],
        'users' => [
            'title'    => 'Manage Accounts',
            'overview' => [
                'Only administrators see this page. New staff request an account from the login page; you approve or reject those requests here. You can also delete an account, for example when someone no longer works at the office or the account was created with wrong information.',
                'Every deletion asks for a reason and is recorded.',
            ],
            'tip' => 'Deleting an account cannot be undone. You cannot delete your own account or the last remaining administrator.',
        ],
    ];
    return $tips[$key] ?? $tips['dashboard'];
}

// ---------------------------------------------------------------------------
// Reports (shared by reports.php and generate_pdf.php)
// ---------------------------------------------------------------------------

/**
 * Resolves ?month=YYYY-MM or ?day=YYYY-MM-DD into a report period.
 * @return array{start: string, end: string, title: string, month: string, day: ?string}
 */
function report_period(?string $month, ?string $day = null): array
{
    if ($day !== null && $day !== '') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        if ($d !== false && $d->format('Y-m-d') === $day) {
            return [
                'start' => $d->format('Y-m-d'),
                'end'   => $d->modify('+1 day')->format('Y-m-d'),
                'title' => $d->format('F j, Y') . ' daily',
                'month' => $d->format('Y-m'),
                'day'   => $day,
            ];
        }
    }
    $m = DateTimeImmutable::createFromFormat('!Y-m', (string) $month);
    if ($m === false || $m->format('Y-m') !== $month) {
        $m = new DateTimeImmutable('first day of this month midnight');
    }
    return [
        'start' => $m->format('Y-m-01'),
        'end'   => $m->modify('+1 month')->format('Y-m-01'),
        'title' => $m->format('F Y'),
        'month' => $m->format('Y-m'),
        'day'   => null,
    ];
}

/** Applications received and cards claimed per category inside [start, end). */
function report_data(string $start, string $end): array
{
    $pdo = db();
    $apps = $pdo->prepare('SELECT card_color, COUNT(*) FROM Application WHERE created_at >= ? AND created_at < ? GROUP BY card_color');
    $apps->execute([$start, $end]);
    $applications = $apps->fetchAll(PDO::FETCH_KEY_PAIR);

    $cl = $pdo->prepare('SELECT card_color, COUNT(*) FROM Application WHERE claimed_at >= ? AND claimed_at < ? GROUP BY card_color');
    $cl->execute([$start, $end]);
    $claimed = $cl->fetchAll(PDO::FETCH_KEY_PAIR);

    $totalApps = array_sum(array_map('intval', $applications));
    $totalClaimed = array_sum(array_map('intval', $claimed));

    $rows = [];
    foreach (CARD_COLORS as $c) {
        $n = (int) ($applications[$c] ?? 0);
        $rows[] = [
            'category'     => $c,
            'applications' => $n,
            'claimed'      => (int) ($claimed[$c] ?? 0),
            'share'        => $totalApps > 0 ? round($n / $totalApps * 100, 1) : 0.0,
        ];
    }
    return [
        'rows'  => $rows,
        'total' => [
            'category'     => 'Total',
            'applications' => $totalApps,
            'claimed'      => $totalClaimed,
            'share'        => $totalApps > 0 ? 100.0 : 0.0,
        ],
    ];
}

// ---------------------------------------------------------------------------
// Seminar booking (shared by encode_application.php and schedule_seminar.php)
// ---------------------------------------------------------------------------
function valid_phone(string $s): bool
{
    return (bool) preg_match('/^[0-9+\-\s()]{7,20}$/', $s);
}

/**
 * Books or reschedules the Food Safety Seminar. Call inside a transaction.
 * Enforces Wednesdays/Fridays only and stores the applicant's contact number.
 * @throws DomainException on any rule violation
 */
function save_seminar_booking(PDO $pdo, int $applicationId, string $date, string $contact, int $userId): string
{
    $contact = trim($contact);
    if (!is_valid_seminar_date($date)) {
        throw new DomainException('Seminars can only be booked on a Wednesday or a Friday, from today onward.');
    }
    if (!valid_phone($contact)) {
        throw new DomainException('Enter a valid contact number for the seminar booking.');
    }
    $app = $pdo->prepare('SELECT card_color, status FROM Application WHERE id = ?');
    $app->execute([$applicationId]);
    $a = $app->fetch();
    if (!$a || $a['card_color'] !== 'YELLOW') {
        throw new DomainException('Only YELLOW card applicants take the Food Safety Seminar.');
    }
    if ($a['status'] === 'Claimed') {
        throw new DomainException('This health card was already claimed.');
    }
    $cur = $pdo->prepare('SELECT status FROM SeminarBooking WHERE application_id = ?');
    $cur->execute([$applicationId]);
    $existing = $cur->fetchColumn();
    if ($existing === 'Attended') {
        throw new DomainException('This applicant already attended the seminar.');
    }
    $pdo->prepare(
        "INSERT INTO SeminarBooking (application_id, seminar_date, status, scheduled_by)
         VALUES (?, ?, 'Scheduled', ?)
         ON DUPLICATE KEY UPDATE seminar_date = VALUES(seminar_date), status = 'Scheduled', scheduled_by = VALUES(scheduled_by)"
    )->execute([$applicationId, $date, $userId]);
    $pdo->prepare('UPDATE Application SET contact_number = ? WHERE id = ?')->execute([$contact, $applicationId]);
    log_action($applicationId, ($existing ? 'Seminar rescheduled to ' : 'Seminar scheduled for ') . $date);
    return 'Seminar booked for ' . date('l, F j, Y', strtotime($date)) . '.';
}
