<?php
include 'connection.php';
/**
 * update_status.php - moves an application through its lifecycle.
 *   ready : Processing  -> In Progress  (lab results uploaded + health card number typed in by staff)
 *   claim : In Progress -> Claimed      (claimed date is recorded)
 *   resume: Pending     -> previous status
 * Each status change is written to TrackingLog by log_status_change() (no database trigger needed).
 */
require __DIR__ . '/config.php';
$user = require_login();
require_post();
csrf_verify();

$pdo    = db();
$id     = (int) ($_POST['application_id'] ?? 0);
$action = (string) ($_POST['action'] ?? '');
$return = safe_return((string) ($_POST['return'] ?? ''), 'releasing.php');

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT * FROM Application WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $app = $stmt->fetch();
    if (!$app) {
        throw new DomainException('Application not found.');
    }

    switch ($action) {
        case 'ready':
            if ($app['status'] !== 'Processing') {
                throw new DomainException('Only applications in Processing can be sent to Releasing.');
            }
            $check = requirement_status($id);
            if ($check['missing']) {
                throw new DomainException('Cannot release yet: ' . implode('; ', $check['missing']) . '.');
            }
            $number = trim((string) ($_POST['health_card_number'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9\-\/ ]{3,30}$/', $number)) {
                throw new DomainException('Enter the health card number (3-30 characters: letters, numbers, spaces, - or /).');
            }
            $dup = $pdo->prepare('SELECT COUNT(*) FROM Application WHERE HealthCard_Number = ? AND id <> ?');
            $dup->execute([$number, $id]);
            if ((int) $dup->fetchColumn() > 0) {
                throw new DomainException('That health card number is already assigned to another applicant.');
            }
            $pdo->prepare("UPDATE Application SET status = 'In Progress', HealthCard_Number = ? WHERE id = ?")
                ->execute([$number, $id]);
            log_status_change($id, 'Processing', 'In Progress');
            $msg = "Sent to Releasing with health card number $number.";
            break;

        case 'claim':
            if ($app['status'] !== 'In Progress') {
                throw new DomainException('Only cards that are In Progress can be marked as claimed.');
            }
            $pdo->prepare("UPDATE Application SET status = 'Claimed', claimed_at = NOW() WHERE id = ?")->execute([$id]);
            log_status_change($id, 'In Progress', 'Claimed');
            $msg = 'Health card marked as claimed.';
            break;

        case 'resume':
            if ($app['status'] !== 'Pending') {
                throw new DomainException('This application is not on hold.');
            }
            $back = $app['status_before_pending'] ?: 'Processing';
            $pdo->prepare(
                'UPDATE Application SET status = ?, status_before_pending = NULL, pending_reason = NULL,
                        pending_colors = NULL, pending_at = NULL WHERE id = ?'
            )->execute([$back, $id]);
            log_status_change($id, 'Pending', $back);
            $msg = "Application resumed ($back).";
            break;

        default:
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
    error_log('update_status: ' . $ex->getMessage());
    flash_set('error', 'The status could not be updated. Please try again.');
}
redirect($return);
