-- Fresh install. If you already have the finance_tracker database from an
-- older version, run upgrade_v2.sql instead (it keeps your data).

CREATE DATABASE IF NOT EXISTS finance_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE finance_tracker;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'EGP',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Shared by all users. Each category belongs to income or to expenses.
CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    type ENUM('income', 'expense') NOT NULL DEFAULT 'expense',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- A goal's saved amount is the total of its 'savings' transactions
CREATE TABLE IF NOT EXISTS goals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    goal_name VARCHAR(255) NOT NULL,
    target_amount DECIMAL(10, 2) NOT NULL,
    target_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- type 'savings' is money put aside for a goal: it lowers the balance,
-- but it is not counted as spending
CREATE TABLE IF NOT EXISTS transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type ENUM('income', 'expense', 'savings') NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    description VARCHAR(255) NOT NULL,
    category_id INT NULL,
    goal_id INT NULL,
    date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    FOREIGN KEY (goal_id) REFERENCES goals(id) ON DELETE CASCADE,
    INDEX idx_transactions_user_date (user_id, date)
);

-- category_id NULL means the budget covers all expenses
CREATE TABLE IF NOT EXISTS budgets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    category_id INT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    period ENUM('weekly', 'monthly', 'yearly') NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
);

-- Failed logins, used to slow down password guessing
CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempts_email (email, attempted_at),
    INDEX idx_login_attempts_ip (ip, attempted_at)
);

-- Default categories (only adds missing ones, so this file is safe to run again)
INSERT INTO categories (name, type)
SELECT d.name, d.type FROM (
    SELECT 'Salary' AS name, 'income' AS type
    UNION ALL SELECT 'Freelance', 'income'
    UNION ALL SELECT 'Investments', 'income'
    UNION ALL SELECT 'Other Income', 'income'
    UNION ALL SELECT 'Food', 'expense'
    UNION ALL SELECT 'Shopping', 'expense'
    UNION ALL SELECT 'Transport', 'expense'
    UNION ALL SELECT 'Bills', 'expense'
    UNION ALL SELECT 'Entertainment', 'expense'
    UNION ALL SELECT 'Health', 'expense'
    UNION ALL SELECT 'Other', 'expense'
) AS d
WHERE NOT EXISTS (SELECT 1 FROM categories c WHERE c.name = d.name);
