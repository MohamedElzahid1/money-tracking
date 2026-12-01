<?php
// Logging out needs a POST with the CSRF token, so another website
// can't log you out just by linking to this page
require_once '../includes/session.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isValidCsrfToken($_POST['csrf_token'] ?? '')) {
    logOutUser();
    header('Location: login.php');
    exit();
}

header('Location: ../index.php');
exit();
