<?php
require_once __DIR__ . '/../includes/api.php';

$action = startApi(['get_transactions', 'summary', 'stats']);
$user_id = $_SESSION['user_id'];

require_once __DIR__ . '/../config/database.php';

// Builds the WHERE clause for the optional filters: month (YYYY-MM),
// category (an ID, or "none" for uncategorised) and type.
function transactionFilters($user_id) {
    $where = ['t.user_id = ?'];
    $types = 'i';
    $params = [$user_id];

    $month = queryText('month');
    if ($month !== '') {
        if (!preg_match('/^(\d{4})-(\d{2})$/D', $month, $m) || (int)$m[2] < 1 || (int)$m[2] > 12) {
            sendResponse(['error' => 'Month must look like 2026-12'], 400);
        }
        $start = "$month-01";
        $end = date('Y-m-t', strtotime($start));
        $where[] = 't.date BETWEEN ? AND ?';
        $types .= 'ss';
        array_push($params, $start, $end);
    }

    $category = queryText('category');
    if ($category === 'none') {
        $where[] = "t.category_id IS NULL AND t.type <> 'savings'";
    } elseif ($category !== '') {
        if (!isValidId($category)) {
            sendResponse(['error' => 'Invalid category'], 400);
        }
        $where[] = 't.category_id = ?';
        $types .= 'i';
        $params[] = (int)$category;
    }

    $type = queryText('type');
    if ($type !== '') {
        if (!in_array($type, ['income', 'expense', 'savings'], true)) {
            sendResponse(['error' => 'Invalid type'], 400);
        }
        $where[] = 't.type = ?';
        $types .= 's';
        $params[] = $type;
    }

    return [implode(' AND ', $where), $types, $params];
}

// Get one page of transactions, newest first
if ($action === 'get_transactions') {
    [$where, $types, $params] = transactionFilters($user_id);

    $limit = (int)(queryText('limit') ?: 20);
    $limit = max(1, min($limit, 100));
    $offset = max(0, (int)queryText('offset'));

    $stmt = $con->prepare("SELECT COUNT(*) AS total FROM transactions t WHERE $where");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $total = (int)$stmt->get_result()->fetch_assoc()['total'];

    $sql = "SELECT t.id, t.type, t.amount, t.description, t.category_id, t.goal_id, t.date,
                   COALESCE(c.name, 'General') AS category_name, g.goal_name
            FROM transactions t
            LEFT JOIN categories c ON t.category_id = c.id
            LEFT JOIN goals g ON t.goal_id = g.id
            WHERE $where
            ORDER BY t.date DESC, t.id DESC
            LIMIT ? OFFSET ?";
    $stmt = $con->prepare($sql);
    $stmt->bind_param($types . 'ii', ...[...$params, $limit, $offset]);
    $stmt->execute();

    sendResponse(['items' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'total' => $total]);
}

// Add a new income or expense (savings are added from a goal)
elseif ($action === 'add_transaction') {
    $type = requireChoice('type', 'Type', ['income', 'expense']);
    $amount = requireAmount('amount', 'Amount');
    $description = requireText('description', 'Description');
    $date = requireDate('date', 'Date');
    $category_id = optionalCategory($con, 'category_id', $type);

    $stmt = $con->prepare("INSERT INTO transactions (user_id, type, amount, description, category_id, date)
                           VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('isssis', $user_id, $type, $amount, $description, $category_id, $date);
    $stmt->execute();
    sendResponse(['success' => true, 'id' => $stmt->insert_id]);
}

// Edit a transaction. A goal contribution keeps its goal and type;
// only its amount and date can change.
elseif ($action === 'update_transaction') {
    $id = requireId('id', 'transaction');

    $stmt = $con->prepare('SELECT type FROM transactions WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $id, $user_id);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    if (!$existing) {
        sendResponse(['error' => 'Transaction not found'], 404);
    }

    $amount = requireAmount('amount', 'Amount');
    $date = requireDate('date', 'Date');

    if ($existing['type'] === 'savings') {
        $stmt = $con->prepare('UPDATE transactions SET amount = ?, date = ? WHERE id = ? AND user_id = ?');
        $stmt->bind_param('ssii', $amount, $date, $id, $user_id);
    } else {
        $type = requireChoice('type', 'Type', ['income', 'expense']);
        $description = requireText('description', 'Description');
        $category_id = optionalCategory($con, 'category_id', $type);

        $stmt = $con->prepare('UPDATE transactions
                               SET type = ?, amount = ?, description = ?, category_id = ?, date = ?
                               WHERE id = ? AND user_id = ?');
        $stmt->bind_param('sssisii', $type, $amount, $description, $category_id, $date, $id, $user_id);
    }
    $stmt->execute();
    sendResponse(['success' => true]);
}

// Totals: income, expenses and savings are for this month; the balance is all-time.
// Balance = income - expenses - money put aside for goals.
elseif ($action === 'summary') {
    $sql = "SELECT
                COALESCE(SUM(CASE WHEN type = 'income' AND in_month THEN amount END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' AND in_month THEN amount END), 0) AS total_expenses,
                COALESCE(SUM(CASE WHEN type = 'savings' AND in_month THEN amount END), 0) AS total_saved,
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE -amount END), 0) AS balance
            FROM (
                SELECT type, amount, (date BETWEEN ? AND ?) AS in_month
                FROM transactions
                WHERE user_id = ?
            ) AS t";

    $monthStart = date('Y-m-01');
    $monthEnd = date('Y-m-t');
    $stmt = $con->prepare($sql);
    $stmt->bind_param('ssi', $monthStart, $monthEnd, $user_id);
    $stmt->execute();
    sendResponse($stmt->get_result()->fetch_assoc());
}

// Data for the charts: this month's spending by category,
// and income / expenses / savings for each of the last 6 months
elseif ($action === 'stats') {
    $monthStart = date('Y-m-01');
    $monthEnd = date('Y-m-t');

    $stmt = $con->prepare("SELECT COALESCE(c.name, 'General') AS category, SUM(t.amount) AS total
                           FROM transactions t
                           LEFT JOIN categories c ON t.category_id = c.id
                           WHERE t.user_id = ? AND t.type = 'expense' AND t.date BETWEEN ? AND ?
                           GROUP BY category
                           ORDER BY total DESC");
    $stmt->bind_param('iss', $user_id, $monthStart, $monthEnd);
    $stmt->execute();
    $byCategory = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $firstMonth = date('Y-m-01', strtotime('first day of -5 months'));
    $stmt = $con->prepare("SELECT DATE_FORMAT(date, '%Y-%m') AS month,
                                  SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) AS income,
                                  SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) AS expenses,
                                  SUM(CASE WHEN type = 'savings' THEN amount ELSE 0 END) AS savings
                           FROM transactions
                           WHERE user_id = ? AND date BETWEEN ? AND ?
                           GROUP BY month");
    $stmt->bind_param('iss', $user_id, $firstMonth, $monthEnd);
    $stmt->execute();
    $found = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $found[$row['month']] = $row;
    }

    // Include months with no transactions, so the chart has no gaps
    $byMonth = [];
    for ($i = 5; $i >= 0; $i--) {
        $month = date('Y-m', strtotime("first day of -$i months"));
        $byMonth[] = $found[$month] ?? ['month' => $month, 'income' => '0', 'expenses' => '0', 'savings' => '0'];
    }

    sendResponse(['by_category' => $byCategory, 'by_month' => $byMonth]);
}

// Delete a transaction. Deleting a goal contribution takes it off the goal too,
// because a goal's saved amount is the total of its contributions.
elseif ($action === 'delete_transaction') {
    $transaction_id = requireId('id', 'transaction');

    $stmt = $con->prepare('DELETE FROM transactions WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $transaction_id, $user_id);
    $stmt->execute();

    if ($stmt->affected_rows === 0) {
        sendResponse(['error' => 'Transaction not found'], 404);
    }
    sendResponse(['success' => true, 'deleted_id' => $transaction_id]);
}

else {
    sendResponse(['error' => 'Invalid action'], 400);
}
