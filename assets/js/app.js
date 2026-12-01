// Wait for page to load
document.addEventListener('DOMContentLoaded', function () {
    startApp();
});

// API endpoints
const API = {
    transactions: 'api/transactions.php',
    budgets: 'api/budget.php',
    goals: 'api/goals.php',
    categories: 'api/categories.php'
};

// Make text safe to put inside HTML
function escapeHtml(value) {
    const entities = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
    return String(value ?? '').replace(/[&<>"']/g, c => entities[c]);
}

// Send a change to the server, with the CSRF token
async function postData(url, formData) {
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content },
        body: formData
    });

    // Check if user needs to login
    if (response.status === 401) {
        window.location.href = 'auth/login.php';
    }

    const result = await response.json();
    if (result.error) {
        throw new Error(result.error);
    }
    return result;
}

// Show a YYYY-MM-DD date as that same day in every time zone
function formatDate(value) {
    const [year, month, day] = value.split('-').map(Number);
    return new Date(year, month - 1, day).toLocaleDateString();
}

// Run a save with the form's button turned off, so it can't be sent twice
async function saveOnce(form, save) {
    const button = form.querySelector('button[type="submit"]');
    if (button.disabled) return;

    button.disabled = true;
    try {
        await save();
    } finally {
        button.disabled = false;
    }
}

// Start the application
async function startApp() {
    window.appCategories = [];
    await loadAllData();
    setupButtons();
}

// Load all data from server
async function loadAllData() {
    try {
        // Get all data at once
        const [summary, transactions, budgets, goals, categories] = await Promise.all([
            fetchData(`${API.transactions}?action=summary`),
            fetchData(`${API.transactions}?action=get_transactions`),
            fetchData(`${API.budgets}?action=get_budgets`),
            fetchData(`${API.goals}?action=get_goals`),
            fetchData(`${API.categories}?action=get_categories`)
        ]);

        // Display the data, or say that it could not be loaded
        summary ? showSummary(summary) : showSummaryError();
        transactions ? showTransactions(transactions) : showSectionError('transaction');
        budgets ? showBudgets(budgets) : showSectionError('budget');
        goals ? showGoals(goals) : showSectionError('goal');

        // Save categories for forms
        if (categories) window.appCategories = categories;

        const allLoaded = summary && transactions && budgets && goals && categories;
        document.getElementById('loadError').hidden = Boolean(allLoaded);

    } catch (error) {
        console.error('Error loading data:', error);
        document.getElementById('loadError').hidden = false;
    }
}

// Fetch data from server
async function fetchData(url) {
    try {
        const response = await fetch(url);

        // Check if user needs to login
        if (response.status === 401) {
            window.location.href = 'auth/login.php';
            return null;
        }

        const data = await response.json();
        return data.error ? null : data;
    } catch (error) {
        console.error('Fetch error:', error);
        return null;
    }
}

// Show summary numbers
function showSummary(summary) {
    document.getElementById('totalBalance').textContent = `$${parseFloat(summary.net_income || 0).toFixed(2)}`;
    document.getElementById('totalIncome').textContent = `$${parseFloat(summary.total_income || 0).toFixed(2)}`;
    document.getElementById('totalExpenses').textContent = `$${parseFloat(summary.total_expenses || 0).toFixed(2)}`;
}

// Show that the totals could not be loaded
function showSummaryError() {
    ['totalBalance', 'totalIncome', 'totalExpenses'].forEach(function (id) {
        document.getElementById(id).textContent = '\u2014';
    });
}

// Show that a section could not be loaded
function showSectionError(type) {
    const container = findSectionContainer(type);
    if (container) {
        container.innerHTML = '<div class="empty-state"><i class="fas fa-exclamation-circle"></i><p>Could not load this section</p></div>';
    }
}

// Show transactions list
function showTransactions(transactions) {
    const container = findSectionContainer('transaction');
    if (!container) return;

    if (transactions.length === 0) {
        container.innerHTML = '<div class="empty-state"><i class="fas fa-receipt"></i><p>No transactions yet</p></div>';
        return;
    }

    let html = '<ul class="item-list">';
    transactions.forEach(function (t) {
        const sign = t.type === 'income' ? '+' : '-';
        const date = formatDate(t.date);

        html += `
            <li class="item-list-item">
                <div class="item-details">
                    <span class="item-description">${escapeHtml(t.description)}</span>
                    <span class="item-category">${escapeHtml(t.category_name)}</span>
                </div>
                <div class="item-info">
                    <span class="item-amount ${t.type}">${sign}$${parseFloat(t.amount).toFixed(2)}</span>
                    <span class="item-date">${date}</span>
                    <button class="btn-delete" data-id="${t.id}" data-type="transaction">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </li>
        `;
    });
    html += '</ul>';
    container.innerHTML = html;
}


function showBudgets(budgets) {
    const container = findSectionContainer('budget');
    if (!container) return;

    if (budgets.length === 0) {
        container.innerHTML = '<div class="empty-state"><i class="fas fa-chart-pie"></i><p>No budgets set</p></div>';
        return;
    }

    let html = '<ul class="item-list">';
    budgets.forEach(function (b) {
        const startDate = formatDate(b.start_date);
        const endDate = formatDate(b.end_date);
        const periodName = b.period.charAt(0).toUpperCase() + b.period.slice(1);

        // Simple spending display
        const budgetAmount = parseFloat(b.amount || 0);
        const spentAmount = parseFloat(b.spent_amount || 0);

        html += `
            <li class="item-list-item">
                <div class="item-details">
                    <span class="item-description">${periodName} Budget</span>
                    <span class="item-category">${startDate} - ${endDate}</span>
                    <div class="budget-spending">
                        Spent: $${spentAmount.toFixed(2)} of $${budgetAmount.toFixed(2)}
                    </div>
                </div>
                <div class="item-info">
                    <span class="item-amount">$${budgetAmount.toFixed(2)}</span>
                    <button class="btn-delete" data-id="${b.id}" data-type="budget">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </li>
        `;
    });
    html += '</ul>';
    container.innerHTML = html;
}

// Show goals list
function showGoals(goals) {
    const container = findSectionContainer('goal');
    if (!container) return;

    if (goals.length === 0) {
        container.innerHTML = '<div class="empty-state"><i class="fas fa-bullseye"></i><p>No goals created yet</p></div>';
        return;
    }

    let html = '<ul class="item-list">';
    goals.forEach(function (g) {
        const targetDate = formatDate(g.target_date);
        const current = parseFloat(g.current_amount).toFixed(2);
        const target = parseFloat(g.target_amount).toFixed(2);

        html += `
            <li class="item-list-item">
                <div class="item-details">
                    <span class="item-description">${escapeHtml(g.goal_name)}</span>
                    <span class="item-category">Target: ${targetDate}</span>
                </div>
                <div class="item-info">
                    <span class="item-amount">$${current} / $${target}</span>
                    <div class="item-actions">
                        <button class="btn-icon btn-contribute" data-id="${g.id}" data-name="${escapeHtml(g.goal_name)}">
                            <i class="fas fa-plus"></i>
                        </button>
                        <button class="btn-icon btn-delete" data-id="${g.id}" data-type="goal">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
            </li>
        `;
    });
    html += '</ul>';
    container.innerHTML = html;
}

// Find section container by type
function findSectionContainer(type) {
    const headers = document.querySelectorAll('section.content-section h2');

    for (let header of headers) {
        const text = header.textContent.toLowerCase();
        const isMatch = (type === 'transaction' && text.includes('transaction')) ||
            (type === 'budget' && text.includes('budget')) ||
            (type === 'goal' && text.includes('goal'));

        if (isMatch) {
            return header.closest('section').querySelector('.section-content');
        }
    }
    return null;
}

// Setup button clicks
function setupButtons() {
    document.getElementById('retryBtn').addEventListener('click', loadAllData);

    // Add buttons
    document.getElementById('addTransactionBtn').addEventListener('click', () => openForm('transaction'));
    document.getElementById('addBudgetBtn').addEventListener('click', () => openForm('budget'));
    document.getElementById('addSavingBtn').addEventListener('click', () => openForm('goal'));

    // Delete and contribute buttons
    document.querySelector('.content-sections').addEventListener('click', function (e) {
        // Delete button clicked
        if (e.target.closest('.btn-delete')) {
            const btn = e.target.closest('.btn-delete');
            const id = btn.dataset.id;
            const type = btn.dataset.type;
            deleteItem(id, type);
        }

        // Contribute button clicked
        if (e.target.closest('.btn-contribute')) {
            const btn = e.target.closest('.btn-contribute');
            const id = btn.dataset.id;
            const name = btn.dataset.name;
            openContributeForm(id, name);
        }
    });
}

// Open form modal
function openForm(type) {
    const modal = document.getElementById('modalContainer');
    const categoryOptions = window.appCategories.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');

    const forms = {
        transaction: `
            <h2>Add New Transaction</h2>
            <form id="addTransactionForm">
                <div class="form-group">
                    <label>Description</label>
                    <input type="text" name="description" maxlength="255" required>
                </div>
                <div class="form-group">
                    <label>Amount</label>
                    <input type="number" name="amount" step="0.01" min="0.01" max="99999999.99" required>
                </div>
                <div class="form-group">
                    <label>Type</label>
                    <select name="type">
                        <option value="income">Income</option>
                        <option value="expense">Expense</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Category</label>
                    <select name="category_id">${categoryOptions}</select>
                </div>
                <div class="form-group">
                    <label>Date</label>
                    <input type="date" name="date" required>
                </div>
                <button type="submit" class="btn btn-primary">Add Transaction</button>
            </form>
        `,
        budget: `
            <h2>Set New Budget</h2>
            <form id="addBudgetForm">
                <div class="form-group">
                    <label>Amount</label>
                    <input type="number" name="amount" step="0.01" min="0.01" max="99999999.99" required>
                </div>
                <div class="form-group">
                    <label>Period</label>
                    <select name="period">
                        <option value="weekly">Weekly</option>
                        <option value="monthly">Monthly</option>
                        <option value="yearly">Yearly</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Start Date</label>
                    <input type="date" name="start_date" required>
                </div>
                <div class="form-group">
                    <label>End Date</label>
                    <input type="date" name="end_date" required>
                </div>
                <button type="submit" class="btn btn-info">Set Budget</button>
            </form>
        `,
        goal: `
            <h2>Create New Goal</h2>
            <form id="addGoalForm">
                <div class="form-group">
                    <label>Goal Name</label>
                    <input type="text" name="goal_name" maxlength="255" required>
                </div>
                <div class="form-group">
                    <label>Target Amount</label>
                    <input type="number" name="target_amount" step="0.01" min="0.01" max="99999999.99" required>
                </div>
                <div class="form-group">
                    <label>Target Date</label>
                    <input type="date" name="target_date" required>
                </div>
                <button type="submit" class="btn btn-success">Create Goal</button>
            </form>
        `
    };

    modal.innerHTML = `
        <div class="modal active">
            <div class="modal-content">
                <span class="close">&times;</span>
                ${forms[type]}
            </div>
        </div>
    `;

    // Setup close button
    modal.querySelector('.close').addEventListener('click', closeForm);

    // Setup form submit
    modal.querySelector('form').addEventListener('submit', function (e) {
        e.preventDefault();
        saveOnce(e.target, () => submitForm(e.target, type));
    });
}

// Open contribute form
function openContributeForm(goalId, goalName) {
    const modal = document.getElementById('modalContainer');

    modal.innerHTML = `
        <div class="modal active">
            <div class="modal-content">
                <span class="close">&times;</span>
                <h2>Contribute to "${escapeHtml(goalName)}"</h2>
                <form id="addContributionForm">
                    <input type="hidden" name="goal_id" value="${goalId}">
                    <div class="form-group">
                        <label>Amount</label>
                        <input type="number" name="amount" step="0.01" min="0.01" max="99999999.99" required placeholder="0.00">
                    </div>
                    <button type="submit" class="btn btn-success">Save Contribution</button>
                </form>
            </div>
        </div>
    `;

    modal.querySelector('.close').addEventListener('click', closeForm);
    modal.querySelector('form').addEventListener('submit', function (e) {
        e.preventDefault();
        saveOnce(e.target, () => submitContribution(e.target));
    });
}

// Close form modal
function closeForm() {
    const modal = document.getElementById('modalContainer');
    if (modal) {
        modal.innerHTML = '';
    }
}

// Submit form data
async function submitForm(form, type) {
    const formData = new FormData(form);

    // Add action based on type
    const actions = {
        transaction: 'add_transaction',
        budget: 'add_budget',
        goal: 'add_goal'
    };

    const urls = {
        transaction: API.transactions,
        budget: API.budgets,
        goal: API.goals
    };

    formData.append('action', actions[type]);

    try {
        await postData(urls[type], formData);

        closeForm();
        await loadAllData(); // Refresh data

    } catch (error) {
        console.error('Form error:', error);
        alert(`Error: ${error.message}`);
    }
}

// Submit contribution
async function submitContribution(form) {
    const formData = new FormData(form);
    formData.append('action', 'add_contribution');

    try {
        await postData(API.goals, formData);

        closeForm();
        await loadAllData(); // Refresh data

    } catch (error) {
        console.error('Contribution error:', error);
        alert(`Error: ${error.message}`);
    }
}

// Delete item
async function deleteItem(id, type) {
    if (!confirm(`Are you sure you want to delete this ${type}?`)) {
        return;
    }

    try {
        const urls = {
            transaction: API.transactions,
            budget: API.budgets,
            goal: API.goals
        };

        const formData = new FormData();
        formData.append('action', `delete_${type}`);
        formData.append('id', id);
        await postData(urls[type], formData);

        await loadAllData(); // Refresh data

    } catch (error) {
        console.error(`Delete error:`, error);
        alert(`Error: ${error.message}`);
    }
}
