<?php
// Router for PHP's built-in server, which ignores .htaccess. Keep the rules in step with .htaccess.
// Usage: php -S localhost:8000 -t <folder containing smart_serve> tools/router.php
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);

if (preg_match('~[^\x20-\x7e]|[#\~:]|[. ](/|$)|/\.|/(database|tools|includes)(/|$)|\.(sql|md|txt|log|ini|bak)(/|$)~i', $path)) {
    http_response_code(404);
    exit('Not found');
}
return false; // let the server handle the request normally
