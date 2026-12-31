// Relative Zeitangabe wie AtmosphaereTwigExtension::timeAgo(). ts in Sekunden.
export function timeAgo(ts) {
    const seconds = Math.floor(Date.now() / 1000 - ts);
    const days = Math.round(seconds / 86400);
    if (seconds < 90) return 'gerade eben';
    if (seconds < 3600) return 'vor ' + Math.floor(seconds / 60) + ' Min';
    if (seconds < 86400) return 'vor ' + Math.round(seconds / 3600) + ' Std';
    return days === 1 ? 'vor 1 Tag' : 'vor ' + days + ' Tagen';
}

// Der Server schreibt die Zeiten schon aus; hier bleiben sie auf offenen Seiten aktuell.
export function initTimeAgo() {
    const elements = document.querySelectorAll('[data-zeit]');
    if (!elements.length) return;
    const update = () => elements.forEach((el) => { el.textContent = timeAgo(Number(el.dataset.zeit)); });
    update();
    window.setInterval(update, 60000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) update(); });
}
