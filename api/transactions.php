<?php
require_once __DIR__ . '/../includes/api.php';

$action = startApi(['get_transactions', 'get_categories', 'summary']);
$user_id = $_SESSION['user_id'];

// Connect to database
require_once __DIR__ . '/../config/database.php';

// Get all transactions
if ($action === 'get_transactions') {
    $sql = "SELECT t.*, COALESCE(c.name, 'General') as category_name
            FROM transactions t
            LEFT JOIN categories c ON t.category_id = c.id
            WHERE t.user_id = ?
            ORDER BY t.date DESC, t.id DESC";

    $stmt = $con->prepare($sql);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    sendResponse($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
}

// Get categories
elseif ($action === 'get_categories') {
    $result = $con->query("SELECT * FROM categories ORDER BY name");
    sendResponse($result->fetch_all(MYSQLI_ASSOC));
}

// Add new transaction
elseif ($action === 'add_transaction') {
    $type = requireChoice('type', 'Type', ['income', 'expense']);
    $amount = requireAmount('amount', 'Amount');
    $description = requireText('description', 'Description');
    $date = requireDate('date', 'Date');

    // Category is optional; without one the transaction is shown as "General"
    $category_id = null;
    if (postText('category_id') !== '') {
        $category_id = requireId('category_id', 'category');
        $stmt = $con->prepare("SELECT id FROM categories WHERE id = ?");
        $stmt->bind_param('i', $category_id);
        $stmt->execute();
        if (!$stmt->get_result()->fetch_assoc()) {
            sendResponse(['error' => 'Category not found'], 400);
        }
    }

    $sql = "INSERT INTO transactions (user_id, type, amount, description, category_id, date)
            VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $con->prepare($sql);
    $stmt->bind_param('isssis', $user_id, $type, $amount, $description, $category_id, $date);
    $stmt->execute();
    sendResponse(['success' => true, 'id' => $stmt->insert_id]);
}

// Get summary: income and expenses are for this month, the balance is all-time
elseif ($action === 'summary') {
    $sql = "SELECT
                COALESCE(SUM(CASE WHEN type = 'income' AND in_month THEN amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' AND in_month THEN amount ELSE 0 END), 0) AS total_expenses,
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END), 0) AS net_income
            FROM (
                SELECT type, amount,
                       (YEAR(date) = YEAR(CURDATE()) AND MONTH(date) = MONTH(CURDATE())) AS in_month
                FROM transactions
                WHERE user_id = ?
            ) AS t";

    $stmt = $con->prepare($sql);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    sendResponse($stmt->get_result()->fetch_assoc());
}

// Delete transaction
elseif ($action === 'delete_transaction') {
    $transaction_id = requireId('id', 'transaction');

    $stmt = $con->prepare("DELETE FROM transactions WHERE id = ? AND user_id = ?");
    $stmt->bind_param('ii', $transaction_id, $user_id);
    $stmt->execute();

    if ($stmt->affected_rows === 0) {
        sendResponse(['error' => 'Transaction not found'], 404);
    }
    sendResponse(['success' => true, 'deleted_id' => $transaction_id]);
}

// Invalid action
else {
    sendResponse(['error' => 'Invalid action'], 400);
}
