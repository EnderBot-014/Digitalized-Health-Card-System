<?php
include 'connection.php';
/**
 * encode_application.php - front-desk data entry (create / edit) and lab document upload.
 * Also streams uploaded documents to logged-in staff:  encode_application.php?doc=ID
 *
 * Fields depend on the card color:
 *   GREEN / YELLOW : name, age, gender, occupation, workplace, barangay
 *   GRAY           : name, age, gender, barangay
 */
require __DIR__ . '/config.php';
$user = require_login();
$pdo  = db();

const ALLOWED_MIME = [
    'application/pdf' => 'pdf',
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
];

// ---------------------------------------------------------------------------
// Secure document viewer (uploads/ is not web-accessible)
// ---------------------------------------------------------------------------
if (isset($_GET['doc'])) {
    $d = $pdo->prepare('SELECT stored_name, original_name, mime_type FROM UploadedDocument WHERE id = ?');
    $d->execute([(int) $_GET['doc']]);
    $doc  = $d->fetch();
    $path = $doc ? UPLOAD_DIR . basename($doc['stored_name']) : '';
    if (!$doc || !is_file($path)) {
        http_response_code(404);
        exit('Document not found.');
    }
    $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $doc['original_name']);
    header('Content-Type: ' . $doc['mime_type']);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: inline; filename="' . $safeName . '"');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
    readfile($path);
    exit;
}

// ---------------------------------------------------------------------------
// Load context
// ---------------------------------------------------------------------------
$id  = (int) ($_GET['id'] ?? 0);
$app = null;
if ($id > 0) {
    $s = $pdo->prepare('SELECT * FROM Application WHERE id = ?');
    $s->execute([$id]);
    $app = $s->fetch();
    if (!$app) {
        flash_set('error', 'Application not found.');
        redirect('processing.php');
    }
}

$reqMap = ['GREEN' => [], 'YELLOW' => [], 'GRAY' => []];
foreach ($pdo->query('SELECT card_color, requirement FROM LabRequirement') as $r) {
    $reqMap[$r['card_color']][] = $r['requirement'];
}

// Where this record "lives" decides the menu highlight and the Cancel link
$stage = 'processing';
if ($app) {
    $stage = $app['status'] === 'Pending' ? 'pending'
           : (in_array($app['status'], ['In Progress', 'Claimed'], true) ? 'releasing' : 'processing');
}
$backUrl = $stage . '.php';
$showHc  = $app && ($app['HealthCard_Number'] !== null || in_array($app['status'], ['In Progress', 'Claimed'], true));

$errors = [];

/** Validates one uploaded file; returns its details or null if none was sent. */
function read_upload(string $field, string $label, array &$errors): ?array
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $f = $_FILES[$field];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > MAX_UPLOAD_BYTES) {
        $errors[] = "$label file is larger than 5 MB.";
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        $errors[] = "$label upload failed. Please try again.";
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset(ALLOWED_MIME[$mime])) {
        $errors[] = "$label must be a PDF, JPG or PNG file.";
        return null;
    }
    return [
        'tmp'  => $f['tmp_name'],
        'name' => mb_substr(basename((string) $f['name']), 0, 200),
        'mime' => $mime,
        'size' => (int) $f['size'],
        'ext'  => ALLOWED_MIME[$mime],
    ];
}

// ---------------------------------------------------------------------------
// Save
// ---------------------------------------------------------------------------
$old = $app ?: [
    'OR_Number' => '', 'card_color' => 'GREEN', 'full_name' => '', 'age' => '', 'gender' => '',
    'occupation' => '', 'workplace' => '', 'barangay' => '', 'HealthCard_Number' => '', 'claimed_at' => null,
];
$old['seminar_date']   = '';
$old['contact_number'] = $app['contact_number'] ?? '';
$old['claimed_date']   = ($app && $app['claimed_at']) ? date('Y-m-d', strtotime($app['claimed_at'])) : '';
$bookOpen = false;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash_set('error', 'The upload was too large for the server. Files must be 5 MB or smaller.');
        redirect('encode_application.php' . ($id ? '?id=' . $id : ''));
    }
    csrf_verify();

    $in = [
        'OR_Number'         => trim((string) ($_POST['OR_Number'] ?? '')),
        'card_color'        => strtoupper((string) ($_POST['card_color'] ?? '')),
        'full_name'         => trim((string) ($_POST['full_name'] ?? '')),
        'age'               => trim((string) ($_POST['age'] ?? '')),
        'gender'            => (string) ($_POST['gender'] ?? ''),
        'occupation'        => trim((string) ($_POST['occupation'] ?? '')),
        'workplace'         => trim((string) ($_POST['workplace'] ?? '')),
        'barangay'          => trim((string) ($_POST['barangay'] ?? '')),
        'HealthCard_Number' => trim((string) ($_POST['HealthCard_Number'] ?? '')),
        'claimed_date'      => trim((string) ($_POST['claimed_date'] ?? '')),
        'seminar_date'      => trim((string) ($_POST['seminar_date'] ?? '')),
        'contact_number'    => trim((string) ($_POST['contact_number'] ?? '')),
    ];
    $old = array_merge($old, $in);
    $color = $in['card_color'];
    $needsWork = in_array($color, ['GREEN', 'YELLOW'], true);
    $bookOpen = ($color === 'YELLOW' && $in['seminar_date'] !== '');

    if (!preg_match('/^[A-Za-z0-9\-\/]{3,30}$/', $in['OR_Number'])) {
        $errors[] = 'OR number must be 3-30 characters (letters, numbers, - or /).';
    }
    if (!in_array($color, CARD_COLORS, true)) {
        $errors[] = 'Choose a health card color.';
    }
    if ($in['full_name'] === '' || mb_strlen($in['full_name']) > 120) {
        $errors[] = 'Enter the applicant\'s full name (up to 120 characters).';
    }
    if (!ctype_digit($in['age']) || (int) $in['age'] < 1 || (int) $in['age'] > 120) {
        $errors[] = 'Age must be a number between 1 and 120.';
    }
    if (!in_array($in['gender'], ['Male', 'Female'], true)) {
        $errors[] = 'Select a gender.';
    }
    if ($needsWork) {
        foreach (['occupation' => 'Occupation', 'workplace' => 'Workplace'] as $k => $label) {
            if ($in[$k] === '' || mb_strlen($in[$k]) > 150) {
                $errors[] = "$label is required.";
            }
        }
    }
    $legacyBarangay = $app && $in['barangay'] === $app['barangay'];
    if (!in_array($in['barangay'], barangay_list(), true) && !$legacyBarangay) {
        $errors[] = 'Select a barangay from the list.';
    }

    if ($showHc) {
        $needHc = in_array($app['status'], ['In Progress', 'Claimed'], true);
        if ($in['HealthCard_Number'] === '' && $needHc) {
            $errors[] = 'The health card number cannot be empty once a card is in Releasing.';
        } elseif ($in['HealthCard_Number'] !== '' && !preg_match('/^[A-Za-z0-9\-\/ ]{3,30}$/', $in['HealthCard_Number'])) {
            $errors[] = 'Health card number must be 3-30 characters (letters, numbers, spaces, - or /).';
        }
    }
    if ($app && $app['status'] === 'Claimed') {
        $cd = valid_ymd($in['claimed_date']);
        if ($cd === null || $cd > date('Y-m-d')) {
            $errors[] = 'Enter a valid claimed date that is not in the future.';
        }
    }
    if ($color === 'YELLOW' && $in['seminar_date'] !== '') {
        if (!is_valid_seminar_date($in['seminar_date'])) {
            $errors[] = 'Seminars can only be booked on a Wednesday or a Friday, from today onward.';
        }
        if (!valid_phone($in['contact_number'])) {
            $errors[] = 'Enter a valid contact number for the seminar booking.';
        }
    }

    $files  = [];
    $needed = $reqMap[$color] ?? [];
    foreach (['XRAY' => ['xray_file', 'X-ray'], 'FECALYSIS' => ['fecalysis_file', 'Fecalysis']] as $type => [$field, $label]) {
        if (!in_array($type, $needed, true)) {
            continue;
        }
        $f = read_upload($field, $label, $errors);
        if ($f) {
            $files[$type] = $f;
        }
    }

    if (!$errors) {
        $moved = [];
        $note  = '';
        $createdId = 0;
        // Free hosts often use MyISAM tables, where rollBack() silently does nothing. So when a NEW
        // application fails halfway, remove what was already written by hand (harmless after a real rollback).
        $undo = static function () use ($pdo, &$createdId, &$moved): void {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($moved as $path) {
                @unlink($path);
            }
            if ($createdId > 0) {
                foreach (['UploadedDocument', 'SeminarBooking', 'TrackingLog'] as $table) {
                    $pdo->prepare("DELETE FROM $table WHERE application_id = ?")->execute([$createdId]);
                }
                $pdo->prepare('DELETE FROM Application WHERE id = ?')->execute([$createdId]);
            }
        };
        try {
            $pdo->beginTransaction();
            $occ  = $needsWork ? $in['occupation'] : null;
            $work = $needsWork ? $in['workplace'] : null;

            if ($app) {
                $sql = 'UPDATE Application SET OR_Number=?, card_color=?, full_name=?, age=?, gender=?,
                               occupation=?, workplace=?, barangay=?';
                $par = [$in['OR_Number'], $color, $in['full_name'], (int) $in['age'], $in['gender'], $occ, $work, $in['barangay']];
                if ($showHc) {
                    $sql .= ', HealthCard_Number=?';
                    $par[] = $in['HealthCard_Number'] !== '' ? $in['HealthCard_Number'] : null;
                }
                if ($app['status'] === 'Claimed') {
                    $time = $app['claimed_at'] ? date('H:i:s', strtotime($app['claimed_at'])) : '00:00:00';
                    $sql .= ', claimed_at=?';
                    $par[] = $in['claimed_date'] . ' ' . $time;
                }
                $sql .= ' WHERE id=?';
                $par[] = $app['id'];
                $pdo->prepare($sql)->execute($par);
                $appId = (int) $app['id'];
            } else {
                $pdo->prepare(
                    'INSERT INTO Application (OR_Number, card_color, full_name, age, gender, occupation, workplace,
                            barangay, encoded_by)
                     VALUES (?,?,?,?,?,?,?,?,?)'
                )->execute([$in['OR_Number'], $color, $in['full_name'], (int) $in['age'], $in['gender'], $occ, $work,
                            $in['barangay'], $user['id']]);
                $appId = (int) $pdo->lastInsertId();
                $createdId = $appId;   // lets the error handlers undo the insert if the database cannot roll back
                log_action($appId, 'Application encoded (OR ' . $in['OR_Number'] . ', ' . $color . ')');
            }

            foreach ($files as $type => $f) {
                $stored = bin2hex(random_bytes(16)) . '.' . $f['ext'];
                if (!move_uploaded_file($f['tmp'], UPLOAD_DIR . $stored)) {
                    throw new RuntimeException('Could not store the uploaded file.');
                }
                $moved[] = UPLOAD_DIR . $stored;
                $pdo->prepare(
                    'INSERT INTO UploadedDocument
                        (application_id, doc_type, original_name, stored_name, mime_type, file_size, uploaded_at, expires_at, uploaded_by)
                     VALUES (?,?,?,?,?,?,NOW(),?,?)'
                )->execute([$appId, $type, $f['name'], $stored, $f['mime'], $f['size'], document_expiry($type), $user['id']]);
                log_action($appId, ($type === 'XRAY' ? 'X-ray' : 'Fecalysis') . ' uploaded');
            }
            if ($app) {
                log_action($appId, 'Application details updated');
            }
            if ($color === 'YELLOW' && $in['seminar_date'] !== '') {
                $note = ' ' . save_seminar_booking($pdo, $appId, $in['seminar_date'], $in['contact_number'], (int) $user['id']);
            }
            $pdo->commit();

            flash_set('success', ($app ? 'Application updated.' : 'Application encoded.') . $note);
            redirect('encode_application.php?id=' . $appId);
        } catch (DomainException $ex) {
            $undo();
            $errors[] = $ex->getMessage();
        } catch (PDOException $ex) {
            $undo();
            if ($ex->getCode() === '23000') {
                $errors[] = str_contains($ex->getMessage(), 'uq_application_hc')
                    ? 'That health card number is already assigned to another applicant.'
                    : 'That OR number is already in use. OR numbers must be unique.';
            } else {
                error_log('encode_application: ' . $ex->getMessage());
                $errors[] = 'The application could not be saved. Please try again.';
            }
        } catch (Throwable $ex) {
            $undo();
            error_log('encode_application: ' . $ex->getMessage());
            $errors[] = 'The application could not be saved. Please try again.';
        }
    }
}

// ---------------------------------------------------------------------------
// Data for the edit view
// ---------------------------------------------------------------------------
$docs = $history = [];
$reqStatus = ['required' => [], 'missing' => [], 'notes' => []];
$seminar = null;
if ($app) {
    $d = $pdo->prepare(
        'SELECT id, doc_type, original_name, uploaded_at, file_size
           FROM UploadedDocument WHERE application_id = ? ORDER BY uploaded_at DESC, id DESC'
    );
    $d->execute([$app['id']]);
    $docs = $d->fetchAll();

    $h = $pdo->prepare(
        'SELECT t.action, t.logged_at, u.name
           FROM TrackingLog t LEFT JOIN Users u ON u.id = t.performed_by
          WHERE t.application_id = ? ORDER BY t.logged_at DESC, t.id DESC LIMIT 8'
    );
    $h->execute([$app['id']]);
    $history = $h->fetchAll();

    $reqStatus = requirement_status((int) $app['id']);
    $sm = $pdo->prepare('SELECT seminar_date, status FROM SeminarBooking WHERE application_id = ?');
    $sm->execute([$app['id']]);
    $seminar = $sm->fetch() ?: null;
}

$pageTitle = $app ? 'Edit application' : 'New application';
$activeNav = $stage;
$tipKey    = 'encode';
require __DIR__ . '/header.php';
?>
<div class="page-head">
    <div>
        <h1><?= $app ? 'Edit application' : 'New application' ?></h1>
        <?php if ($app): ?><p class="muted">OR # <?= e($app['OR_Number']) ?></p><?php endif; ?>
    </div>
    <?php if ($app): ?><div><?= status_badge($app['status']) ?></div><?php endif; ?>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error" role="alert">
        <strong>Please fix the following:</strong>
        <ul class="alert-list">
            <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="card form-card"
      action="encode_application.php<?= $app ? '?id=' . (int) $app['id'] : '' ?>"
      id="encodeForm" data-req='<?= e(json_encode($reqMap)) ?>'>
    <?= csrf_field() ?>
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) MAX_UPLOAD_BYTES ?>">

    <h2>Applicant details</h2>
    <div class="form-grid">
        <?php if ($app): ?>
        <div class="field">
            <label>Processed date</label>
            <input type="text" value="<?= e(date('F j, Y g:i A', strtotime($app['created_at']))) ?>" disabled>
        </div>
        <?php endif; ?>
        <div class="field">
            <label for="OR_Number">OR #</label>
            <input type="text" id="OR_Number" name="OR_Number" required maxlength="30" value="<?= e($old['OR_Number']) ?>">
        </div>
        <div class="field">
            <label for="card_color">Health card color</label>
            <select id="card_color" name="card_color" required>
                <?php foreach (CARD_COLORS as $c): ?>
                    <option value="<?= $c ?>" <?= $old['card_color'] === $c ? 'selected' : '' ?>><?= $c ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field span-2">
            <label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name" required maxlength="120" value="<?= e($old['full_name']) ?>">
        </div>
        <div class="field">
            <label for="age">Age</label>
            <input type="number" id="age" name="age" required min="1" max="120" value="<?= e($old['age']) ?>">
        </div>
        <div class="field">
            <label for="gender">Gender</label>
            <select id="gender" name="gender" required>
                <option value="">Select</option>
                <?php foreach (['Male', 'Female'] as $g): ?>
                    <option <?= $old['gender'] === $g ? 'selected' : '' ?>><?= $g ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field" data-colors="GREEN YELLOW">
            <label for="occupation">Occupation</label>
            <input type="text" id="occupation" name="occupation" maxlength="100" data-required-when-shown
                   value="<?= e($old['occupation']) ?>">
        </div>
        <div class="field" data-colors="GREEN YELLOW">
            <label for="workplace">Workplace</label>
            <input type="text" id="workplace" name="workplace" maxlength="150" data-required-when-shown
                   value="<?= e($old['workplace']) ?>">
        </div>
        <div class="field">
            <label for="barangay">Barangay</label>
            <select id="barangay" name="barangay" required>
                <option value="">Select barangay</option>
                <?php if ($app && !in_array($app['barangay'], barangay_list(), true)): ?>
                    <option value="<?= e($app['barangay']) ?>" <?= $old['barangay'] === $app['barangay'] ? 'selected' : '' ?>><?= e($app['barangay']) ?></option>
                <?php endif; ?>
                <?php foreach (barangay_list() as $b): ?>
                    <option value="<?= e($b) ?>" <?= $old['barangay'] === $b ? 'selected' : '' ?>><?= e($b) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($showHc): ?>
        <div class="field">
            <label for="HealthCard_Number">Health card number</label>
            <input type="text" id="HealthCard_Number" name="HealthCard_Number" maxlength="30"
                   value="<?= e($old['HealthCard_Number']) ?>" <?= in_array($app['status'], ['In Progress', 'Claimed'], true) ? 'required' : '' ?>>
        </div>
        <?php endif; ?>
        <?php if ($app && $app['status'] === 'Claimed'): ?>
        <div class="field">
            <label for="claimed_date">Claimed date</label>
            <?= date_field('claimed_date', $old['claimed_date'], ['id' => 'claimed_date', 'max' => 'today', 'required' => true]) ?>
        </div>
        <?php endif; ?>
    </div>

    <h2>Lab requirements</h2>
    <div class="form-grid">
        <div class="field" data-req="XRAY">
            <label for="xray_file">X-ray result</label>
            <input type="file" id="xray_file" name="xray_file" accept=".pdf,.jpg,.jpeg,.png" data-max="<?= (int) MAX_UPLOAD_BYTES ?>">
            <small class="hint">PDF, JPG or PNG, up to 5 MB.</small>
        </div>
        <div class="field" data-req="FECALYSIS">
            <label for="fecalysis_file">Fecalysis result</label>
            <input type="file" id="fecalysis_file" name="fecalysis_file" accept=".pdf,.jpg,.jpeg,.png" data-max="<?= (int) MAX_UPLOAD_BYTES ?>">
            <small class="hint">PDF, JPG or PNG, up to 5 MB.</small>
        </div>

        <div class="field span-2" data-req="SEMINAR">
            <label>Food Safety Seminar</label>
            <div class="static-field">
                <?php if ($seminar): ?>
                    <?= status_badge($seminar['status']) ?>
                    <span><?= e(date('l, F j, Y', strtotime($seminar['seminar_date']))) ?></span>
                <?php else: ?>
                    <span class="muted">Not booked. You can book now or continue processing without it.</span>
                <?php endif; ?>
                <?php if (!$seminar || $seminar['status'] !== 'Attended'): ?>
                    <button type="button" class="btn btn-light btn-sm" id="bookNowBtn"
                            data-label="<?= $seminar ? 'Reschedule' : 'Book now' ?>"><?= icon('booking', 14) ?>
                        <span><?= $bookOpen ? 'Cancel booking' : ($seminar ? 'Reschedule' : 'Book now') ?></span></button>
                <?php endif; ?>
            </div>
            <div class="form-grid" id="bookFields" <?= $bookOpen ? '' : 'hidden' ?>>
                <div class="field">
                    <label for="seminar_date">Seminar date (Wednesdays and Fridays)</label>
                    <?= date_field('seminar_date', $old['seminar_date'], ['id' => 'seminar_date', 'weekdays' => '3,5', 'min' => 'today']) ?>
                </div>
                <div class="field">
                    <label for="contact_number">Contact number</label>
                    <input type="tel" id="contact_number" name="contact_number" maxlength="20"
                           value="<?= e($old['contact_number']) ?>" placeholder="For seminar reminders">
                </div>
            </div>
        </div>
    </div>

    <div class="form-actions">
        <a class="btn btn-light" href="<?= e($backUrl) ?>">Cancel</a>
        <button type="submit" class="btn btn-primary"><?= $app ? 'Save changes' : 'Save application' ?></button>
    </div>
</form>

<?php if ($app): ?>
<div class="two-col">
    <section class="card">
        <div class="card-head"><h2>Uploaded documents</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Type</th><th>File</th><th>Uploaded</th></tr></thead>
                <tbody>
                <?php if (!$docs): ?><tr><td colspan="3" class="empty">No documents uploaded yet.</td></tr><?php endif; ?>
                <?php foreach ($docs as $d): ?>
                    <tr>
                        <td><?= $d['doc_type'] === 'XRAY' ? 'X-ray' : 'Fecalysis' ?></td>
                        <td><a class="link" target="_blank" rel="noopener" href="encode_application.php?doc=<?= (int) $d['id'] ?>"><?= e($d['original_name']) ?></a></td>
                        <td><?= e(date('M j, Y', strtotime($d['uploaded_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h3>Recent activity</h3>
        <ul class="timeline">
            <?php foreach ($history as $h): ?>
                <li>
                    <span><?= e($h['action']) ?></span>
                    <small class="muted"><?= e(date('M j, g:i A', strtotime($h['logged_at']))) ?><?= $h['name'] ? ' &middot; ' . e($h['name']) : '' ?></small>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="card">
        <div class="card-head"><h2><?= $app['status'] === 'Processing' ? 'Release checklist' : 'Status' ?></h2></div>

        <?php if ($app['status'] === 'Processing'): ?>
            <ul class="checklist">
                <?php foreach ($reqStatus['missing'] as $m): ?><li class="bad"><?= e($m) ?></li><?php endforeach; ?>
                <?php if (!$reqStatus['missing']): ?><li class="ok">All required lab results are uploaded.</li><?php endif; ?>
                <?php foreach ($reqStatus['notes'] as $n): ?><li class="note"><?= e($n) ?></li><?php endforeach; ?>
            </ul>
            <form method="post" action="update_status.php">
                <?= csrf_field() ?>
                <input type="hidden" name="application_id" value="<?= (int) $app['id'] ?>">
                <input type="hidden" name="action" value="ready">
                <input type="hidden" name="return" value="releasing.php">
                <div class="field">
                    <label for="hc_number">Health card number</label>
                    <input type="text" id="hc_number" name="health_card_number" maxlength="30" required
                           placeholder="Enter the number printed on the applicant's card" <?= $reqStatus['missing'] ? 'disabled' : '' ?>>
                    <small class="hint">Once saved, the applicant moves to Releasing.</small>
                </div>
                <button type="submit" class="btn btn-primary" <?= $reqStatus['missing'] ? 'disabled' : '' ?>>Send to Releasing</button>
            </form>

        <?php elseif ($app['status'] === 'In Progress'): ?>
            <p>Health card <strong><?= e($app['HealthCard_Number']) ?></strong> is ready for pick-up.</p>
            <form method="post" action="update_status.php" class="inline-form" data-confirm="Mark this health card as claimed?">
                <?= csrf_field() ?>
                <input type="hidden" name="application_id" value="<?= (int) $app['id'] ?>">
                <input type="hidden" name="action" value="claim">
                <input type="hidden" name="return" value="releasing.php">
                <button type="submit" class="btn btn-primary">Mark claimed</button>
            </form>

        <?php elseif ($app['status'] === 'Claimed'): ?>
            <p>Claimed on <strong><?= e(date('F j, Y', strtotime($app['claimed_at']))) ?></strong>.</p>

        <?php else: /* Pending */ ?>
            <div class="reason-box"><strong>On hold:</strong> <?= e($app['pending_reason']) ?></div>
            <p class="muted">Colors: <?= color_chips($app['pending_colors'], $app['card_color']) ?></p>
            <form method="post" action="update_status.php" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="application_id" value="<?= (int) $app['id'] ?>">
                <input type="hidden" name="action" value="resume">
                <input type="hidden" name="return" value="encode_application.php?id=<?= (int) $app['id'] ?>">
                <button type="submit" class="btn btn-light">Resume application</button>
            </form>
        <?php endif; ?>

        <?php if ($app['status'] !== 'Pending'): ?>
            <hr class="divider">
            <p class="hint">Found a lab result that was not checked thoroughly, or a mistake that needs follow-up?</p>
            <button type="button" class="btn btn-danger-outline" data-open="#pendingModal">Mark for pending</button>
        <?php endif; ?>
    </section>
</div>

<?php if ($app['status'] !== 'Pending'): ?>
<div class="modal" id="pendingModal" hidden>
    <div class="modal-backdrop" data-close></div>
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="pendingTitle">
        <h2 id="pendingTitle">Mark for pending</h2>
        <p class="muted"><?= e($app['full_name']) ?> &middot; OR # <?= e($app['OR_Number']) ?></p>
        <form method="post" action="mark_pending.php">
            <?= csrf_field() ?>
            <input type="hidden" name="application_id" value="<?= (int) $app['id'] ?>">
            <input type="hidden" name="colors[]" value="<?= e($app['card_color']) ?>">
            <input type="hidden" name="return" value="encode_application.php?id=<?= (int) $app['id'] ?>">
            <div class="field">
                <label for="pend_reason">Reason of Pending</label>
                <textarea id="pend_reason" name="reason" rows="4" maxlength="1000" required
                          placeholder="Explain what is needed before this application can proceed"></textarea>
            </div>
            <div class="form-actions">
                <button type="button" class="btn btn-light" data-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Mark as pending</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/footer.php'; ?>
