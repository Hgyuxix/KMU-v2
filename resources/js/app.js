import './bootstrap';

function scrollActiveTrackersIntoView() {
    document.querySelectorAll('.status-tracker').forEach((tracker) => {
        const current = tracker.querySelector('.status-tracker-item.is-current');
        if (!current || tracker.scrollWidth <= tracker.clientWidth) return;

        const trackerBounds = tracker.getBoundingClientRect();
        const currentBounds = current.getBoundingClientRect();
        const visibleLeft = trackerBounds.left + tracker.clientLeft;
        const visibleRight = visibleLeft + tracker.clientWidth;
        if (currentBounds.left < visibleLeft || currentBounds.right > visibleRight) {
            const delta = currentBounds.left + currentBounds.width / 2
                - (visibleLeft + tracker.clientWidth / 2);
            tracker.scrollTo({ left: tracker.scrollLeft + delta, behavior: 'smooth' });
        }
    });
}

function setupThemeToggle() {
    const toggle = document.querySelector('[data-theme-toggle]');
    if (!toggle) return;

    const syncToggle = () => {
        const isDark = document.documentElement.dataset.theme === 'dark';
        toggle.setAttribute('aria-pressed', String(isDark));
        toggle.setAttribute('aria-label', isDark ? 'Aktifkan tema terang' : 'Aktifkan tema gelap');
    };

    toggle.addEventListener('click', () => {
        const nextTheme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = nextTheme;
        try {
            localStorage.setItem('kmu-theme', nextTheme);
        } catch (error) {
            // The in-memory theme still works when storage is unavailable.
        }
        syncToggle();
    });

    syncToggle();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        scrollActiveTrackersIntoView();
        setupThemeToggle();
    }, { once: true });
} else {
    scrollActiveTrackersIntoView();
    setupThemeToggle();
}
