<?php
// includes/security_headers.php

// 1. Clickjacking Protection (Site ko koi iframe mein nahi khol sakta)
header("X-Frame-Options: SAMEORIGIN");

// 2. XSS Protection (Browser ka filter on)
header("X-XSS-Protection: 0");
header("Content-Security-Policy: base-uri 'self'; object-src 'none'; frame-ancestors 'self'");
header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
header("Cache-Control: private, no-store");
if (session_status()===PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
}

// 3. MIME Type Sniffing Block
header("X-Content-Type-Options: nosniff");

// 4. Referrer Policy (User data leak na ho)
header("Referrer-Policy: strict-origin-when-cross-origin");

// 5. Secure Cookies (CRITICAL FIX: Sirf tab set karein agar Session start NAHI hua ho)
if (session_status() === PHP_SESSION_NONE) {
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
        ini_set('session.cookie_secure', 1);
        ini_set('session.cookie_httponly', 1);
        ini_set('session.use_only_cookies', 1);
        ini_set('session.cookie_samesite', 'Lax');
    } else {
        // Localhost ke liye sirf HTTPOnly
        ini_set('session.cookie_httponly', 1);
        ini_set('session.cookie_samesite', 'Lax');
    }
}
?>