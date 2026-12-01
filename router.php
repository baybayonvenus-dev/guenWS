<?php
// Router for PHP's built-in web server, used by start.bat. Apache ignores this file and uses the .htaccess files.
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Same rules as the .htaccess files: internal folders and dotfiles are never served.
if (preg_match('#^/(includes|database|tests|docs|config|storage)(/|$)#i', $path) || preg_match('#/\.#', $path) || basename($path) === 'router.php') {
    http_response_code(403);
    exit('Forbidden');
}
// Uploads: only our random-named images, never scripts.
if (preg_match('#^/uploads/#i', $path) && !preg_match('#^/uploads/(units|gallery)/[a-f0-9]{32}\.(jpg|png|webp)$#i', $path)) {
    http_response_code(403);
    exit('Forbidden');
}
return false; // let the built-in server serve the file or run the PHP page
