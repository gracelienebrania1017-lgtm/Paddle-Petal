<?php
session_start();

// Keep the browser from reopening a cached page with old account controls.
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

$_SESSION = array();

// Expire the browser's session cookie as well as clearing server-side session data.
if (ini_get("session.use_cookies")) {
    $cookieParameters = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        time() - 42000,
        $cookieParameters["path"],
        $cookieParameters["domain"],
        $cookieParameters["secure"],
        $cookieParameters["httponly"]
    );
}

session_destroy();

header("Location: main.html");
exit;
?>