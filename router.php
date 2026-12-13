<?php

// Router for php's built-in server (see the Dockerfile).
// I don't use `php artisan serve` in the container: it starts the server as a child process
// and only passes a fixed list of env vars to it, DB_CONNECTION and DB_URL are not on it.
// so migrate ran against postgres and the server against an empty sqlite file.
// serving in-process keeps one environment for both.
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// real files in public/ (favicon, robots.txt) are served directly
if ($uri !== '/' && file_exists(__DIR__.'/public'.$uri)) {
    return false;
}

require_once __DIR__.'/public/index.php';
