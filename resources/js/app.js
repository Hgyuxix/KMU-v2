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

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', scrollActiveTrackersIntoView, { once: true });
} else {
    scrollActiveTrackersIntoView();
}
