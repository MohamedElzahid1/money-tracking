<?php
require_once __DIR__ . '/../includes/api.php';

$action = startApi(['get_budgets']);
$userId = $_SESSION['user_id'];

require_once __DIR__ . '/../config/database.php';

// Handle different actions
switch ($action) {
    case 'get_budgets':
        $sql = "SELECT b.*,
                (SELECT COALESCE(SUM(amount), 0)
                 FROM transactions
                 WHERE user_id = b.user_id
                 AND type = 'expense'
                 AND date >= b.start_date
                 AND date <= b.end_date) as spent_amount
                FROM budgets b
                WHERE b.user_id = ?
                ORDER BY b.start_date DESC";

        $stmt = $con->prepare($sql);
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        sendResponse($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
        break;

    case 'add_budget':
        $amount = requireAmount('amount', 'Amount');
        $period = requireChoice('period', 'Period', ['weekly', 'monthly', 'yearly']);
        $startDate = requireDate('start_date', 'Start date');
        $endDate = requireDate('end_date', 'End date');

        if ($endDate < $startDate) {
            sendResponse(['error' => 'End date cannot be before the start date'], 400);
        }

        $stmt = $con->prepare("INSERT INTO budgets (user_id, amount, period, start_date, end_date) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param('issss', $userId, $amount, $period, $startDate, $endDate);
        $stmt->execute();
        sendResponse(['success' => true, 'id' => $stmt->insert_id]);
        break;

    case 'delete_budget':
        $budgetId = requireId('id', 'budget');

        $stmt = $con->prepare("DELETE FROM budgets WHERE id = ? AND user_id = ?");
        $stmt->bind_param('ii', $budgetId, $userId);
        $stmt->execute();

        if ($stmt->affected_rows === 0) {
            sendResponse(['error' => 'Budget not found'], 404);
        }
        sendResponse(['success' => true, 'deleted_id' => $budgetId]);
        break;

    default:
        sendResponse(['error' => 'Invalid action'], 400);
}
