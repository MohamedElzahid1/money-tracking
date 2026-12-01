<?php
require_once __DIR__ . '/../includes/api.php';

$action = startApi(['get_budgets']);
$userId = $_SESSION['user_id'];

require_once __DIR__ . '/../config/database.php';

// The last day of a budget that starts on $start.
// A monthly budget from 15 March ends on 14 April. If the next month is
// shorter, the start day is moved back to that month's last day first
// (31 January -> 28 February), so the budget ends on 27 February.
function budgetEndDate($start, $period) {
    $date = new DateTimeImmutable($start);
    if ($period === 'weekly') {
        return $date->modify('+6 days')->format('Y-m-d');
    }

    $months = $period === 'monthly' ? 1 : 12;
    $year = (int)$date->format('Y');
    $month = (int)$date->format('n') + $months;
    $year += intdiv($month - 1, 12);
    $month = ($month - 1) % 12 + 1;
    $daysInMonth = (int)date('t', mktime(0, 0, 0, $month, 1, $year));
    $day = min((int)$date->format('j'), $daysInMonth);

    return $date->setDate($year, $month, $day)->modify('-1 day')->format('Y-m-d');
}

// Reads and checks the fields shared by add_budget and update_budget
function budgetFields($con) {
    return [
        'amount' => requireAmount('amount', 'Amount'),
        'period' => $period = requireChoice('period', 'Period', ['weekly', 'monthly', 'yearly']),
        'start' => $start = requireDate('start_date', 'Start date'),
        'end' => budgetEndDate($start, $period),
        'category' => optionalCategory($con, 'category_id', 'expense'),
    ];
}

switch ($action) {
    // Spent = expenses in the budget's dates (only its category, if it has one).
    // Goal savings are not spending, so they are not counted.
    case 'get_budgets':
        $sql = "SELECT b.id, b.category_id, b.amount, b.period, b.start_date, b.end_date,
                       COALESCE(c.name, 'All expenses') AS category_name,
                       (SELECT COALESCE(SUM(t.amount), 0)
                        FROM transactions t
                        WHERE t.user_id = b.user_id
                          AND t.type = 'expense'
                          AND t.date BETWEEN b.start_date AND b.end_date
                          AND (b.category_id IS NULL OR t.category_id = b.category_id)) AS spent_amount
                FROM budgets b
                LEFT JOIN categories c ON b.category_id = c.id
                WHERE b.user_id = ?
                ORDER BY b.start_date DESC, b.id DESC";

        $stmt = $con->prepare($sql);
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        sendResponse($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
        break;

    case 'add_budget':
        $f = budgetFields($con);
        $stmt = $con->prepare('INSERT INTO budgets (user_id, category_id, amount, period, start_date, end_date)
                               VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('iissss', $userId, $f['category'], $f['amount'], $f['period'], $f['start'], $f['end']);
        $stmt->execute();
        sendResponse(['success' => true, 'id' => $stmt->insert_id, 'end_date' => $f['end']]);
        break;

    case 'update_budget':
        $budgetId = requireId('id', 'budget');
        $f = budgetFields($con);

        $stmt = $con->prepare('SELECT id FROM budgets WHERE id = ? AND user_id = ?');
        $stmt->bind_param('ii', $budgetId, $userId);
        $stmt->execute();
        if (!$stmt->get_result()->fetch_assoc()) {
            sendResponse(['error' => 'Budget not found'], 404);
        }

        $stmt = $con->prepare('UPDATE budgets
                               SET category_id = ?, amount = ?, period = ?, start_date = ?, end_date = ?
                               WHERE id = ? AND user_id = ?');
        $stmt->bind_param('issssii', $f['category'], $f['amount'], $f['period'], $f['start'], $f['end'], $budgetId, $userId);
        $stmt->execute();
        sendResponse(['success' => true, 'end_date' => $f['end']]);
        break;

    case 'delete_budget':
        $budgetId = requireId('id', 'budget');

        $stmt = $con->prepare('DELETE FROM budgets WHERE id = ? AND user_id = ?');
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
