<?php
require_once 'includes/session.php';

// Only logged-in users can see the dashboard
if (!isset($_SESSION['user_id'])) {
    header('Location: auth/login.php');
    exit();
}

// Sessions from before the currency setting existed
if (empty($_SESSION['currency'])) {
    $_SESSION['currency'] = 'EGP';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(csrfToken()); ?>">
    <meta name="currency" content="<?php echo htmlspecialchars($_SESSION['currency']); ?>">
    <title>FinanceTracker - Dashboard</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo asset('assets/css/style.css'); ?>">
    <link rel="icon" href="images/wallet.jpg" type="image/jpeg">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <div class="dashboard-container">
        <main class="dashboard-main">
            <div id="loadError" class="load-error" role="alert" hidden>
                <span>Some of your data could not be loaded. Please try again.</span>
                <button id="retryBtn" type="button" class="btn btn-primary">Try again</button>
            </div>

            <!-- Summary cards: the balance is all-time, the rest are this month -->
            <section class="summary-section">
                <div class="summary-cards">
                    <div class="summary-card balance-card">
                        <h3>Balance</h3>
                        <div id="totalBalance" class="card-amount">&mdash;</div>
                        <p class="card-note">Income minus expenses and savings</p>
                    </div>
                    <div class="summary-card income-card">
                        <h3>Income (this month)</h3>
                        <div id="totalIncome" class="card-amount">&mdash;</div>
                    </div>
                    <div class="summary-card expense-card">
                        <h3>Expenses (this month)</h3>
                        <div id="totalExpenses" class="card-amount">&mdash;</div>
                    </div>
                    <div class="summary-card savings-card">
                        <h3>Saved for goals (this month)</h3>
                        <div id="totalSaved" class="card-amount">&mdash;</div>
                    </div>
                </div>
            </section>

            <div class="content-sections">
                <!-- Charts -->
                <section class="content-section" id="chartsSection">
                    <div class="section-header">
                        <h2>Overview</h2>
                    </div>
                    <div class="section-content charts-grid">
                        <figure class="chart-card">
                            <figcaption>Spending by category, this month</figcaption>
                            <div class="chart-box" id="categoryChartBox">
                                <canvas id="categoryChart" role="img" aria-label="Spending by category this month"></canvas>
                            </div>
                        </figure>
                        <figure class="chart-card">
                            <figcaption>Last 6 months</figcaption>
                            <div class="chart-box" id="monthChartBox">
                                <canvas id="monthChart" role="img" aria-label="Income, expenses and savings for the last 6 months"></canvas>
                            </div>
                        </figure>
                    </div>
                    <details class="chart-table">
                        <summary>Show the numbers as a table</summary>
                        <div id="chartTable"></div>
                    </details>
                </section>

                <!-- Transactions -->
                <section class="content-section" id="transactionsSection">
                    <div class="section-header">
                        <h2>Transactions</h2>
                        <div class="section-actions">
                            <a id="exportBtn" class="btn btn-secondary" href="api/export.php">
                                <i class="fas fa-file-csv"></i> Export CSV
                            </a>
                            <button id="addTransactionBtn" class="btn btn-primary" type="button">
                                <i class="fas fa-plus"></i> Add Transaction
                            </button>
                        </div>
                    </div>
                    <div class="filter-bar">
                        <label>Month
                            <input type="month" id="filterMonth">
                        </label>
                        <label>Type
                            <select id="filterType">
                                <option value="">All types</option>
                                <option value="income">Income</option>
                                <option value="expense">Expense</option>
                                <option value="savings">Savings</option>
                            </select>
                        </label>
                        <label>Category
                            <select id="filterCategory">
                                <option value="">All categories</option>
                            </select>
                        </label>
                        <button id="clearFilters" class="btn-link" type="button">Clear filters</button>
                    </div>
                    <div class="section-content" id="transactionsList">
                        <div class="empty-state"><i class="fas fa-receipt"></i><p>Loading...</p></div>
                    </div>
                    <div class="list-footer" id="transactionsFooter" hidden>
                        <span id="transactionsCount"></span>
                        <button id="loadMoreBtn" class="btn btn-secondary" type="button">Load more</button>
                    </div>
                </section>

                <!-- Budgets -->
                <section class="content-section" id="budgetsSection">
                    <div class="section-header">
                        <h2>Budgets</h2>
                        <button id="addBudgetBtn" class="btn btn-info" type="button">
                            <i class="fas fa-plus"></i> Set New Budget
                        </button>
                    </div>
                    <div class="section-content" id="budgetsList">
                        <div class="empty-state"><i class="fas fa-chart-pie"></i><p>Loading...</p></div>
                    </div>
                </section>

                <!-- Goals -->
                <section class="content-section" id="goalsSection">
                    <div class="section-header">
                        <h2>Financial Goals</h2>
                        <button id="addGoalBtn" class="btn btn-success" type="button">
                            <i class="fas fa-plus"></i> Create New Goal
                        </button>
                    </div>
                    <div class="section-content" id="goalsList">
                        <div class="empty-state"><i class="fas fa-bullseye"></i><p>Loading...</p></div>
                    </div>
                </section>
            </div>
        </main>
    </div>

    <!-- Forms open here -->
    <div id="modalContainer"></div>

    <?php include 'includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="<?php echo asset('assets/js/app.js'); ?>"></script>
</body>
</html>
