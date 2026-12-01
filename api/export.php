<?php
// Downloads the user's transactions as a CSV file (opens in Excel or Google Sheets).
// It uses the same filters as the transaction list: month, type, category and search.

require_once __DIR__ . '/../includes/api.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/filters.php';

$user_id = $_SESSION['user_id'];
[$where, $types, $params] = transactionFilters($user_id);

$stmt = $con->prepare("SELECT t.date, t.type, COALESCE(c.name, 'General') AS category,
                              t.description, g.goal_name, t.amount
                       FROM transactions t
                       LEFT JOIN categories c ON t.category_id = c.id
                       LEFT JOIN goals g ON t.goal_id = g.id
                       WHERE $where
                       ORDER BY t.date DESC, t.id DESC");
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result();

// A spreadsheet treats a cell starting with = + - @ as a formula.
// Putting ' in front makes it plain text, so a description can't run anything.
function safeCell($value) {
    $value = (string)$value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

$month = queryText('month');
$filename = 'transactions' . ($month !== '' ? "-$month" : '') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // lets Excel read Arabic and other non-English text correctly
fputcsv($out, ['Date', 'Type', 'Category', 'Description', 'Goal', 'Amount (' . ($_SESSION['currency'] ?? 'EGP') . ')']);
while ($row = $rows->fetch_assoc()) {
    fputcsv($out, [
        $row['date'],
        ucfirst($row['type']),
        $row['type'] === 'savings' ? 'Savings' : safeCell($row['category']),
        safeCell($row['description']),
        safeCell($row['goal_name'] ?? ''),
        $row['amount'],
    ]);
}
fclose($out);
