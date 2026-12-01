<?php
// Starts the session and provides the CSRF helpers used by every page

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

function csrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function isValidCsrfToken($token) {
    return is_string($token) && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

// Log a user in with a new session ID and a new CSRF token
function logInUser($id, $username, $email) {
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);
    $_SESSION['user_id'] = $id;
    $_SESSION['username'] = $username;
    $_SESSION['email'] = $email;
}
