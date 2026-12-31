// Kopf: Zurück-Pfeil und die Kurzfassung aus Ort und Urteil, sobald das Blatt darüber liegt.
function cameFromHere() {
    try {
        return window.history.length > 1 && document.referrer !== '' && new URL(document.referrer).host === window.location.host;
    } catch (e) {
        return false;
    }
}

export default function initPageHeader() {
    const back = document.querySelector('[data-zurueck]');
    if (back && cameFromHere()) {
        back.hidden = false;
        back.addEventListener('click', (event) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey) return;
            event.preventDefault();
            window.history.back();
        });
    }

    if (document.querySelector('.kopf__kurz')) {
        const update = () => document.body.classList.toggle('ist-gerollt', window.scrollY > window.innerHeight * 0.28);
        window.addEventListener('scroll', update, { passive: true });
        update();
    }
}
