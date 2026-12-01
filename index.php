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
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(csrfToken()); ?>">
    <meta name="currency" content="<?php echo htmlspecialchars($_SESSION['currency']); ?>">
    <title>FinanceTracker - Dashboard</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo asset('assets/css/theme.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/style.css'); ?>">
    <link rel="icon" href="images/wallet.jpg" type="image/jpeg">
    <script src="<?php echo asset('assets/js/theme.js'); ?>"></script>
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="dashboard-main">
        <div id="loadError" class="load-error" role="alert" hidden>
            <span>Some of your data couldn't be loaded.</span>
            <button id="retryBtn" type="button" class="btn btn-secondary">Try again</button>
        </div>

        <!-- Summary: the balance is all-time, the rest are this month -->
        <section class="summary-cards" aria-label="Summary">
            <div class="summary-card balance-card">
                <h3><i class="fas fa-wallet" aria-hidden="true"></i> Balance</h3>
                <div id="totalBalance" class="card-amount">&mdash;</div>
                <p class="card-note">Income minus expenses and savings</p>
            </div>
            <div class="summary-card income-card">
                <h3><i class="fas fa-arrow-down" aria-hidden="true"></i> Income this month</h3>
                <div id="totalIncome" class="card-amount">&mdash;</div>
            </div>
            <div class="summary-card expense-card">
                <h3><i class="fas fa-arrow-up" aria-hidden="true"></i> Expenses this month</h3>
                <div id="totalExpenses" class="card-amount">&mdash;</div>
            </div>
            <div class="summary-card savings-card">
                <h3><i class="fas fa-piggy-bank" aria-hidden="true"></i> Saved this month</h3>
                <div id="totalSaved" class="card-amount">&mdash;</div>
            </div>
        </section>

        <div class="layout">
            <div class="layout-main">
                <!-- Charts -->
                <section class="content-section" id="chartsSection">
                    <div class="section-header">
                        <h2>Overview</h2>
                    </div>
                    <div class="charts-grid">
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
                                <i class="fas fa-file-csv" aria-hidden="true"></i> Export CSV
                            </a>
                            <button id="addTransactionBtn" class="btn btn-primary" type="button">
                                <i class="fas fa-plus" aria-hidden="true"></i> Add transaction
                            </button>
                        </div>
                    </div>
                    <div class="filter-bar">
                        <label class="search-field">Search
                            <input type="search" id="filterSearch" placeholder="Description or goal" maxlength="100">
                        </label>
                        <label>Month
                            <select id="filterMonth">
                                <option value="">All months</option>
                            </select>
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
                        <button id="clearFilters" class="btn-link" type="button">Clear</button>
                    </div>
                    <div class="section-content" id="transactionsList" aria-live="polite">
                        <div class="empty-state"><i class="fas fa-receipt" aria-hidden="true"></i><p>Loading...</p></div>
                    </div>
                    <div class="list-footer" id="transactionsFooter" hidden>
                        <span id="transactionsCount"></span>
                        <button id="loadMoreBtn" class="btn btn-secondary" type="button">Load more</button>
                    </div>
                </section>
            </div>

            <aside class="layout-side">
                <!-- Budgets -->
                <section class="content-section" id="budgetsSection">
                    <div class="section-header">
                        <h2>Budgets</h2>
                        <button id="addBudgetBtn" class="btn btn-secondary" type="button">
                            <i class="fas fa-plus" aria-hidden="true"></i> New budget
                        </button>
                    </div>
                    <div class="section-content" id="budgetsList">
                        <div class="empty-state"><i class="fas fa-chart-pie" aria-hidden="true"></i><p>Loading...</p></div>
                    </div>
                </section>

                <!-- Goals -->
                <section class="content-section" id="goalsSection">
                    <div class="section-header">
                        <h2>Savings goals</h2>
                        <button id="addGoalBtn" class="btn btn-secondary" type="button">
                            <i class="fas fa-plus" aria-hidden="true"></i> New goal
                        </button>
                    </div>
                    <div class="section-content" id="goalsList">
                        <div class="empty-state"><i class="fas fa-bullseye" aria-hidden="true"></i><p>Loading...</p></div>
                    </div>
                </section>
            </aside>
        </div>
    </main>

    <!-- Forms open here -->
    <div id="modalContainer"></div>
    <div class="toast-region" id="toastRegion" role="status" aria-live="polite"></div>

    <?php include 'includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="<?php echo asset('assets/js/app.js'); ?>"></script>
</body>
</html>
