<?php
// Downloads the user's transactions as a CSV file (opens in Excel or Google Sheets).
// Optional ?month=YYYY-MM limits it to one month.

require_once __DIR__ . '/../includes/session.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$user_id = $_SESSION['user_id'];
$month = is_string($_GET['month'] ?? null) ? $_GET['month'] : '';

$sql = "SELECT t.date, t.type, COALESCE(c.name, 'General') AS category,
               t.description, g.goal_name, t.amount
        FROM transactions t
        LEFT JOIN categories c ON t.category_id = c.id
        LEFT JOIN goals g ON t.goal_id = g.id
        WHERE t.user_id = ?";
$types = 'i';
$params = [$user_id];

if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/D', $month)) {
    $sql .= ' AND t.date BETWEEN ? AND ?';
    $types .= 'ss';
    array_push($params, "$month-01", date('Y-m-t', strtotime("$month-01")));
} else {
    $month = '';
}
$sql .= ' ORDER BY t.date DESC, t.id DESC';

$stmt = $con->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result();

// A spreadsheet treats a cell starting with = + - @ as a formula.
// Putting ' in front makes it plain text, so a description can't run anything.
function safeCell($value) {
    $value = (string)$value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

$filename = 'transactions' . ($month ? "-$month" : '') . '.csv';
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
