<?php
include 'connection.php';
/** index.php - public entry point; routes to the dashboard or the login page. */
require __DIR__ . '/config.php';

redirect(current_user() !== null ? 'dashboard.php' : 'login.php');
