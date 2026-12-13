<?php
include 'connection.php';
/**
 * schedule_seminar.php - reschedules the Food Safety Seminar and records attendance (YELLOW cards).
 * The date MUST be a Wednesday or a Friday; this is enforced in save_seminar_booking()
 * (is_valid_seminar_date) (and by a CHECK constraint on SeminarBooking where the database supports it).
 *   schedule : book / reschedule (needs seminar_date + contact_number)
 *   attended : mark the applicant as having attended (on or after the seminar date)
 *   unattend : undo a mistaken "attended"
 */
require __DIR__ . '/config.php';
$user = require_login();
require_post();
csrf_verify();

$pdo    = db();
$id     = (int) ($_POST['application_id'] ?? 0);
$action = (string) ($_POST['action'] ?? 'schedule');
$return = safe_return((string) ($_POST['return'] ?? ''), 'booking.php');

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT card_color FROM Application WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $color = $stmt->fetchColumn();
    if ($color === false) {
        throw new DomainException('Application not found.');
    }
    if ($color !== 'YELLOW') {
        throw new DomainException('Only YELLOW card applicants take the Food Safety Seminar.');
    }

    $cur = $pdo->prepare('SELECT status, seminar_date, (seminar_date <= CURDATE()) AS date_reached FROM SeminarBooking WHERE application_id = ?');
    $cur->execute([$id]);
    $booking = $cur->fetch();

    if ($action === 'schedule') {
        $msg = save_seminar_booking(
            $pdo,
            $id,
            (string) ($_POST['seminar_date'] ?? ''),
            (string) ($_POST['contact_number'] ?? ''),
            (int) $user['id']
        );
    } elseif ($action === 'attended') {
        if (!$booking) {
            throw new DomainException('Book the seminar before marking attendance.');
        }
        if ((int) $booking['date_reached'] !== 1) {
            throw new DomainException('Attendance can only be recorded on or after the seminar date.');
        }
        $pdo->prepare("UPDATE SeminarBooking SET status = 'Attended' WHERE application_id = ?")->execute([$id]);
        log_action($id, 'Food Safety Seminar attended (' . $booking['seminar_date'] . ')');
        $msg = 'Seminar attendance recorded.';
    } elseif ($action === 'unattend') {
        if (!$booking || $booking['status'] !== 'Attended') {
            throw new DomainException('This applicant is not marked as attended.');
        }
        $pdo->prepare("UPDATE SeminarBooking SET status = 'Scheduled' WHERE application_id = ?")->execute([$id]);
        log_action($id, 'Seminar attendance undone (' . $booking['seminar_date'] . ')');
        $msg = 'Attendance undone.';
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
    error_log('schedule_seminar: ' . $ex->getMessage());
    flash_set('error', 'The booking could not be saved. Please try again.');
}
redirect($return);
