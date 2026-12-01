<?php
require_once '../includes/session.php';
require_once '../config/database.php';

// Brute-force protection: after too many failed logins in the window,
// that email (or that IP address) has to wait before trying again
const MAX_FAILS_PER_EMAIL = 5;
const MAX_FAILS_PER_IP = 20;
const LOCK_MINUTES = 15;

if (isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit();
}

function failedAttempts($con, $column, $value) {
    $stmt = $con->prepare("SELECT COUNT(*) AS n FROM login_attempts
                           WHERE $column = ? AND attempted_at > NOW() - INTERVAL " . LOCK_MINUTES . " MINUTE");
    $stmt->bind_param('s', $value);
    $stmt->execute();
    return (int)$stmt->get_result()->fetch_assoc()['n'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : ''));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    if (!isValidCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Your session has expired. Please try again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Please fill in all fields';
    } else {
        try {
            if (failedAttempts($con, 'email', $email) >= MAX_FAILS_PER_EMAIL
                || failedAttempts($con, 'ip', $ip) >= MAX_FAILS_PER_IP) {
                $error = 'Too many failed attempts. Please wait ' . LOCK_MINUTES . ' minutes and try again.';
            } else {
                $stmt = $con->prepare('SELECT id, username, email, password, currency FROM users WHERE email = ?');
                $stmt->bind_param('s', $email);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();

                if ($user && password_verify($password, $user['password'])) {
                    // Clear this email's failed attempts after a successful login
                    $stmt = $con->prepare('DELETE FROM login_attempts WHERE email = ?');
                    $stmt->bind_param('s', $email);
                    $stmt->execute();

                    // Upgrade the stored hash if PHP's default algorithm has changed
                    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $con->prepare('UPDATE users SET password = ? WHERE id = ?');
                        $stmt->bind_param('si', $newHash, $user['id']);
                        $stmt->execute();
                    }

                    logInUser($user['id'], $user['username'], $user['email'], $user['currency']);
                    header('Location: ../index.php');
                    exit();
                }

                $stmt = $con->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)');
                $stmt->bind_param('ss', $email, $ip);
                $stmt->execute();
                // Old attempts are no longer needed
                $con->query('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');

                $error = 'Invalid email or password';
            }
        } catch (Exception $e) {
            $error = 'An error occurred. Please try again later.';
            error_log('Login error: ' . $e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - FinanceTracker</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/theme.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/auth.css'); ?>">
    <script src="../<?php echo asset('assets/js/theme.js'); ?>"></script>
    <link rel="icon" href="../images/wallet.jpg" type="image/jpeg">
</head>
<body>
    <button type="button" class="theme-toggle auth-theme-toggle" data-theme-toggle aria-label="Switch light or dark theme">
        <i class="fas fa-moon icon-moon"></i><i class="fas fa-sun icon-sun"></i>
    </button>
    <main class="auth-card">
        <div class="logo">
            <i class="fas fa-wallet"></i>
            <h1>FinanceTracker</h1>
            <p>Sign in to track your money</p>
        </div>

        <?php if (isset($error)): ?>
            <div class="error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" required autocomplete="email"
                       value="<?php echo htmlspecialchars(is_string($_POST['email'] ?? null) ? $_POST['email'] : ''); ?>">
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required autocomplete="current-password">
            </div>

            <button type="submit" class="btn">
                <i class="fas fa-sign-in-alt"></i>
                Sign In
            </button>
        </form>

        <div class="auth-links">
            <p>Don't have an account? <a href="register.php">Sign up here</a></p>
        </div>
    </main>
</body>
</html>
