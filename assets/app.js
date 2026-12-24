import './stimulus_bootstrap.js';
import './styles/app.css';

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

const copyTokenButton = document.querySelector('[data-copy-token]');

if (copyTokenButton) {
    const token = document.querySelector('[data-onboarding-token]');
    const copyStatus = document.querySelector('[data-copy-token-status]');

    copyTokenButton.addEventListener('click', async () => {
        const tokenValue = token.value.trim();

        try {
            await navigator.clipboard.writeText(tokenValue);
            copyStatus.textContent = 'Token copied to clipboard.';
            return;
        } catch (error) {
            console.warn('Clipboard API could not copy the onboarding token; trying the browser fallback.', error);
        }

        const fallbackInput = document.createElement('textarea');
        fallbackInput.value = tokenValue;
        fallbackInput.setAttribute('readonly', '');
        fallbackInput.style.position = 'fixed';
        fallbackInput.style.opacity = '0';
        document.body.append(fallbackInput);
        fallbackInput.select();

        let copied = false;
        try {
            copied = document.execCommand('copy');
        } catch (error) {
            console.warn('Browser clipboard fallback failed.', error);
        } finally {
            fallbackInput.remove();
        }

        if (copied) {
            copyStatus.textContent = 'Token copied to clipboard.';

            return;
        }

        token.focus();
        token.select();
        copyStatus.textContent = 'Clipboard access is unavailable. The token is selected; press Ctrl+C to copy it.';
    });
}
