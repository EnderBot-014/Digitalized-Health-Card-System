<?php
include 'connection.php';
/**
 * register.php - handles "Create account" from login.php.
 * New accounts are Staff and INACTIVE (is_verified = 0) until an administrator approves them.
 */
require __DIR__ . '/config.php';
require_post();
csrf_verify();

$name     = trim((string) ($_POST['name'] ?? ''));
$username = trim((string) ($_POST['username'] ?? ''));
$email    = strtolower(trim((string) ($_POST['email'] ?? '')));
$password = (string) ($_POST['password'] ?? '');
$confirm  = (string) ($_POST['password_confirm'] ?? '');

$_SESSION['reg_old'] = ['name' => $name, 'username' => $username, 'email' => $email];

$errors = [];
if ($name === '' || mb_strlen($name) > 100) {
    $errors[] = 'Enter your full name (up to 100 characters).';
}
if (!preg_match('/^[A-Za-z0-9._\-]{3,50}$/', $username)) {
    $errors[] = 'Username must be 3-50 characters: letters, numbers, dot, underscore or dash.';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
    $errors[] = 'Enter a valid email address.';
}
if (mb_strlen($password) < MIN_PASSWORD_LENGTH) {
    $errors[] = 'Password must be at least ' . MIN_PASSWORD_LENGTH . ' characters.';
}
if ($password !== $confirm) {
    $errors[] = 'The passwords do not match.';
}

if ($errors) {
    flash_set('error', implode(' ', $errors));
    redirect('login.php?register=1');
}

try {
    db()->prepare(
        "INSERT INTO Users (username, name, email, role, password_hash, is_verified)
         VALUES (?, ?, ?, 'Staff', ?, 0)"
    )->execute([$username, $name, $email, password_hash($password, PASSWORD_DEFAULT)]);
} catch (PDOException $ex) {
    if ($ex->getCode() === '23000') {
        flash_set('error', 'That username or email is already registered.');
    } else {
        error_log('register: ' . $ex->getMessage());
        flash_set('error', 'The account could not be created. Please try again.');
    }
    redirect('login.php?register=1');
}

unset($_SESSION['reg_old']);
flash_set('success', 'Account request submitted. An administrator must activate it before you can sign in.');
redirect('login.php');
