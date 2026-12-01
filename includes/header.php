<?php if (isset($_SESSION['user_id'])): ?>
<header class="dashboard-header">
    <div class="logo">
        <i class="fas fa-wallet"></i>
        <span>FinanceTracker</span>
    </div>
    <div class="header-actions">
        <div class="user-menu">
            <span>Welcome, <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?></span>

            <label class="currency-picker" title="Currency">
                <span class="sr-only">Currency</span>
                <select id="currencySelect">
                    <?php foreach (CURRENCIES as $code): ?>
                        <option value="<?php echo $code; ?>" <?php echo $code === ($_SESSION['currency'] ?? 'EGP') ? 'selected' : ''; ?>><?php echo $code; ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <form method="POST" action="auth/logout.php" class="logout-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
                <button type="submit" class="logout-btn" title="Log out" aria-label="Log out">
                    <i class="fas fa-sign-out-alt"></i>
                </button>
            </form>
        </div>
    </div>
</header>
<?php endif; ?>
