<?php
/**
 * Security helpers: output escaping, input reading, HTTP headers,
 * admin access control and CSRF protection.
 */

/**
 * Escape a value for HTML text or a quoted HTML attribute.
 *
 * double_encode is off because earlier versions stored values already
 * HTML-encoded in the database.  This keeps them readable and stays safe.
 */
function h($value) : string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false);
}

/** Encode a value as a literal that is safe inside an inline <script> block. */
function js($value) : string {
    return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
}

/** Read a scalar value from a request array.  Arrays and missing keys give $default. */
function input_string(array $source, string $key, string $default="") : string {
    return isset($source[$key]) && is_string($source[$key]) ? $source[$key] : $default;
}

/** Validate a strictly positive integer ID.  Returns null when invalid. */
function positive_int($value) : ?int {
    if (!is_string($value) && !is_int($value)) return null;
    if (!ctype_digit((string) $value)) return null;
    $int = filter_var(ltrim((string) $value, "0"), FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
    return $int === false ? null : $int;
}

function send_security_headers() : void {
    if (PHP_SAPI === "cli" || headers_sent()) return;
    header_remove("X-Powered-By");
    header("X-Content-Type-Options: nosniff");
    header("X-Frame-Options: DENY");
    header("Referrer-Policy: same-origin");
    // default-src 'self' makes the browser refuse any resource from another site.
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
        . "frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'");
}

function deny_request(int $status, string $message) : never {
    http_response_code($status);
    header("Content-Type: text/plain; charset=utf-8");
    print $message;
    exit;
}

/**
 * Allow only command line execution.  Used by the cron collection scripts.
 */
function require_cli() : void {
    if (PHP_SAPI !== "cli") {
        deny_request(403, "This script can only be run from the command line (cron).");
    }
}

/**
 * Guard for every admin page.
 *
 * Fails closed: the web server must have authenticated the user (REMOTE_USER),
 * unless $admin_auth_required is explicitly set to false in config.php.
 * $admin_users (optional array) further restricts which users are admins.
 * Every POST request must also carry a valid CSRF token.
 */
function require_admin() : void {
    global $admin_auth_required, $admin_users; // from config.php

    if (($admin_auth_required ?? true) !== false) {
        $user = $_SERVER['REMOTE_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? "";
        if ($user === "") {
            deny_request(403, "Admin pages require web server authentication.  See README.md, section \"Securing the admin pages\".");
        }

        if (!empty($admin_users) && !in_array($user, (array) $admin_users, true)) {
            deny_request(403, "This account is not allowed to use the admin pages.");
        }
    }

    // Start the session before any output is sent.
    $token = csrf_token();

    if (($_SERVER['REQUEST_METHOD'] ?? "GET") === "POST") {
        $sent = input_string($_POST, 'csrf_token', input_string($_SERVER, 'HTTP_X_CSRF_TOKEN'));
        if (!hash_equals($token, $sent)) {
            deny_request(403, "Invalid or expired security token.  Reload the page and try again.");
        }
    }
}

/** Get (and create on first use) the CSRF token of the current session. */
function csrf_token() : string {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start(array(
            'name'             => "phplw_session",
            'cookie_httponly'  => true,
            'cookie_samesite'  => "Strict",
            'cookie_secure'    => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== "off",
            'use_strict_mode'  => true,
            'use_only_cookies' => true
        ));
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/** Hidden input to be placed inside every admin form. */
function csrf_field() : string {
    return "<input type='hidden' name='csrf_token' value='" . h(csrf_token()) . "'>";
}
