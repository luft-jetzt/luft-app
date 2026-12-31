// „Meinen Standort verwenden" auf der Startseite: Erst nach der Freigabe gehen die Koordinaten an /display.
export default function initLocate() {
    const button = document.querySelector('[data-standort]');
    if (!button) return;

    const label = button.querySelector('[data-standort-text]');
    const error = document.querySelector('[data-standort-fehler]');
    const idleText = label.textContent;

    const reset = (message = '') => {
        button.disabled = false;
        label.textContent = idleText;
        error.textContent = message;
        error.hidden = !message;
    };

    button.addEventListener('click', () => {
        if (!navigator.geolocation) {
            reset('Standort wird von diesem Browser nicht unterstützt.');
            return;
        }
        reset();
        button.disabled = true;
        label.textContent = 'Standort wird bestimmt';

        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                window.location = '/display?latitude=' + encodeURIComponent(coords.latitude) + '&longitude=' + encodeURIComponent(coords.longitude);
            },
            (err) => reset(err && err.code === err.PERMISSION_DENIED
                ? 'Standortzugriff abgelehnt. Bitte gib deinen Ort ein.'
                : 'Dein Standort konnte nicht ermittelt werden. Bitte gib deinen Ort ein.'),
            { enableHighAccuracy: false, timeout: 15000, maximumAge: 300000 },
        );
    });

    // Beim Zurückblättern stellt der Browser die Seite samt gesperrtem Knopf wieder her.
    window.addEventListener('pageshow', (event) => { if (event.persisted) reset(); });
}
