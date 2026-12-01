<?php
// Shared setup and input checks for the files in api/

ini_set('display_errors', '0');
require_once __DIR__ . '/session.php';

function sendResponse($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Log unexpected errors, but never show their details to the user
set_exception_handler(function ($e) {
    error_log('API error: ' . $e);
    sendResponse(['error' => 'Something went wrong. Please try again.'], 500);
});

// Check login, and require POST + a CSRF token for anything that changes data.
// Returns the requested action.
function startApi(array $readActions) {
    if (!isset($_SESSION['user_id'])) {
        sendResponse(['error' => 'Please log in first'], 401);
    }

    $action = $_GET['action'] ?? $_POST['action'] ?? '';

    if (!in_array($action, $readActions, true)) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Allow: POST');
            sendResponse(['error' => 'This action requires a POST request'], 405);
        }
        if (!isValidCsrfToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
            sendResponse(['error' => 'Your session has changed. Please refresh the page and try again.'], 403);
        }
    }

    return $action;
}

function postText($field) {
    $value = $_POST[$field] ?? '';
    return is_string($value) ? trim($value) : '';
}

function queryText($field) {
    $value = $_GET[$field] ?? '';
    return is_string($value) ? trim($value) : '';
}

function requireText($field, $label) {
    $value = postText($field);
    if (!preg_match('/^.{1,255}$/us', $value)) {
        sendResponse(['error' => "$label is required and must be at most 255 characters"], 400);
    }
    return $value;
}

// Amounts must fit the DECIMAL(10, 2) database columns
function requireAmount($field, $label) {
    $value = postText($field);
    $isValid = preg_match('/^(\d{1,8}(\.\d{1,2})?|\.\d{1,2})$/D', $value);
    if (!$isValid || (float)$value <= 0) {
        sendResponse(['error' => "$label must be greater than zero, below 100 million, with at most 2 decimal places"], 400);
    }
    return $value;
}

function isValidDate($value) {
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m)
        && (int)$m[1] >= 1000
        && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

function requireDate($field, $label) {
    $value = postText($field);
    if (!isValidDate($value)) {
        sendResponse(['error' => "$label must be a valid date"], 400);
    }
    return $value;
}

function requireChoice($field, $label, array $choices) {
    $value = postText($field);
    if (!in_array($value, $choices, true)) {
        sendResponse(['error' => "$label must be one of: " . implode(', ', $choices)], 400);
    }
    return $value;
}

function isValidId($value) {
    return preg_match('/^\d{1,10}$/D', $value) && (int)$value > 0;
}

function requireId($field, $label) {
    $value = postText($field);
    if (!isValidId($value)) {
        sendResponse(['error' => "Valid $label ID is required"], 400);
    }
    return (int)$value;
}

// An optional category: empty means "no category" (null).
// If given, it must exist and be an income or expense category to match $type.
function optionalCategory($con, $field, $type) {
    if (postText($field) === '') {
        return null;
    }
    $categoryId = requireId($field, 'category');
    $stmt = $con->prepare('SELECT type FROM categories WHERE id = ?');
    $stmt->bind_param('i', $categoryId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        sendResponse(['error' => 'Category not found'], 400);
    }
    if ($row['type'] !== $type) {
        sendResponse(['error' => "That category is for $row[type], not $type"], 400);
    }
    return $categoryId;
}
