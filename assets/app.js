import './stimulus_bootstrap.js';
import './styles/app.css';

const themeToggle = document.querySelector('[data-theme-toggle]');

if (themeToggle) {
    const applyTheme = (theme, persist = false) => {
        const isDark = theme === 'dark';
        document.documentElement.dataset.theme = theme;
        themeToggle.setAttribute('aria-pressed', String(isDark));
        const label = isDark ? 'Switch to light mode' : 'Switch to dark mode';
        themeToggle.setAttribute('aria-label', label);
        themeToggle.setAttribute('title', label);
        document.querySelector('meta[name="theme-color"]').content = isDark ? '#090b10' : '#edf0f4';

        if (persist) {
            localStorage.setItem('nexbloc-theme-v2', theme);
        }
    };

    themeToggle.addEventListener('click', () => {
        const nextTheme = document.documentElement.dataset.theme === 'light' ? 'dark' : 'light';
        applyTheme(nextTheme, true);
    });
    applyTheme(document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light');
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

    const overviewLink = sidebar.querySelector('.nav-link[href="#overview"]');
    const sectionLinks = Array.from(sidebar.querySelectorAll('.nav-link[href^="#"]'))
        .filter((link) => link.hash !== '#overview' && document.getElementById(link.hash.slice(1)));

    const activateSection = (activeLink) => {
        sidebar.querySelectorAll('.nav-link').forEach((link) => {
            const isActive = link === activeLink;
            link.classList.toggle('active', isActive);
            if (isActive) {
                link.setAttribute('aria-current', 'location');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    };

    const updateActiveSection = () => {
        const activationLine = Math.min(window.innerHeight * 0.35, 260);
        const hashTarget = sectionLinks.find((link) => {
            const section = document.getElementById(link.hash.slice(1));
            const bounds = section.getBoundingClientRect();

            return link.hash === window.location.hash && bounds.top <= activationLine && bounds.bottom > 0;
        });

        if (hashTarget) {
            activateSection(hashTarget);

            return;
        }

        let activeLink = overviewLink;
        let activeTop = Number.NEGATIVE_INFINITY;

        sectionLinks.forEach((link) => {
            const top = document.getElementById(link.hash.slice(1)).getBoundingClientRect().top;
            if (top <= activationLine && top > activeTop) {
                activeLink = link;
                activeTop = top;
            }
        });

        activateSection(activeLink);
    };

    updateActiveSection();
    window.addEventListener('scroll', updateActiveSection, { passive: true });
    window.addEventListener('resize', updateActiveSection);
}
