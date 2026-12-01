<?php
declare(strict_types=1);

// Vercel entry point: vercel.json sends every /admin/*.php and /html/*.php request here, and this file runs
// that page, the way Apache or start.bat's router.php do locally. No other folder can be reached through it.
ini_set('display_errors', '0'); // errors go to the Vercel logs, never into the page
ini_set('log_errors', '1');
ini_set('error_log', 'php://stderr');
error_reporting(E_ALL & ~E_DEPRECATED);

$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if ($path === '/admin/') {
    $path = '/admin/index.php';
}
$file = dirname(__DIR__) . $path;
if (!preg_match('#^/(admin|html)/[a-z0-9-]+\.php$#', $path) || !is_file($file)) {
    http_response_code(404);
    exit('Not found');
}
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $path;
$_SERVER['SCRIPT_FILENAME'] = $file;
chdir(dirname($file));
require $file;
