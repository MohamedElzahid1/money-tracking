<?php
require_once __DIR__ . '/../includes/api.php';

$action = startApi([]);
$user_id = $_SESSION['user_id'];

require_once __DIR__ . '/../config/database.php';

if ($action === 'update_currency') {
    $currency = requireChoice('currency', 'Currency', CURRENCIES);

    $stmt = $con->prepare('UPDATE users SET currency = ? WHERE id = ?');
    $stmt->bind_param('si', $currency, $user_id);
    $stmt->execute();

    $_SESSION['currency'] = $currency;
    sendResponse(['success' => true, 'currency' => $currency]);
}

sendResponse(['error' => 'Invalid action'], 400);
