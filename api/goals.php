<?php
require_once __DIR__ . '/../includes/api.php';

$action = startApi(['get_goals']);
$user_id = $_SESSION['user_id'];

// Connect to database
require_once __DIR__ . '/../config/database.php';

// Get all goals
if ($action === 'get_goals') {
    $stmt = $con->prepare("SELECT * FROM goals WHERE user_id = ? ORDER BY target_date ASC");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    sendResponse($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
}

// Add new goal
elseif ($action === 'add_goal') {
    $goal_name = requireText('goal_name', 'Goal name');
    $target_amount = requireAmount('target_amount', 'Target amount');
    $current_amount = isset($_POST['current_amount'])
        ? requireAmount('current_amount', 'Current amount', true)
        : '0';
    $target_date = requireDate('target_date', 'Target date');

    $sql = "INSERT INTO goals (user_id, goal_name, target_amount, current_amount, target_date)
            VALUES (?, ?, ?, ?, ?)";
    $stmt = $con->prepare($sql);
    $stmt->bind_param('issss', $user_id, $goal_name, $target_amount, $current_amount, $target_date);
    $stmt->execute();
    sendResponse(['success' => true, 'id' => $stmt->insert_id]);
}

// Update goal amount
elseif ($action === 'update_goal') {
    $goal_id = requireId('id', 'goal');
    $current_amount = requireAmount('current_amount', 'Current amount', true);

    $stmt = $con->prepare("UPDATE goals SET current_amount = ? WHERE id = ? AND user_id = ?");
    $stmt->bind_param('sii', $current_amount, $goal_id, $user_id);
    $stmt->execute();

    if ($stmt->affected_rows === 0) {
        sendResponse(['error' => 'Goal not found or amount unchanged'], 404);
    }
    sendResponse(['success' => true]);
}

// Delete goal
elseif ($action === 'delete_goal') {
    $goal_id = requireId('id', 'goal');

    $stmt = $con->prepare("DELETE FROM goals WHERE id = ? AND user_id = ?");
    $stmt->bind_param('ii', $goal_id, $user_id);
    $stmt->execute();

    if ($stmt->affected_rows === 0) {
        sendResponse(['error' => 'Goal not found'], 404);
    }
    sendResponse(['success' => true, 'deleted_id' => $goal_id]);
}

// Add contribution to goal
elseif ($action === 'add_contribution') {
    $goal_id = requireId('goal_id', 'goal');
    $amount = requireAmount('amount', 'Amount');

    // Update the goal and add the expense together, or not at all.
    // If anything fails before commit(), the database undoes both.
    $con->begin_transaction();

    $stmt = $con->prepare("UPDATE goals SET current_amount = current_amount + ? WHERE id = ? AND user_id = ?");
    $stmt->bind_param('sii', $amount, $goal_id, $user_id);
    $stmt->execute();

    if ($stmt->affected_rows === 0) {
        $con->rollback();
        sendResponse(['error' => 'Goal not found'], 404);
    }

    // Contributions have no category, so they are shown as "General".
    // LEFT keeps long goal names within the description column.
    $sql = "INSERT INTO transactions (user_id, type, amount, description, category_id, date)
            SELECT user_id, 'expense', ?, LEFT(CONCAT('Contribution to goal: ', goal_name), 255), NULL, CURDATE()
            FROM goals WHERE id = ? AND user_id = ?";
    $stmt = $con->prepare($sql);
    $stmt->bind_param('sii', $amount, $goal_id, $user_id);
    $stmt->execute();

    $con->commit();
    sendResponse(['success' => true]);
}

// Invalid action
else {
    sendResponse(['error' => 'Invalid action'], 400);
}
