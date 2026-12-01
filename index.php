<?php
require_once 'includes/session.php';

// Only logged-in users can see the dashboard
if (!isset($_SESSION['user_id'])) {
    header('Location: auth/login.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(csrfToken()); ?>">
    <title>FinanceTracker - Dashboard</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="icon" href="images/wallet.jpg" type="image/jpg">
</head>
<body class="light-theme">
    <?php include 'includes/header.php'; ?>
    
    <!-- Main Dashboard -->
    <div class="dashboard-container">
        <main class="dashboard-main">
            <div id="loadError" class="load-error" role="alert" hidden>
                <span>Some of your data could not be loaded. Please try again.</span>
                <button id="retryBtn" type="button" class="btn btn-primary">Try again</button>
            </div>

            <!-- Summary Cards -->
            <section class="summary-section">
                <div class="summary-cards">
                    <!-- Card 1: Total Balance -->
                    <div class="summary-card balance-card">
                        <div class="card-content">
                            <h3>Total Balance</h3>
                            <div id="totalBalance" class="card-amount">&mdash;</div>
                        </div>
                    </div>

                    <!-- Card 2: Income -->
                    <div class="summary-card income-card">
                        <div class="card-content">
                            <h3>Income (This Month)</h3>
                            <div id="totalIncome" class="card-amount">&mdash;</div>
                        </div>
                    </div>

                    <!-- Card 3: Expenses -->
                    <div class="summary-card expense-card">
                        <div class="card-content">
                            <h3>Expenses (This Month)</h3>
                            <div id="totalExpenses" class="card-amount">&mdash;</div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Content Sections -->
            <div class="content-sections">
                <!-- Recent Transactions -->
                <section class="content-section">
                    <div class="section-header">
                        <h2>Recent Transactions</h2>
                        <button id="addTransactionBtn" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Add New Transaction
                        </button>
                    </div>
                    <div class="section-content">
                        <div class="empty-state">
                            <i class="fas fa-receipt"></i>
                            <p>Loading...</p>
                        </div>
                    </div>
                </section>

                <!-- Your Budgets -->
                <section class="content-section">
                    <div class="section-header">
                        <h2>Your Budgets</h2>
                        <button id="addBudgetBtn" class="btn btn-info">
                            <i class="fas fa-plus"></i> Set New Budget
                        </button>
                    </div>
                    <div class="section-content">
                        <div class="empty-state">
                            <i class="fas fa-chart-pie"></i>
                            <p>Loading...</p>
                        </div>
                    </div>
                </section>

                <!-- Financial Goals -->
                <section class="content-section">
                    <div class="section-header">
                        <h2>Financial Goals</h2>
                        <button id="addSavingBtn" class="btn btn-success">
                            <i class="fas fa-plus"></i> Create New Goal
                        </button>
                    </div>
                    <div class="section-content">
                        <div class="empty-state">
                            <i class="fas fa-bullseye"></i>
                            <p>Loading...</p>
                        </div>
                    </div>
                </section>
            </div>
        </main>
    </div>

    <!-- Modal Container - THIS WAS MISSING! -->
    <div id="modalContainer"></div>

    <?php include 'includes/footer.php'; ?>
    <script src="assets/js/app.js?v=<?php echo filemtime(__DIR__ . '/assets/js/app.js'); ?>"></script>
</body>
</html>