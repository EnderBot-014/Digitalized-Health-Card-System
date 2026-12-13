<?php
include 'connection.php';
/**
 * mark_pending.php - puts an application on hold with a recorded reason.
 * Used by the "New Pending" form (several card colors may be chosen) and by the
 * "Mark for pending" button inside the Processing / Releasing edit screen.
 */
require __DIR__ . '/config.php';
$user = require_login();
require_post();
csrf_verify();

$id     = (int) ($_POST['application_id'] ?? 0);
$reason = trim((string) ($_POST['reason'] ?? ''));
$return = safe_return((string) ($_POST['return'] ?? ''), 'pending.php');
$colorsIn = $_POST['colors'] ?? [];
$colors   = parse_colors(is_array($colorsIn) ? implode(',', $colorsIn) : (string) $colorsIn);

if ($id <= 0) {
    flash_set('error', 'Search for an application first.');
    redirect('pending.php');
}
if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
    flash_set('error', 'Enter a reason (5-1000 characters).');
    redirect($return);
}

$pdo = db();
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT status, OR_Number, card_color FROM Application WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $app = $stmt->fetch();

    if (!$app) {
        throw new DomainException('Application not found.');
    }
    if (!in_array($app['status'], ['Processing', 'In Progress', 'Claimed'], true)) {
        throw new DomainException('This application is already on hold.');
    }
    if (!$colors) {
        $colors = [$app['card_color']];
    }

    $pdo->prepare(
        "UPDATE Application
            SET status = 'Pending', status_before_pending = ?, pending_reason = ?, pending_colors = ?, pending_at = NOW()
          WHERE id = ?"
    )->execute([$app['status'], $reason, implode(',', $colors), $id]);
    log_status_change($id, (string) $app['status'], 'Pending');
    log_action($id, 'Reason for pending: ' . mb_substr($reason, 0, 200));
    $pdo->commit();

    flash_set('success', 'Application ' . $app['OR_Number'] . ' marked as pending.');
    redirect('pending.php');
} catch (DomainException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash_set('error', $ex->getMessage());
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('mark_pending: ' . $ex->getMessage());
    flash_set('error', 'The application could not be marked as pending.');
}
redirect($return);
