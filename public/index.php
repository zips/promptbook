<?php

declare(strict_types=1);

// With PHP's built-in server, let it serve the CSS and JavaScript files itself.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($file) && $file !== __FILE__) {
        return false;
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_name('promptbook');
session_start();

$password = getenv('PROMPTBOOK_PASSWORD');
$app = new Promptbook\App(promptbook_library(), is_string($password) ? $password : '');
$app->handle(Promptbook\Request::fromGlobals(), $_SESSION)->send();
