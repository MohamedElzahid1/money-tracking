<?php
require_once __DIR__ . '/../includes/api.php';

// Categories are shared by all users, so this API only lets users read them
$action = startApi(['get_categories']);

require_once __DIR__ . '/../config/database.php';

if ($action === 'get_categories') {
    $result = $con->query('SELECT id, name, type FROM categories ORDER BY type, name');
    sendResponse($result->fetch_all(MYSQLI_ASSOC));
}

sendResponse(['error' => 'Invalid action'], 400);
