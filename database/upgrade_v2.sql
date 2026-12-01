-- Upgrades a finance_tracker database made by the first version of the app.
-- Run it ONCE (for example in phpMyAdmin's SQL tab). Your data is kept.
-- Back up the database first (phpMyAdmin > Export) to be safe.

USE finance_tracker;

-- 1. Each user picks a currency
ALTER TABLE users ADD COLUMN currency CHAR(3) NOT NULL DEFAULT 'EGP' AFTER password;

-- 2. Categories belong to income or to expenses
ALTER TABLE categories ADD COLUMN type ENUM('income', 'expense') NOT NULL DEFAULT 'expense' AFTER name;
UPDATE categories SET type = 'income' WHERE name IN ('Salary', 'Freelance', 'Investments');
INSERT INTO categories (name, type)
SELECT 'Other Income', 'income' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE name = 'Other Income');

-- 3. Goal contributions become 'savings' instead of expenses
ALTER TABLE transactions
    MODIFY type ENUM('income', 'expense', 'savings') NOT NULL,
    ADD COLUMN goal_id INT NULL AFTER category_id,
    ADD CONSTRAINT fk_transactions_goal FOREIGN KEY (goal_id) REFERENCES goals(id) ON DELETE CASCADE,
    ADD INDEX idx_transactions_user_date (user_id, date);

-- The old version saved contributions as uncategorised expenses with this description
UPDATE transactions t
JOIN goals g
  ON g.user_id = t.user_id
 AND t.description = LEFT(CONCAT('Contribution to goal: ', g.goal_name), 255)
SET t.type = 'savings', t.goal_id = g.id
WHERE t.type = 'expense' AND t.category_id IS NULL;

-- A goal's saved amount is now worked out from its savings transactions.
-- If a goal holds more than its contributions explain, record the difference
-- as a starting amount so nothing is lost.
INSERT INTO transactions (user_id, type, amount, description, goal_id, date)
SELECT g.user_id, 'savings', g.current_amount - COALESCE(s.saved, 0),
       'Starting amount', g.id, DATE(g.created_at)
FROM goals g
LEFT JOIN (
    SELECT goal_id, SUM(amount) AS saved
    FROM transactions WHERE type = 'savings' GROUP BY goal_id
) s ON s.goal_id = g.id
WHERE g.current_amount > COALESCE(s.saved, 0);

ALTER TABLE goals DROP COLUMN current_amount;

-- 4. Budgets can be limited to one category (NULL = all expenses)
ALTER TABLE budgets
    ADD COLUMN category_id INT NULL AFTER user_id,
    ADD CONSTRAINT fk_budgets_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE;

-- 5. Failed logins, used to slow down password guessing
CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempts_email (email, attempted_at),
    INDEX idx_login_attempts_ip (ip, attempted_at)
);
