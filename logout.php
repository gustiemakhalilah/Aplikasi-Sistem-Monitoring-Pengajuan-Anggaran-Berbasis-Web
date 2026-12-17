<?php
require_once __DIR__ . '/functions.php';

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $parameter = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $parameter['path'],
        $parameter['domain'],
        $parameter['secure'],
        $parameter['httponly']
    );
}

session_destroy();
redirect('login.php');
