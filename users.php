<?php
include 'connection.php';
/**
 * users.php - "Manage Accounts" (Admin only).
 *  - approve / reject account requests made from login.php
 *  - delete an account with a recorded reason (staff left, wrong information, ...)
 */
require __DIR__ . '/config.php';
$user = require_login();

if ($user['role'] !== 'Admin') {
    http_response_code(403);
    exit('Only administrators can manage accounts.');
}

$pdo = db();
const DELETE_REASONS = [
    'left'      => 'Staff no longer works at the office',
    'wrong'     => 'Wrong information',
    'duplicate' => 'Duplicate account',
    'other'     => 'Other',
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();
    $id     = (int) ($_POST['user_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT id, name, email, role, is_verified FROM Users WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $target = $stmt->fetch();

        if (!$target) {
            throw new DomainException('That account no longer exists.');
        }
        if ($id === (int) $user['id']) {
            throw new DomainException('You cannot change or delete your own account here.');
        }

        if ($action === 'approve' || $action === 'reject') {
            if ((int) $target['is_verified'] === 1) {
                throw new DomainException('That request is no longer pending.');
            }
            if ($action === 'approve') {
                $role = ($_POST['role'] ?? 'Staff') === 'Admin' ? 'Admin' : 'Staff';
                $pdo->prepare('UPDATE Users SET is_verified = 1, role = ? WHERE id = ?')->execute([$role, $id]);
                $msg = $target['name'] . ' was approved as ' . $role . '.';
            } else {
                $pdo->prepare('DELETE FROM Users WHERE id = ? AND is_verified = 0')->execute([$id]);
                $msg = 'The request from ' . $target['name'] . ' was rejected.';
            }
        } elseif ($action === 'delete') {
            $key  = (string) ($_POST['reason'] ?? '');
            $note = trim((string) ($_POST['note'] ?? ''));
            if (!isset(DELETE_REASONS[$key])) {
                throw new DomainException('Choose a reason for deleting this account.');
            }
            if ($key === 'other' && mb_strlen($note) < 3) {
                throw new DomainException('Please describe the reason for deleting this account.');
            }
            if (mb_strlen($note) > 150) {
                throw new DomainException('Keep the note to 150 characters or fewer.');
            }
            if ($target['role'] === 'Admin' && (int) $target['is_verified'] === 1) {
                $admins = (int) $pdo->query("SELECT COUNT(*) FROM Users WHERE role = 'Admin' AND is_verified = 1 FOR UPDATE")->fetchColumn();
                if ($admins <= 1) {
                    throw new DomainException('You cannot delete the last remaining administrator.');
                }
            }
            $reason = DELETE_REASONS[$key] . ($note !== '' && $key !== 'other' ? ': ' . $note : '') . ($key === 'other' ? ': ' . $note : '');
            $pdo->prepare(
                'INSERT INTO AccountLog (user_name, user_email, user_role, reason, deleted_by, deleted_at)
                 VALUES (?, ?, ?, ?, ?, NOW())'
            )->execute([$target['name'], $target['email'], $target['role'], mb_substr($reason, 0, 255), $user['id']]);
            // Without foreign keys (common on free hosts) the database no longer clears references to the
            // deleted user, so do it here. With foreign keys this is a harmless repeat of ON DELETE SET NULL.
            foreach ([['Application', 'encoded_by'], ['UploadedDocument', 'uploaded_by'], ['SeminarBooking', 'scheduled_by'],
                      ['TrackingLog', 'performed_by']] as [$table, $col]) {
                $pdo->prepare("UPDATE $table SET $col = NULL WHERE $col = ?")->execute([$id]);
            }
            $pdo->prepare('DELETE FROM Users WHERE id = ?')->execute([$id]);
            $msg = 'The account of ' . $target['name'] . ' was deleted.';
        } else {
            throw new DomainException('Unknown action.');
        }
        $pdo->commit();
        flash_set('success', $msg);
    } catch (DomainException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash_set('error', $ex->getMessage());
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('users.php: ' . $ex->getMessage());
        flash_set('error', 'The change could not be saved. Please try again.');
    }
    redirect('users.php');
}

$pending = $pdo->query(
    'SELECT id, name, username, email, created_at FROM Users WHERE is_verified = 0 ORDER BY created_at ASC'
)->fetchAll();
$active = $pdo->query(
    'SELECT id, name, username, email, role, last_login_at FROM Users WHERE is_verified = 1 ORDER BY name'
)->fetchAll();
$deleted = $pdo->query(
    'SELECT l.user_name, l.user_email, l.user_role, l.reason, l.deleted_at, u.name AS by_name
       FROM AccountLog l LEFT JOIN Users u ON u.id = l.deleted_by
      ORDER BY l.deleted_at DESC, l.id DESC LIMIT 10'
)->fetchAll();

$pageTitle = 'Manage Accounts';
$activeNav = 'users';
require __DIR__ . '/header.php';
?>
<div class="page-head">
    <div><h1>Manage Accounts</h1></div>
</div>

<section class="card">
    <div class="card-head"><h2>Pending requests (<?= count($pending) ?>)</h2></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Requested</th><th>Action</th></tr></thead>
            <tbody>
            <?php if (!$pending): ?><tr><td colspan="5" class="empty">No pending account requests.</td></tr><?php endif; ?>
            <?php foreach ($pending as $p): ?>
                <tr>
                    <td><?= e($p['name']) ?></td>
                    <td><?= e($p['username']) ?></td>
                    <td><?= e($p['email']) ?></td>
                    <td><?= e(date('M j, Y g:i A', strtotime($p['created_at']))) ?></td>
                    <td class="actions">
                        <form method="post" class="inline-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= (int) $p['id'] ?>">
                            <input type="hidden" name="action" value="approve">
                            <select name="role" class="select-inline" aria-label="Role">
                                <option>Staff</option><option>Admin</option>
                            </select>
                            <button type="submit" class="btn btn-primary btn-sm">Approve</button>
                        </form>
                        <form method="post" class="inline-form" data-confirm="Reject and delete this request?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= (int) $p['id'] ?>">
                            <input type="hidden" name="action" value="reject">
                            <button type="submit" class="btn btn-light btn-sm">Reject</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <div class="card-head"><h2>Active accounts</h2></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Last login</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($active as $a): ?>
                <tr>
                    <td><?= e($a['name']) ?><?= (int) $a['id'] === (int) $user['id'] ? ' <span class="muted">(you)</span>' : '' ?></td>
                    <td><?= e($a['username']) ?></td>
                    <td><?= e($a['email']) ?></td>
                    <td><?= e($a['role']) ?></td>
                    <td><?= $a['last_login_at'] ? e(date('M j, Y g:i A', strtotime($a['last_login_at']))) : '<span class="muted">Never</span>' ?></td>
                    <td>
                        <?php if ((int) $a['id'] === (int) $user['id']): ?>
                            <span class="muted">&mdash;</span>
                        <?php else: ?>
                            <button type="button" class="btn btn-light btn-sm btn-danger-text" data-open="#del-<?= (int) $a['id'] ?>">Delete</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($deleted): ?>
<section class="card">
    <div class="card-head"><h2>Recently deleted accounts</h2></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Deleted</th><th>Name</th><th>Email</th><th>Role</th><th>Reason</th><th>Deleted by</th></tr></thead>
            <tbody>
            <?php foreach ($deleted as $d): ?>
                <tr>
                    <td><?= e(date('M j, Y g:i A', strtotime($d['deleted_at']))) ?></td>
                    <td><?= e($d['user_name']) ?></td>
                    <td><?= e($d['user_email']) ?></td>
                    <td><?= e($d['user_role']) ?></td>
                    <td class="wrap"><?= e($d['reason']) ?></td>
                    <td><?= $d['by_name'] !== null ? e($d['by_name']) : '<span class="muted">&mdash;</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php foreach ($active as $a): if ((int) $a['id'] === (int) $user['id']) { continue; } ?>
<div class="modal" id="del-<?= (int) $a['id'] ?>" hidden>
    <div class="modal-backdrop" data-close></div>
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="delTitle<?= (int) $a['id'] ?>">
        <h2 id="delTitle<?= (int) $a['id'] ?>">Delete account</h2>
        <p class="muted">You are about to delete the account of <strong><?= e($a['name']) ?></strong> (<?= e($a['email']) ?>). This cannot be undone.</p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" value="<?= (int) $a['id'] ?>">
            <input type="hidden" name="action" value="delete">
            <div class="field">
                <label for="reason<?= (int) $a['id'] ?>">Reason</label>
                <select id="reason<?= (int) $a['id'] ?>" name="reason" required>
                    <option value="">Select a reason</option>
                    <?php foreach (DELETE_REASONS as $k => $label): ?>
                        <option value="<?= e($k) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="note<?= (int) $a['id'] ?>">Note <span class="muted">(required for "Other")</span></label>
                <input type="text" id="note<?= (int) $a['id'] ?>" name="note" maxlength="150" placeholder="Optional details">
            </div>
            <div class="form-actions">
                <button type="button" class="btn btn-light" data-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Delete account</button>
            </div>
        </form>
    </div>
</div>
<?php endforeach; ?>
<?php require __DIR__ . '/footer.php'; ?>
