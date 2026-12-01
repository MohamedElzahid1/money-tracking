<?php if (isset($_SESSION['user_id'])): ?>
<header class="dashboard-header">
    <div class="logo">
        <i class="fas fa-wallet"></i>
        <span>FinanceTracker</span>
    </div>
    <div class="header-actions">
        <div class="user-menu">
            <span>Welcome, <?php echo isset($_SESSION['username']) ? htmlspecialchars($_SESSION['username']) : 'User'; ?></span>
            <a href="auth/logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i>
            </a>
        </div>
    </div>
</header>
<?php endif; ?>
