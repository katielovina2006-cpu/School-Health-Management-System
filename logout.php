<?php
session_start();

// ── Destroy everything in the session ──
$_SESSION = [];

// ── Delete the session cookie from the browser ──
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), '', time() - 42000,
        $params["path"],   $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// ── Destroy the session on the server ──
session_destroy();

// ── Send no-cache headers so the browser never stores dashboard pages ──
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 01 Jan 2000 00:00:00 GMT");

// ── Redirect to login ──
header("Location: login.php");
exit();