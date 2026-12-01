<?php
// Transaction filters shared by the transaction list and the CSV export.
// Reads ?month=YYYY-MM, ?category=<id>|none, ?type= and ?q= (search text).
// Returns [WHERE clause, bind types, bind values] for a query that uses
// the aliases t (transactions) and g (goals).

function transactionFilters($user_id) {
    $where = ['t.user_id = ?'];
    $types = 'i';
    $params = [$user_id];

    $month = queryText('month');
    if ($month !== '') {
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/D', $month)) {
            sendResponse(['error' => 'Month must look like 2026-12'], 400);
        }
        $where[] = 't.date BETWEEN ? AND ?';
        $types .= 'ss';
        array_push($params, "$month-01", date('Y-m-t', strtotime("$month-01")));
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

    // Search the description and the goal name. % and _ are escaped so they
    // are searched for as plain characters, not as LIKE wildcards.
    $search = mb_substr(queryText('q'), 0, 100);
    if ($search !== '') {
        $pattern = '%' . addcslashes($search, '\\%_') . '%';
        $where[] = '(t.description LIKE ? OR g.goal_name LIKE ?)';
        $types .= 'ss';
        array_push($params, $pattern, $pattern);
    }

    return [implode(' AND ', $where), $types, $params];
}
