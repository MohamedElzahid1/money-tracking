<?php
require_once '../includes/session.php';
require_once '../config/database.php';

const MIN_PASSWORD_LENGTH = 8;

if (isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit();
}

function postedText($field) {
    $value = $_POST[$field] ?? '';
    return is_string($value) ? $value : '';
}

$currency = 'EGP';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim(postedText('username'));
    $email = strtolower(trim(postedText('email')));
    $password = postedText('password');
    $confirm_password = postedText('confirm_password');
    $currency = in_array(postedText('currency'), CURRENCIES, true) ? postedText('currency') : 'EGP';

    $errors = [];

    if (!isValidCsrfToken($_POST['csrf_token'] ?? '')) $errors[] = 'Your session has expired. Please try again.';
    if ($username === '') $errors[] = 'Username is required';
    if (!preg_match('/^.{0,50}$/us', $username)) $errors[] = 'Username must be at most 50 characters';
    if ($email === '') $errors[] = 'Email is required';
    if (strlen($email) > 100) $errors[] = 'Email must be at most 100 characters';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email format';
    if (mb_strlen($password) < MIN_PASSWORD_LENGTH) $errors[] = 'Password must be at least ' . MIN_PASSWORD_LENGTH . ' characters';
    // bcrypt only uses the first 72 bytes, so longer passwords would be silently cut
    if (strlen($password) > 72) $errors[] = 'Password must be at most 72 characters';
    if ($password !== $confirm_password) $errors[] = 'Passwords do not match';

    if (empty($errors)) {
        try {
            $stmt = $con->prepare('SELECT id FROM users WHERE email = ? OR username = ?');
            $stmt->bind_param('ss', $email, $username);
            $stmt->execute();
            if ($stmt->get_result()->fetch_assoc()) {
                $errors[] = 'Email or username already exists';
            }
        } catch (Exception $e) {
            error_log('Register check error: ' . $e->getMessage());
            $errors[] = 'Database error occurred';
        }
    }

    if (empty($errors)) {
        try {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $con->prepare('INSERT INTO users (username, email, password, currency) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('ssss', $username, $email, $hashed_password, $currency);
            $stmt->execute();

            logInUser($con->insert_id, $username, $email, $currency);
            header('Location: ../index.php');
            exit();
        } catch (mysqli_sql_exception $e) {
            // 1062 = duplicate key: someone registered the same email or username a moment ago
            if ($e->getCode() === 1062) {
                $errors[] = 'Email or username already exists';
            } else {
                error_log('Register error: ' . $e->getMessage());
                $errors[] = 'Database error occurred';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - FinanceTracker</title>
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
            <h1>Join FinanceTracker</h1>
            <p>Start tracking your money</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="errors">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken()); ?>">
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" maxlength="50" required autocomplete="username"
                       value="<?php echo htmlspecialchars(postedText('username')); ?>">
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" maxlength="100" required autocomplete="email"
                       value="<?php echo htmlspecialchars(postedText('email')); ?>">
            </div>

            <div class="form-group">
                <label for="currency">Currency</label>
                <select id="currency" name="currency">
                    <?php foreach (CURRENCIES as $code): ?>
                        <option value="<?php echo $code; ?>" <?php echo $code === $currency ? 'selected' : ''; ?>><?php echo $code; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" minlength="<?php echo MIN_PASSWORD_LENGTH; ?>" maxlength="72" required autocomplete="new-password">
                <small class="hint">At least <?php echo MIN_PASSWORD_LENGTH; ?> characters</small>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input type="password" id="confirm_password" name="confirm_password" maxlength="72" required autocomplete="new-password">
            </div>

            <button type="submit" class="btn">
                <i class="fas fa-user-plus"></i>
                Create Account
            </button>
        </form>

        <div class="auth-links">
            <p>Already have an account? <a href="login.php">Sign in here</a></p>
        </div>
    </main>
</body>
</html>
