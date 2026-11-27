<?php
/**
 * Test-only: throws an uncaught exception through the real ErrorHandler, to
 * check that it sends a Telegram error alert (to the fake API) and groups
 * repeats. Usage: php boom.php "<message>"
 */
define('ROOT_PATH',    dirname(__DIR__, 2));
define('PRIVATE_PATH', ROOT_PATH . '/private');
define('APP_BASE',     '');
$_SERVER['HTTP_HOST']   = 'cli';
$_SERVER['REQUEST_URI'] = '/teacher/boom-test';

require PRIVATE_PATH . '/config/app.php';
require PRIVATE_PATH . '/src/Helpers/Session.php';
require PRIVATE_PATH . '/src/Helpers/Telegram.php';
require PRIVATE_PATH . '/src/Helpers/ErrorHandler.php';
ini_set('log_errors', '0');          // keep the test output clean
ErrorHandler::register();

throw new RuntimeException($argv[1] ?? 'Boom test');
