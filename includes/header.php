<?php if (isset($_SESSION['user_id'])): ?>
<header class="dashboard-header">
    <div class="header-inner">
        <div class="logo">
            <i class="fas fa-wallet" aria-hidden="true"></i>
            <span>FinanceTracker</span>
        </div>
        <div class="user-menu">
            <span class="welcome">Hi, <?php echo htmlspecialchars($_SESSION['username'] ?? 'there'); ?></span>

            <label>
                <span class="sr-only">Currency</span>
                <select id="currencySelect" title="Currency">
                    <?php foreach (CURRENCIES as $code): ?>
                        <option value="<?php echo $code; ?>" <?php echo $code === ($_SESSION['currency'] ?? 'EGP') ? 'selected' : ''; ?>><?php echo $code; ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <button type="button" class="theme-toggle" data-theme-toggle title="Switch light or dark theme" aria-label="Switch light or dark theme">
                <i class="fas fa-moon icon-moon" aria-hidden="true"></i>
                <i class="fas fa-sun icon-sun" aria-hidden="true"></i>
            </button>

            <form method="POST" action="auth/logout.php" class="logout-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
                <button type="submit" class="logout-btn" title="Log out" aria-label="Log out">
                    <i class="fas fa-sign-out-alt" aria-hidden="true"></i>
                </button>
            </form>
        </div>
    </div>
</header>
<?php endif; ?>
