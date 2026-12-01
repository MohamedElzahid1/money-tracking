<?php
require_once __DIR__ . '/../includes/api.php';

$action = startApi(['get_goals']);
$user_id = $_SESSION['user_id'];

require_once __DIR__ . '/../config/database.php';

// True if the goal exists and belongs to the logged-in user
function goalExists($con, $goal_id, $user_id) {
    $stmt = $con->prepare('SELECT id FROM goals WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $goal_id, $user_id);
    $stmt->execute();
    return (bool)$stmt->get_result()->fetch_assoc();
}

// Get all goals. The saved amount is the total of the goal's savings transactions.
if ($action === 'get_goals') {
    $sql = "SELECT g.id, g.goal_name, g.target_amount, g.target_date,
                   COALESCE(SUM(t.amount), 0) AS current_amount,
                   COUNT(t.id) AS contributions
            FROM goals g
            LEFT JOIN transactions t ON t.goal_id = g.id AND t.type = 'savings'
            WHERE g.user_id = ?
            GROUP BY g.id
            ORDER BY g.target_date ASC, g.id ASC";
    $stmt = $con->prepare($sql);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    sendResponse($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
}

elseif ($action === 'add_goal') {
    $goal_name = requireText('goal_name', 'Goal name');
    $target_amount = requireAmount('target_amount', 'Target amount');
    $target_date = requireDate('target_date', 'Target date');

    $stmt = $con->prepare('INSERT INTO goals (user_id, goal_name, target_amount, target_date) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('isss', $user_id, $goal_name, $target_amount, $target_date);
    $stmt->execute();
    sendResponse(['success' => true, 'id' => $stmt->insert_id]);
}

// Edit a goal's name, target amount and target date.
// The goal is looked up first, so saving it without changes is not an error.
elseif ($action === 'update_goal') {
    $goal_id = requireId('id', 'goal');
    $goal_name = requireText('goal_name', 'Goal name');
    $target_amount = requireAmount('target_amount', 'Target amount');
    $target_date = requireDate('target_date', 'Target date');

    if (!goalExists($con, $goal_id, $user_id)) {
        sendResponse(['error' => 'Goal not found'], 404);
    }

    $stmt = $con->prepare('UPDATE goals SET goal_name = ?, target_amount = ?, target_date = ? WHERE id = ? AND user_id = ?');
    $stmt->bind_param('sssii', $goal_name, $target_amount, $target_date, $goal_id, $user_id);
    $stmt->execute();
    sendResponse(['success' => true]);
}

// Deleting a goal also deletes its contributions (ON DELETE CASCADE),
// which puts that money back into the balance
elseif ($action === 'delete_goal') {
    $goal_id = requireId('id', 'goal');

    $stmt = $con->prepare('DELETE FROM goals WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $goal_id, $user_id);
    $stmt->execute();

    if ($stmt->affected_rows === 0) {
        sendResponse(['error' => 'Goal not found'], 404);
    }
    sendResponse(['success' => true, 'deleted_id' => $goal_id]);
}

// Put money aside for a goal. It is saved as a 'savings' transaction:
// it lowers the balance, but it does not count as spending or use up a budget.
elseif ($action === 'add_contribution') {
    $goal_id = requireId('goal_id', 'goal');
    $amount = requireAmount('amount', 'Amount');
    $date = postText('date') === '' ? date('Y-m-d') : requireDate('date', 'Date');

    if (!goalExists($con, $goal_id, $user_id)) {
        sendResponse(['error' => 'Goal not found'], 404);
    }

    $stmt = $con->prepare("INSERT INTO transactions (user_id, type, amount, description, goal_id, date)
                           VALUES (?, 'savings', ?, 'Goal contribution', ?, ?)");
    $stmt->bind_param('isis', $user_id, $amount, $goal_id, $date);
    $stmt->execute();
    sendResponse(['success' => true, 'id' => $stmt->insert_id]);
}

else {
    sendResponse(['error' => 'Invalid action'], 400);
}
