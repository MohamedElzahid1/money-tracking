// FinanceTracker dashboard

const API = {
    transactions: 'api/transactions.php',
    budgets: 'api/budget.php',
    goals: 'api/goals.php',
    categories: 'api/categories.php',
    settings: 'api/settings.php',
    export: 'api/export.php'
};

const PAGE_SIZE = 20;

// Chart colours come from the active theme (theme.css), so they switch with it
function themeColor(name) {
    return getComputedStyle(document.documentElement).getPropertyValue(`--${name}`).trim();
}

const state = {
    categories: [],
    transactions: [],
    transactionsTotal: 0,
    filters: { q: '', month: '', type: '', category: '' },
    lastStats: null,
    budgets: [],
    goals: [],
    charts: {}
};

document.addEventListener('DOMContentLoaded', function () {
    setupEvents();
    loadAllData();
});

/* ---------- Helpers ---------- */

function metaContent(name) {
    const tag = document.querySelector(`meta[name="${name}"]`);
    return tag ? tag.content : '';
}

const moneyFormat = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: metaContent('currency') || 'EGP'
});

function money(value) {
    return moneyFormat.format(Number(value) || 0);
}

// Short form for chart axes, e.g. EGP 20K
const shortMoneyFormat = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: metaContent('currency') || 'EGP',
    notation: 'compact',
    maximumFractionDigits: 1
});

function shortMoney(value) {
    return shortMoneyFormat.format(Number(value) || 0);
}

// Make text safe to put inside HTML
function escapeHtml(value) {
    const entities = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
    return String(value ?? '').replace(/[&<>"']/g, c => entities[c]);
}

// Dates are handled as YYYY-MM-DD text in the user's own time zone
function isoDate(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function todayIso() {
    return isoDate(new Date());
}

function parseIso(value) {
    const [year, month, day] = value.split('-').map(Number);
    return new Date(year, month - 1, day);
}

function formatDate(value) {
    return parseIso(value).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
}

function formatMonth(value) {
    const [year, month] = value.split('-').map(Number);
    return new Date(year, month - 1, 1).toLocaleDateString(undefined, { month: 'short', year: 'numeric' });
}

function daysBetween(fromIso, toIso) {
    return Math.round((parseIso(toIso) - parseIso(fromIso)) / 86400000);
}

// Same rule as budgetEndDate() in api/budget.php, used to preview the end date
function budgetEndDate(start, period) {
    const date = parseIso(start);
    if (period === 'weekly') {
        date.setDate(date.getDate() + 6);
        return isoDate(date);
    }
    const months = period === 'monthly' ? 1 : 12;
    const target = new Date(date.getFullYear(), date.getMonth() + months, 1);
    const lastDay = new Date(target.getFullYear(), target.getMonth() + 1, 0).getDate();
    target.setDate(Math.min(date.getDate(), lastDay) - 1);
    return isoDate(target);
}

/* ---------- Talking to the server ---------- */

// Fetch JSON. Throws an Error with a readable message if anything goes wrong,
// including when the server sends back an HTML error page instead of JSON.
async function request(url, options = {}) {
    const response = await fetch(url, options);

    if (response.status === 401) {
        window.location.href = 'auth/login.php';
        throw new Error('Please log in again');
    }

    let data;
    try {
        data = await response.json();
    } catch (e) {
        throw new Error(response.ok
            ? 'The server sent an unexpected response.'
            : `The server had a problem (error ${response.status}).`);
    }

    if (!response.ok || data.error) {
        throw new Error(data.error || `Request failed (error ${response.status})`);
    }
    return data;
}

function postData(url, formData) {
    return request(url, {
        method: 'POST',
        headers: { 'X-CSRF-Token': metaContent('csrf-token') },
        body: formData
    });
}

function formFrom(object) {
    const formData = new FormData();
    Object.entries(object).forEach(([key, value]) => formData.append(key, value));
    return formData;
}

/* ---------- Loading ---------- */

// keepLoaded: reload as many transactions as are already shown,
// so the list doesn't jump back to the first page after a change
async function loadAllData(keepLoaded = false) {
    const results = await Promise.allSettled([
        request(`${API.transactions}?action=summary`),
        request(`${API.categories}?action=get_categories`),
        request(`${API.budgets}?action=get_budgets`),
        request(`${API.goals}?action=get_goals`),
        request(`${API.transactions}?action=stats`),
        loadTransactions(false, keepLoaded)
    ]);
    const [summary, categories, budgets, goals, stats, transactions] = results;

    if (summary.status === 'fulfilled') showSummary(summary.value); else showSummaryError();

    if (categories.status === 'fulfilled') {
        state.categories = categories.value;
        fillCategoryFilter();
    }

    if (budgets.status === 'fulfilled') {
        state.budgets = budgets.value;
        showBudgets();
    } else {
        showSectionError('budgetsList');
    }

    if (goals.status === 'fulfilled') {
        state.goals = goals.value;
        showGoals();
    } else {
        showSectionError('goalsList');
    }

    if (stats.status === 'fulfilled') showCharts(stats.value); else showSectionError('categoryChartBox');

    if (transactions.status === 'rejected') showSectionError('transactionsList');

    const failed = results.filter(r => r.status === 'rejected');
    failed.forEach(r => console.error('Loading error:', r.reason));
    document.getElementById('loadError').hidden = failed.length === 0;
}

// Load the first page of transactions, or the next page if append is true
async function loadTransactions(append, keepLoaded = false) {
    const offset = append ? state.transactions.length : 0;
    const limit = keepLoaded ? Math.min(100, Math.max(PAGE_SIZE, state.transactions.length)) : PAGE_SIZE;
    const params = new URLSearchParams({ action: 'get_transactions', limit, offset });
    Object.entries(state.filters).forEach(([key, value]) => {
        if (value) params.set(key, value);
    });

    const page = await request(`${API.transactions}?${params}`);
    state.transactions = append ? state.transactions.concat(page.items) : page.items;
    state.transactionsTotal = page.total;
    showTransactions();
}

// Reload everything that a change to the data can affect
function refresh() {
    return loadAllData(true);
}

/* ---------- Summary ---------- */

function showSummary(summary) {
    document.getElementById('totalBalance').textContent = money(summary.balance);
    document.getElementById('totalIncome').textContent = money(summary.total_income);
    document.getElementById('totalExpenses').textContent = money(summary.total_expenses);
    document.getElementById('totalSaved').textContent = money(summary.total_saved);
}

function showSummaryError() {
    ['totalBalance', 'totalIncome', 'totalExpenses', 'totalSaved'].forEach(function (id) {
        document.getElementById(id).textContent = '—';
    });
}

function showSectionError(containerId) {
    const container = document.getElementById(containerId);
    if (container) {
        container.innerHTML = '<div class="empty-state"><i class="fas fa-exclamation-circle"></i><p>Could not load this section</p></div>';
    }
}

/* ---------- Transactions ---------- */

function fillCategoryFilter() {
    const select = document.getElementById('filterCategory');
    const current = select.value;
    const group = (type, label) => {
        const options = state.categories
            .filter(c => c.type === type)
            .map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`)
            .join('');
        return `<optgroup label="${label}">${options}</optgroup>`;
    };
    select.innerHTML = '<option value="">All categories</option>'
        + '<option value="none">General (no category)</option>'
        + group('income', 'Income') + group('expense', 'Expenses');
    select.value = current;
}

function hasFilters() {
    return Object.values(state.filters).some(Boolean);
}

function showTransactions() {
    const container = document.getElementById('transactionsList');
    const footer = document.getElementById('transactionsFooter');
    const items = state.transactions;

    if (items.length === 0) {
        const message = hasFilters() ? 'No transactions match these filters' : 'No transactions yet';
        container.innerHTML = `<div class="empty-state"><i class="fas fa-receipt"></i><p>${message}</p></div>`;
        footer.hidden = true;
        return;
    }

    container.innerHTML = '<ul class="item-list">' + items.map(transactionHtml).join('') + '</ul>';

    footer.hidden = false;
    document.getElementById('transactionsCount').textContent =
        `Showing ${items.length} of ${state.transactionsTotal}`;
    document.getElementById('loadMoreBtn').hidden = items.length >= state.transactionsTotal;
}

function transactionHtml(t) {
    const isSavings = t.type === 'savings';
    const sign = t.type === 'income' ? '+' : '−';
    const description = isSavings
        ? `Saved for ${escapeHtml(t.goal_name || 'a goal')}`
        : escapeHtml(t.description);
    const category = isSavings
        ? '<i class="fas fa-piggy-bank"></i> Savings'
        : escapeHtml(t.category_name);

    return `
        <li class="item-list-item">
            <div class="item-details">
                <span class="item-description">${description}</span>
                <span class="item-category">${category}</span>
            </div>
            <div class="item-info">
                <span class="item-amount ${escapeHtml(t.type)}">${sign}${money(t.amount)}</span>
                <span class="item-date">${formatDate(t.date)}</span>
                <div class="item-actions">
                    <button class="btn-icon btn-edit" type="button" data-kind="transaction" data-id="${Number(t.id)}" aria-label="Edit">
                        <i class="fas fa-pen"></i>
                    </button>
                    <button class="btn-icon btn-delete" type="button" data-kind="transaction" data-id="${Number(t.id)}" aria-label="Delete">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </div>
        </li>`;
}

/* ---------- Budgets ---------- */

function showBudgets() {
    const container = document.getElementById('budgetsList');

    if (state.budgets.length === 0) {
        container.innerHTML = '<div class="empty-state"><i class="fas fa-chart-pie"></i><p>No budgets set</p></div>';
        return;
    }

    const today = todayIso();
    container.innerHTML = '<ul class="item-list">' + state.budgets.map(b => {
        const amount = parseFloat(b.amount);
        const spent = parseFloat(b.spent_amount);
        const ratio = amount > 0 ? spent / amount : 0;
        const periodName = b.period.charAt(0).toUpperCase() + b.period.slice(1);

        let status;
        if (ratio > 1) {
            status = { cls: 'over', icon: 'fa-circle-exclamation', text: `Over by ${money(spent - amount)}` };
        } else if (ratio >= 0.8) {
            status = { cls: 'warning', icon: 'fa-triangle-exclamation', text: `${money(amount - spent)} left` };
        } else {
            status = { cls: 'good', icon: 'fa-circle-check', text: `${money(amount - spent)} left` };
        }

        let timing = '';
        if (today < b.start_date) timing = '<span class="tag">Upcoming</span>';
        else if (today > b.end_date) timing = '<span class="tag">Ended</span>';
        else timing = `<span class="tag tag-active">${daysBetween(today, b.end_date) + 1} days left</span>`;

        return `
            <li class="item-list-item item-with-progress">
                <div class="item-row">
                    <div class="item-details">
                        <span class="item-description">${periodName} budget: ${escapeHtml(b.category_name)} ${timing}</span>
                        <span class="item-category">${formatDate(b.start_date)} – ${formatDate(b.end_date)}</span>
                    </div>
                    <div class="item-info">
                        <div class="item-actions">
                            <button class="btn-icon btn-edit" type="button" data-kind="budget" data-id="${Number(b.id)}" aria-label="Edit">
                                <i class="fas fa-pen"></i>
                            </button>
                            <button class="btn-icon btn-delete" type="button" data-kind="budget" data-id="${Number(b.id)}" aria-label="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
                ${progressBar(ratio, status.cls)}
                <div class="progress-text">
                    <span>Spent ${money(spent)} of ${money(amount)} (${Math.round(ratio * 100)}%)</span>
                    <span class="status status-${status.cls}"><i class="fas ${status.icon}"></i> ${status.text}</span>
                </div>
            </li>`;
    }).join('') + '</ul>';
}

function progressBar(ratio, cls) {
    const percent = Math.min(100, Math.max(0, ratio * 100));
    return `
        <div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${Math.round(ratio * 100)}">
            <div class="progress-fill progress-${cls}" style="width: ${percent}%"></div>
        </div>`;
}

/* ---------- Goals ---------- */

function showGoals() {
    const container = document.getElementById('goalsList');

    if (state.goals.length === 0) {
        container.innerHTML = '<div class="empty-state"><i class="fas fa-bullseye"></i><p>No goals created yet</p></div>';
        return;
    }

    const today = todayIso();
    container.innerHTML = '<ul class="item-list">' + state.goals.map(g => {
        const current = parseFloat(g.current_amount);
        const target = parseFloat(g.target_amount);
        const ratio = target > 0 ? current / target : 0;
        const done = current >= target;
        const daysLeft = daysBetween(today, g.target_date);

        let status;
        if (done) status = { cls: 'good', icon: 'fa-trophy', text: 'Goal reached' };
        else if (daysLeft < 0) status = { cls: 'over', icon: 'fa-circle-exclamation', text: 'Target date passed' };
        else status = { cls: 'neutral', icon: 'fa-hourglass-half', text: `${daysLeft} days left · ${money(target - current)} to go` };

        return `
            <li class="item-list-item item-with-progress">
                <div class="item-row">
                    <div class="item-details">
                        <span class="item-description">${escapeHtml(g.goal_name)}</span>
                        <span class="item-category">By ${formatDate(g.target_date)}</span>
                    </div>
                    <div class="item-info">
                        <div class="item-actions">
                            ${done ? '' : `<button class="btn-icon btn-contribute" type="button" data-id="${Number(g.id)}" aria-label="Add money">
                                <i class="fas fa-plus"></i>
                            </button>`}
                            <button class="btn-icon btn-edit" type="button" data-kind="goal" data-id="${Number(g.id)}" aria-label="Edit">
                                <i class="fas fa-pen"></i>
                            </button>
                            <button class="btn-icon btn-delete" type="button" data-kind="goal" data-id="${Number(g.id)}" aria-label="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
                ${progressBar(ratio, done ? 'good' : 'goal')}
                <div class="progress-text">
                    <span>${money(current)} of ${money(target)} (${Math.round(ratio * 100)}%)</span>
                    <span class="status status-${status.cls}"><i class="fas ${status.icon}"></i> ${status.text}</span>
                </div>
            </li>`;
    }).join('') + '</ul>';
}

/* ---------- Charts ---------- */

function showCharts(stats) {
    state.lastStats = stats;
    showChartTable(stats);

    if (typeof Chart === 'undefined') {
        ['categoryChartBox', 'monthChartBox'].forEach(id => {
            document.getElementById(id).innerHTML =
                '<div class="empty-state small"><p>Charts could not load. Check your internet connection.</p></div>';
        });
        return;
    }

    Object.values(state.charts).forEach(chart => chart.destroy());
    state.charts = {};

    const colors = {
        income: themeColor('income'),
        expenses: themeColor('expense'),
        savings: themeColor('savings'),
        surface: themeColor('surface')
    };
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.color = themeColor('text-secondary');

    const tooltipMoney = { callbacks: { label: ctx => `${ctx.dataset.label || ''}${ctx.dataset.label ? ': ' : ''}${money(ctx.parsed.x ?? ctx.parsed.y)}` } };
    const grid = { color: themeColor('chart-grid') };

    // Spending by category: one colour, longest bar first
    const categoryBox = document.getElementById('categoryChartBox');
    if (stats.by_category.length === 0) {
        categoryBox.innerHTML = '<div class="empty-state small"><i class="fas fa-chart-bar" aria-hidden="true"></i><p>No expenses this month</p></div>';
        categoryBox.style.height = '';
    } else {
        categoryBox.innerHTML = '<canvas id="categoryChart" role="img" aria-label="Spending by category this month"></canvas>';
        categoryBox.style.height = `${Math.max(160, stats.by_category.length * 36 + 40)}px`;
        state.charts.category = new Chart(document.getElementById('categoryChart'), {
            type: 'bar',
            data: {
                labels: stats.by_category.map(r => r.category),
                datasets: [{
                    data: stats.by_category.map(r => Number(r.total)),
                    backgroundColor: colors.expenses,
                    borderRadius: 4,
                    borderSkipped: 'start',
                    maxBarThickness: 22
                }]
            },
            options: {
                indexAxis: 'y',
                maintainAspectRatio: false,
                plugins: { legend: { display: false }, tooltip: tooltipMoney },
                scales: {
                    x: { beginAtZero: true, grid, ticks: { callback: v => shortMoney(v), maxTicksLimit: 6, maxRotation: 0 } },
                    y: { grid: { display: false } }
                }
            }
        });
    }

    // Last 6 months: income, expenses and savings side by side
    state.charts.month = new Chart(document.getElementById('monthChart'), {
        type: 'bar',
        data: {
            labels: stats.by_month.map(r => {
                const [year, month] = r.month.split('-').map(Number);
                return [new Date(year, month - 1, 1).toLocaleDateString(undefined, { month: 'short' }), String(year)];
            }),
            datasets: [
                { label: 'Income', data: stats.by_month.map(r => Number(r.income)), backgroundColor: colors.income },
                { label: 'Expenses', data: stats.by_month.map(r => Number(r.expenses)), backgroundColor: colors.expenses },
                { label: 'Savings', data: stats.by_month.map(r => Number(r.savings)), backgroundColor: colors.savings }
            ].map(d => ({ ...d, borderRadius: 4, borderSkipped: 'start', borderColor: colors.surface, borderWidth: 1, maxBarThickness: 18 }))
        },
        options: {
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { position: 'top', align: 'start', labels: { boxWidth: 12, boxHeight: 12, useBorderRadius: true, borderRadius: 2 } },
                tooltip: tooltipMoney
            },
            scales: {
                x: { grid: { display: false } },
                y: { beginAtZero: true, grid, ticks: { callback: v => shortMoney(v), maxTicksLimit: 6 } }
            }
        }
    });
}

// The same numbers as the charts, for screen readers and for reading exact values
function showChartTable(stats) {
    const rows = stats.by_month.map(r => `
        <tr><td>${formatMonth(r.month)}</td><td>${money(r.income)}</td><td>${money(r.expenses)}</td><td>${money(r.savings)}</td></tr>`).join('');
    const categoryRows = stats.by_category.map(r => `
        <tr><td>${escapeHtml(r.category)}</td><td>${money(r.total)}</td></tr>`).join('')
        || '<tr><td colspan="2">No expenses this month</td></tr>';

    document.getElementById('chartTable').innerHTML = `
        <table>
            <caption>Spending by category, this month</caption>
            <thead><tr><th>Category</th><th>Spent</th></tr></thead>
            <tbody>${categoryRows}</tbody>
        </table>
        <table>
            <caption>Last 6 months</caption>
            <thead><tr><th>Month</th><th>Income</th><th>Expenses</th><th>Savings</th></tr></thead>
            <tbody>${rows}</tbody>
        </table>`;
}

/* ---------- Events ---------- */

function setupEvents() {
    document.getElementById('retryBtn').addEventListener('click', loadAllData);

    document.getElementById('addTransactionBtn').addEventListener('click', () => openTransactionForm());
    document.getElementById('addBudgetBtn').addEventListener('click', () => openBudgetForm());
    document.getElementById('addGoalBtn').addEventListener('click', () => openGoalForm());

    document.getElementById('loadMoreBtn').addEventListener('click', async function () {
        this.disabled = true;
        try {
            await loadTransactions(true);
        } catch (error) {
            showToast(error.message, true);
        } finally {
            this.disabled = false;
        }
    });

    // Filters
    fillMonthFilter();
    const filterInputs = { filterMonth: 'month', filterType: 'type', filterCategory: 'category' };
    Object.entries(filterInputs).forEach(([id, key]) => {
        document.getElementById(id).addEventListener('change', function () {
            state.filters[key] = this.value;
            applyFilters();
        });
    });

    // Search waits until typing pauses, so it doesn't send a request per key
    let searchTimer;
    document.getElementById('filterSearch').addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.filters.q = this.value.trim();
            applyFilters();
        }, 300);
    });

    document.getElementById('clearFilters').addEventListener('click', function () {
        state.filters = { q: '', month: '', type: '', category: '' };
        ['filterSearch', ...Object.keys(filterInputs)].forEach(id => { document.getElementById(id).value = ''; });
        applyFilters();
    });

    // Redraw the charts in the new theme's colours
    document.addEventListener('themechange', () => {
        if (state.lastStats) showCharts(state.lastStats);
    });

    // Edit, delete and contribute buttons in all lists
    document.querySelector('.layout').addEventListener('click', function (e) {
        const button = e.target.closest('button[data-id]');
        if (!button) return;
        const id = Number(button.dataset.id);

        if (button.classList.contains('btn-delete')) deleteItem(button.dataset.kind, id);
        else if (button.classList.contains('btn-edit')) editItem(button.dataset.kind, id);
        else if (button.classList.contains('btn-contribute')) openContributeForm(id);
    });

    // Currency
    document.getElementById('currencySelect')?.addEventListener('change', async function () {
        try {
            await postData(API.settings, formFrom({ action: 'update_currency', currency: this.value }));
            window.location.reload();
        } catch (error) {
            showToast(error.message, true);
        }
    });

    // Close forms with Escape or by clicking outside them
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') closeForm();
        if (e.key === 'Tab') keepFocusInModal(e);
    });
    document.getElementById('modalContainer').addEventListener('click', e => {
        if (e.target.classList.contains('modal')) closeForm();
    });
}

async function applyFilters() {
    updateExportLink();
    try {
        await loadTransactions(false);
    } catch (error) {
        showSectionError('transactionsList');
        console.error(error);
    }
}

// The CSV export uses the same filters as the list
function updateExportLink() {
    const params = new URLSearchParams();
    Object.entries(state.filters).forEach(([key, value]) => {
        if (value) params.set(key, value);
    });
    const query = params.toString();
    document.getElementById('exportBtn').href = API.export + (query ? `?${query}` : '');
}

// The last 24 months, newest first
function fillMonthFilter() {
    const select = document.getElementById('filterMonth');
    const now = new Date();
    for (let i = 0; i < 24; i++) {
        const date = new Date(now.getFullYear(), now.getMonth() - i, 1);
        const value = isoDate(date).slice(0, 7);
        select.insertAdjacentHTML('beforeend',
            `<option value="${value}">${date.toLocaleDateString(undefined, { month: 'long', year: 'numeric' })}</option>`);
    }
}

/* ---------- Forms ---------- */

let focusBeforeModal = null;

// Show a form in a pop-up. fields is HTML; onSubmit gets the FormData.
// Its message is shown as a toast when it succeeds.
function openModal(title, fields, submitLabel, successMessage, onSubmit) {
    const modal = document.getElementById('modalContainer');
    if (!modal.innerHTML) focusBeforeModal = document.activeElement;
    modal.innerHTML = `
        <div class="modal active">
            <div class="modal-content" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
                <button type="button" class="close" aria-label="Close">&times;</button>
                <h2 id="modalTitle">${title}</h2>
                <form>
                    ${fields}
                    <button type="submit" class="btn btn-primary">${submitLabel}</button>
                </form>
            </div>
        </div>`;

    modal.querySelector('.close').addEventListener('click', closeForm);
    const form = modal.querySelector('form');
    linkLabels(form);
    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        if (button.disabled) return;

        button.disabled = true;
        try {
            await onSubmit(new FormData(form));
            const opener = describeButton(focusBeforeModal);
            closeForm();
            showToast(successMessage);
            await refresh();
            refocus(opener);
        } catch (error) {
            console.error('Form error:', error);
            showToast(error.message, true);
        } finally {
            button.disabled = false;
        }
    });

    const firstInput = form.querySelector('input:not([type="hidden"]), select');
    if (firstInput) firstInput.focus();
    return form;
}

function closeForm() {
    const modal = document.getElementById('modalContainer');
    if (!modal.innerHTML) return;
    modal.innerHTML = '';
    // Put keyboard focus back on the button that opened the pop-up
    if (focusBeforeModal && document.body.contains(focusBeforeModal)) focusBeforeModal.focus();
    focusBeforeModal = null;
}

// The list is redrawn after a change, which replaces the button that opened
// a pop-up. These find the same button again so keyboard focus isn't lost.
function describeButton(el) {
    if (!el || !el.dataset || !el.dataset.id) return el && el.id ? { id: el.id } : null;
    return { kind: el.dataset.kind, id: el.dataset.id, cls: [...el.classList].find(c => c.startsWith('btn-') && c !== 'btn-icon') };
}

function refocus(target) {
    if (!target) return;
    const el = target.kind || target.cls
        ? document.querySelector(`.${target.cls}[data-id="${target.id}"]${target.kind ? `[data-kind="${target.kind}"]` : ''}`)
        : document.getElementById(target.id);
    if (el) el.focus();
}

// Connect each label to its field, so clicking the label focuses the field
// and screen readers read the label
let fieldCounter = 0;
function linkLabels(form) {
    form.querySelectorAll('.form-group').forEach(group => {
        const label = group.querySelector('label');
        const field = group.querySelector('input, select');
        if (!label || !field) return;
        field.id = field.id || `field-${++fieldCounter}`;
        label.htmlFor = field.id;
        const hint = group.querySelector('.hint');
        if (hint) {
            hint.id = hint.id || `${field.id}-hint`;
            field.setAttribute('aria-describedby', hint.id);
        }
    });
}

// While a pop-up is open, Tab cycles through its controls instead of the page behind it
function keepFocusInModal(e) {
    const dialog = document.querySelector('#modalContainer .modal-content');
    if (!dialog) return;
    const focusable = [...dialog.querySelectorAll('button, input, select, a[href]')].filter(el => !el.disabled);
    if (focusable.length === 0) return;
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
    } else if (!dialog.contains(document.activeElement)) {
        e.preventDefault();
        first.focus();
    }
}

// A small message in the corner that disappears by itself
function showToast(message, isError = false) {
    const region = document.getElementById('toastRegion');
    const toast = document.createElement('div');
    toast.className = 'toast' + (isError ? ' toast-error' : '');
    toast.innerHTML = `<i class="fas ${isError ? 'fa-circle-exclamation' : 'fa-circle-check'}" aria-hidden="true"></i><span></span>`;
    toast.querySelector('span').textContent = message;
    region.appendChild(toast);
    setTimeout(() => toast.remove(), isError ? 6000 : 3500);
}

// A styled replacement for confirm(). Resolves to true if the user confirms.
function confirmDialog(title, message, confirmLabel) {
    return new Promise(resolve => {
        const modal = document.getElementById('modalContainer');
        focusBeforeModal = document.activeElement;
        modal.innerHTML = `
            <div class="modal active">
                <div class="modal-content" role="alertdialog" aria-modal="true" aria-labelledby="modalTitle" aria-describedby="modalMessage">
                    <h2 id="modalTitle">${title}</h2>
                    <p id="modalMessage" class="form-note"></p>
                    <div class="modal-actions">
                        <button type="button" class="btn btn-secondary" data-answer="no">Cancel</button>
                        <button type="button" class="btn btn-danger" data-answer="yes">${confirmLabel}</button>
                    </div>
                </div>
            </div>`;
        modal.querySelector('#modalMessage').textContent = message;

        const finish = answer => {
            observer.disconnect();
            closeForm();
            resolve(answer);
        };
        modal.querySelector('[data-answer="no"]').addEventListener('click', () => finish(false));
        modal.querySelector('[data-answer="yes"]').addEventListener('click', () => finish(true));
        // Closing it any other way (Escape, clicking outside) counts as Cancel
        const observer = new MutationObserver(() => {
            if (!modal.innerHTML) {
                observer.disconnect();
                resolve(false);
            }
        });
        observer.observe(modal, { childList: true });
        modal.querySelector('[data-answer="no"]').focus();
    });
}

// Category options for one type, with a "no category" choice first
function categoryOptions(type, selectedId, noneLabel) {
    const options = state.categories
        .filter(c => c.type === type)
        .map(c => `<option value="${c.id}" ${String(c.id) === String(selectedId) ? 'selected' : ''}>${escapeHtml(c.name)}</option>`)
        .join('');
    return `<option value="">${noneLabel}</option>${options}`;
}

const amountInput = (name, value) =>
    `<input type="number" name="${name}" step="0.01" min="0.01" max="99999999.99" required value="${value ?? ''}">`;

function openTransactionForm(t) {
    const editing = Boolean(t);

    // A goal contribution only has an amount and a date
    if (editing && t.type === 'savings') {
        openModal(`Edit contribution to ${escapeHtml(t.goal_name || 'goal')}`, `
            <div class="form-group"><label>Amount</label>${amountInput('amount', t.amount)}</div>
            <div class="form-group"><label>Date</label><input type="date" name="date" required value="${escapeHtml(t.date)}"></div>`,
            'Save changes', 'Contribution updated',
            data => {
                data.append('action', 'update_transaction');
                data.append('id', t.id);
                return postData(API.transactions, data);
            });
        return;
    }

    const type = editing ? t.type : 'expense';
    const form = openModal(editing ? 'Edit transaction' : 'Add transaction', `
        <div class="form-group">
            <label>Type</label>
            <select name="type">
                <option value="expense" ${type === 'expense' ? 'selected' : ''}>Expense</option>
                <option value="income" ${type === 'income' ? 'selected' : ''}>Income</option>
            </select>
        </div>
        <div class="form-group">
            <label>Description</label>
            <input type="text" name="description" maxlength="255" required value="${editing ? escapeHtml(t.description) : ''}">
        </div>
        <div class="form-group"><label>Amount</label>${amountInput('amount', editing ? t.amount : '')}</div>
        <div class="form-group">
            <label>Category</label>
            <select name="category_id">${categoryOptions(type, editing ? t.category_id : '', 'General (no category)')}</select>
        </div>
        <div class="form-group">
            <label>Date</label>
            <input type="date" name="date" required value="${editing ? escapeHtml(t.date) : todayIso()}">
        </div>`,
        editing ? 'Save changes' : 'Add transaction', editing ? 'Transaction updated' : 'Transaction added',
        data => {
            data.append('action', editing ? 'update_transaction' : 'add_transaction');
            if (editing) data.append('id', t.id);
            return postData(API.transactions, data);
        });

    // Only show categories that match the chosen type
    form.elements.type.addEventListener('change', function () {
        form.elements.category_id.innerHTML = categoryOptions(this.value, '', 'General (no category)');
    });
}

function openBudgetForm(b) {
    const editing = Boolean(b);
    const period = editing ? b.period : 'monthly';
    const start = editing ? b.start_date : todayIso().slice(0, 8) + '01';

    const form = openModal(editing ? 'Edit budget' : 'New budget', `
        <div class="form-group">
            <label>Category</label>
            <select name="category_id">${categoryOptions('expense', editing ? b.category_id : '', 'All expenses')}</select>
        </div>
        <div class="form-group"><label>Amount</label>${amountInput('amount', editing ? b.amount : '')}</div>
        <div class="form-group">
            <label>Period</label>
            <select name="period">
                <option value="weekly" ${period === 'weekly' ? 'selected' : ''}>Weekly</option>
                <option value="monthly" ${period === 'monthly' ? 'selected' : ''}>Monthly</option>
                <option value="yearly" ${period === 'yearly' ? 'selected' : ''}>Yearly</option>
            </select>
        </div>
        <div class="form-group">
            <label>Start date</label>
            <input type="date" name="start_date" required value="${escapeHtml(start)}">
            <small class="hint" id="budgetEndHint"></small>
        </div>`,
        editing ? 'Save changes' : 'Set budget', editing ? 'Budget updated' : 'Budget added',
        data => {
            data.append('action', editing ? 'update_budget' : 'add_budget');
            if (editing) data.append('id', b.id);
            return postData(API.budgets, data);
        });

    // The end date follows from the period, so show it instead of asking for it
    const updateHint = () => {
        const startValue = form.elements.start_date.value;
        document.getElementById('budgetEndHint').textContent = startValue
            ? `Ends on ${formatDate(budgetEndDate(startValue, form.elements.period.value))}`
            : '';
    };
    form.elements.period.addEventListener('change', updateHint);
    form.elements.start_date.addEventListener('input', updateHint);
    updateHint();
}

function openGoalForm(g) {
    const editing = Boolean(g);
    openModal(editing ? 'Edit goal' : 'New goal', `
        <div class="form-group">
            <label>Goal name</label>
            <input type="text" name="goal_name" maxlength="255" required value="${editing ? escapeHtml(g.goal_name) : ''}">
        </div>
        <div class="form-group"><label>Target amount</label>${amountInput('target_amount', editing ? g.target_amount : '')}</div>
        <div class="form-group">
            <label>Target date</label>
            <input type="date" name="target_date" required value="${editing ? escapeHtml(g.target_date) : ''}">
        </div>`,
        editing ? 'Save changes' : 'Create goal', editing ? 'Goal updated' : 'Goal created',
        data => {
            data.append('action', editing ? 'update_goal' : 'add_goal');
            if (editing) data.append('id', g.id);
            return postData(API.goals, data);
        });
}

function openContributeForm(goalId) {
    const goal = state.goals.find(g => Number(g.id) === goalId);
    if (!goal) return;
    const remaining = Math.max(0, goal.target_amount - goal.current_amount);

    openModal(`Add money to "${escapeHtml(goal.goal_name)}"`, `
        <p class="form-note">${money(remaining)} still to go. This money comes out of your balance but is not counted as spending.</p>
        <div class="form-group"><label>Amount</label>${amountInput('amount', '')}</div>
        <div class="form-group">
            <label>Date</label>
            <input type="date" name="date" required value="${todayIso()}">
        </div>`,
        'Save contribution', 'Money added to your goal',
        data => {
            data.append('action', 'add_contribution');
            data.append('goal_id', goalId);
            return postData(API.goals, data);
        });
}

function editItem(kind, id) {
    const find = list => list.find(item => Number(item.id) === id);
    if (kind === 'transaction') openTransactionForm(find(state.transactions));
    else if (kind === 'budget') openBudgetForm(find(state.budgets));
    else if (kind === 'goal') openGoalForm(find(state.goals));
}

async function deleteItem(kind, id) {
    let message = `This ${kind} will be deleted. This can't be undone.`;
    if (kind === 'goal') {
        const goal = state.goals.find(g => Number(g.id) === id);
        if (goal && Number(goal.contributions) > 0) {
            message = `Its ${goal.contributions} contribution(s) will be deleted too, and the `
                + `${money(goal.current_amount)} saved for it goes back into your balance.`;
        }
    }
    if (!await confirmDialog(`Delete this ${kind}?`, message, 'Delete')) return;

    const urls = { transaction: API.transactions, budget: API.budgets, goal: API.goals };
    try {
        await postData(urls[kind], formFrom({ action: `delete_${kind}`, id }));
        showToast(`${kind.charAt(0).toUpperCase() + kind.slice(1)} deleted`);
        await refresh();
    } catch (error) {
        console.error('Delete error:', error);
        showToast(error.message, true);
    }
}
