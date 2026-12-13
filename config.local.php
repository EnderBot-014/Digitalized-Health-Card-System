<?php
// ---- Database -------------------------------------------------------------
define('DB_HOST', 'sql112.ezyro.com');   // NOT "localhost" on most free hosts
define('DB_NAME', 'ezyro_43658137_healthcard');                      // full name, with the account prefix
define('DB_USER', 'ezyro_43658137');                                 // full user name, with the prefix
define('DB_PASS', '7e0e60708b5');

// ---- OTP e-mails ----------------------------------------------------------
// Option A (try first): Gmail over SMTP port 587. Needs a Google "App password" (2-step verification on).
define('MAIL_DRIVER', 'smtp');
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_SECURE', 'tls');
define('MAIL_USER', 'djoncrisczar@gmail.com');
define('MAIL_PASS', 'zmvn gyvv bcpt khop');
define('MAIL_FROM', 'no-reply@cityhealth.gov');      // Gmail only sends as the signed-in address

// Option B (if the host blocks SMTP): Brevo over HTTPS. Comment out Option A and use:
// define('MAIL_DRIVER', 'brevo');
// define('MAIL_API_KEY', 'xkeysib-...');             // Brevo > SMTP & API > API keys
// define('MAIL_FROM', 'sender-you-verified-in-brevo@example.com');

// ---- Hosting check page ---------------------------------------------------
// Set a long random key, open  setup.php?key=THAT-KEY  once to test the database, e-mail and PDF,
// then DELETE setup.php from the server (or empty this key).
define('SETUP_KEY', 'abc123xyz789');

// Temporary emergency switch: shows the login code on screen when e-mail cannot be sent.
// Turn it on only to get in the first time, and set it back to false straight away.
define('APP_DEBUG', false);