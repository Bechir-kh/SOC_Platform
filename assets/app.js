import './stimulus_bootstrap.js';
import './styles/app.css';

const themeToggle = document.querySelector('[data-theme-toggle]');

if (themeToggle) {
    const updateThemeToggle = () => {
        const isDark = document.documentElement.dataset.theme !== 'light';
        const label = isDark ? 'Switch to light mode' : 'Switch to dark mode';
        themeToggle.setAttribute('aria-label', label);
        themeToggle.setAttribute('title', label);
        document.querySelector('meta[name="theme-color"]').content = isDark ? '#090b10' : '#f4f6f9';
    };

    updateThemeToggle();
    themeToggle.addEventListener('click', () => {
        const nextTheme = document.documentElement.dataset.theme === 'light' ? 'dark' : 'light';
        document.documentElement.dataset.theme = nextTheme;
        localStorage.setItem('nexbloc-theme', nextTheme);
        updateThemeToggle();
    });
}

const rows = document.querySelector('[data-incident-rows]');

if (rows) {
    const search = document.querySelector('[data-incident-search]');
    const emptyState = document.querySelector('[data-empty-state]');
    const resultCount = document.querySelector('[data-result-count]');
    const modal = document.querySelector('[data-incident-modal]');
    const form = document.querySelector('[data-incident-form]');
    const toast = document.querySelector('[data-toast]');
    const toastMessage = document.querySelector('[data-toast-message]');
    let activeStatus = 'All';
    let toastTimer;
    let nextIncidentId = Math.max(
        0,
        ...Array.from(rows.querySelectorAll('.incident-id'), (element) => {
            return Number(element.textContent.replace('INC-', '')) || 0;
        }),
    ) + 1;

    const showToast = (message) => {
        toastMessage.textContent = message;
        toast.classList.add('visible');
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(() => toast.classList.remove('visible'), 2800);
    };

    const filterRows = () => {
        const query = search.value.trim().toLowerCase();
        let visibleCount = 0;

        rows.querySelectorAll('[data-incident-row]').forEach((row) => {
            const matchesStatus = activeStatus === 'All' || row.dataset.status === activeStatus;
            const matchesQuery = row.dataset.search.includes(query);
            row.hidden = !(matchesStatus && matchesQuery);
            if (!row.hidden) visibleCount += 1;
        });

        emptyState.hidden = visibleCount > 0;
        resultCount.textContent = query || activeStatus !== 'All'
            ? `Showing ${visibleCount} matching incident${visibleCount === 1 ? '' : 's'}`
            : `Showing ${visibleCount} incidents in this view`;
    };

    document.querySelectorAll('[data-status-filter]').forEach((button) => {
        button.addEventListener('click', () => {
            activeStatus = button.dataset.statusFilter;
            document.querySelectorAll('[data-status-filter]').forEach((tab) => {
                const isActive = tab === button;
                tab.classList.toggle('active', isActive);
                tab.setAttribute('aria-pressed', String(isActive));
            });
            filterRows();
        });
    });

    search.addEventListener('input', filterRows);

    const closeModal = () => {
        modal.hidden = true;
        document.querySelector('[data-open-modal]').focus();
    };

    document.querySelector('[data-open-modal]').addEventListener('click', () => {
        modal.hidden = false;
        form.elements.title.focus();
    });

    document.querySelectorAll('[data-close-modal]').forEach((button) => {
        button.addEventListener('click', closeModal);
    });

    modal.addEventListener('click', (event) => {
        if (event.target === modal) closeModal();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) closeModal();
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();

        const title = form.elements.title.value.trim();
        if (!title) return;

        const severity = form.elements.severity.value;
        const category = form.elements.category.value;
        const id = `INC-${String(nextIncidentId++).padStart(4, '0')}`;
        const row = document.createElement('tr');
        row.dataset.incidentRow = '';
        row.dataset.status = 'Open';
        row.dataset.search = `${id} ${title} ${category} ${severity} Sarah Chen`.toLowerCase();

        const incidentCell = document.createElement('td');
        const incidentId = document.createElement('span');
        incidentId.className = 'incident-id';
        incidentId.textContent = id;
        const incidentTitle = document.createElement('span');
        incidentTitle.className = 'incident-title';
        incidentTitle.textContent = title;
        incidentCell.append(incidentId, incidentTitle);

        const categoryCell = document.createElement('td');
        const categoryLabel = document.createElement('span');
        categoryLabel.className = 'category-cell';
        const categoryIcon = document.createElement('span');
        categoryIcon.className = 'category-icon';
        categoryIcon.textContent = '◇';
        categoryLabel.append(categoryIcon, document.createTextNode(category));
        categoryCell.append(categoryLabel);

        const severityCell = document.createElement('td');
        const severityPill = document.createElement('span');
        severityPill.className = `severity-pill severity-${severity.toLowerCase()}`;
        severityPill.textContent = severity;
        severityCell.append(severityPill);

        const statusCell = document.createElement('td');
        const statusPill = document.createElement('span');
        statusPill.className = 'status-pill status-open';
        statusPill.textContent = 'Open';
        statusCell.append(statusPill);

        const assigneeCell = document.createElement('td');
        const assignee = document.createElement('span');
        assignee.className = 'assignee';
        const avatar = document.createElement('span');
        avatar.className = 'avatar';
        avatar.textContent = 'SC';
        assignee.append(avatar, document.createTextNode('Sarah Chen'));
        assigneeCell.append(assignee);

        const timeCell = document.createElement('td');
        timeCell.className = 'time-cell';
        timeCell.textContent = 'Just now';

        const actionCell = document.createElement('td');
        const menuButton = document.createElement('button');
        menuButton.className = 'row-menu';
        menuButton.type = 'button';
        menuButton.setAttribute('aria-label', `More actions for ${id}`);
        menuButton.textContent = '···';
        actionCell.append(menuButton);
        row.append(incidentCell, categoryCell, severityCell, statusCell, assigneeCell, timeCell, actionCell);
        rows.prepend(row);

        form.reset();
        closeModal();
        document.querySelector('[data-status-filter="All"]').click();
        showToast(`${id} added to this view`);
    });

    document.querySelector('[data-refresh]').addEventListener('click', (event) => {
        const button = event.currentTarget;
        const icon = button.querySelector('svg');
        icon.animate(
            [{ transform: 'rotate(0deg)' }, { transform: 'rotate(360deg)' }],
            { duration: 500, easing: 'ease-in-out' },
        );
        showToast('Dashboard is up to date');
    });

    document.querySelector('[data-notifications]').addEventListener('click', () => {
        showToast('You’re all caught up on notifications');
    });

    const sidebar = document.querySelector('.sidebar');
    document.querySelector('.mobile-menu').addEventListener('click', () => {
        sidebar.classList.toggle('mobile-open');
    });

    sidebar.querySelectorAll('.nav-link').forEach((link) => {
        link.addEventListener('click', () => sidebar.classList.remove('mobile-open'));
    });
}
