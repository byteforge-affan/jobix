<?php
define('DB_HOST', 'localhost');
define('DB_NAME', 'hirehub');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

define('BASE_URL', 'http://localhost/jobix');
define('BASE_PATH', dirname(__DIR__));
define('UPLOAD_PATH', BASE_PATH . '/public/uploads/');
define('UPLOAD_URL', BASE_URL . '/public/uploads/');
define('RESUME_STORAGE_PATH', 'C:/xampp/data/jobix/resumes/');

define('APP_NAME', 'HireHub');
define('APP_VERSION', '1.0.0');
// Demo login panel: off by default. To enable on a local machine only, create
// config/config.local.php (git-ignored) containing: <?php define('SHOW_DEMO_LOGINS', true);
if (is_file(__DIR__ . '/config.local.php')) require __DIR__ . '/config.local.php';
if (!defined('SHOW_DEMO_LOGINS')) define('SHOW_DEMO_LOGINS', false);