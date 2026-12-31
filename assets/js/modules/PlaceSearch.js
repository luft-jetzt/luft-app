// Ortssuche: Städte und Stationen durchsucht der Browser selbst, alle weiteren Orte der Server.
// Treffer entstehen nur über textContent, nie über innerHTML: Stationsnamen sind fremde Daten.
const PREFETCH_CITIES = '/search/prefetch-cities';
const PREFETCH_STATIONS = '/search/prefetch-stations';
const GEOCODE = '/search/query';

const MIN_LENGTH = 2;
const MIN_LENGTH_PLACES = 3;
const PER_GROUP = 5;

const fold = (text) => text.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss');

const fetchList = (url, options) => fetch(url, options).then((response) => {
    if (!response.ok) throw new Error('HTTP ' + response.status);
    return response.json();
}).then((data) => (Array.isArray(data) ? data : []).map((item) => item.value).filter(Boolean));

const node = (name, className, text) => {
    const element = document.createElement(name);
    if (className) element.className = className;
    if (text) element.textContent = text;
    return element;
};

const row = (title, subtitle) => {
    const main = node('span', 'zeile__haupt');
    main.append(node('b', '', title), node('span', 'leise', subtitle));
    return main;
};

const chevron = () => {
    const template = document.createElement('template');
    template.innerHTML = '<svg class="symbol" aria-hidden="true"><use href="#i-weiter"/></svg>';
    return template.content;
};

const placeEntry = (place) => {
    const title = place.name || place.city || place.zipCode || 'Ort';
    const details = [place.zipCode, place.city].filter((part) => part && part !== title);
    return {
        title,
        subtitle: details.join(' ') || 'Ort',
        url: '/display?latitude=' + encodeURIComponent(place.latitude) + '&longitude=' + encodeURIComponent(place.longitude),
    };
};

export default function initPlaceSearch() {
    const form = document.querySelector('[data-suche]');
    if (!form) return;

    const input = form.querySelector('[data-suche-eingabe]');
    const list = document.querySelector('[data-suche-treffer]');
    const status = document.querySelector('[data-suche-meldung]');
    const idle = document.querySelector('[data-suche-ruhe]');

    let local = [];
    let places = [];
    let options = [];
    let active = -1;
    let debounce = null;
    let request = null;
    let pending = false; // Ortsanfrage läuft oder steht bevor
    let failed = false;
    let openFirst = false; // Eingabetaste vor dem Eintreffen der Orte

    // Je Liste ein eigenes catch: Fällt eine aus, geht die andere trotzdem.
    Promise.all([
        fetchList(PREFETCH_CITIES).catch(() => []),
        fetchList(PREFETCH_STATIONS).catch(() => []),
    ]).then(([cities, stations]) => {
        local = [
            cities.map((city) => ({ title: city.name, subtitle: 'Stadt', url: city.url, haystack: fold(city.name) })),
            stations.map((station) => ({
                title: station.name,
                subtitle: [station.kind === 'amtlich' ? 'Amtliche Station' : 'Sensor.Community', station.city].filter(Boolean).join(', '),
                url: station.url,
                haystack: fold(station.name + ' ' + station.stationCode),
            })),
        ];
        if (query().length >= MIN_LENGTH) render();
    });

    const query = () => input.value.trim();

    // Wortanfänge zuerst: „Kiel" soll nicht hinter „Oberkieler Weg" stehen.
    const matches = (entries) => {
        const needle = fold(query());
        const starts = [], words = [], contains = [];
        entries.forEach((entry) => {
            const position = (' ' + entry.haystack).indexOf(' ' + needle);
            if (position === 0) starts.push(entry);
            else if (position > 0) words.push(entry);
            else if (entry.haystack.includes(needle)) contains.push(entry);
        });
        return [...starts, ...words, ...contains].slice(0, PER_GROUP);
    };

    const go = (entry) => {
        // Suchbegriff als Matomo-Website-Suche loggen (sendBeacon, überlebt die Navigation).
        if (window._paq && query()) window._paq.push(['trackSiteSearch', query(), false, options.length]);
        window.location = entry.url;
    };

    const setActive = (index) => {
        active = index;
        options.forEach((option, i) => option.element.setAttribute('aria-selected', i === active ? 'true' : 'false'));
        if (active < 0) { input.removeAttribute('aria-activedescendant'); return; }
        input.setAttribute('aria-activedescendant', options[active].element.id);
        options[active].element.scrollIntoView({ block: 'nearest' });
    };

    const renderOption = (entry, index) => {
        const item = node('li');
        item.id = 'treffer-' + index;
        item.setAttribute('role', 'option');
        const link = node('a', 'zeile');
        link.href = entry.url;
        link.tabIndex = -1;
        link.append(row(entry.title, entry.subtitle), chevron());
        link.addEventListener('click', (event) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey) return;
            event.preventDefault();
            go(entry);
        });
        item.append(link);
        options.push({ entry, element: item });
        return item;
    };

    const renderNotice = (title, subtitle) => {
        const item = node('li', 'zeile');
        item.setAttribute('role', 'presentation');
        item.append(row(title, subtitle));
        return item;
    };

    const close = () => {
        options = [];
        list.replaceChildren();
        list.hidden = true;
        idle.hidden = false;
        status.textContent = '';
        input.setAttribute('aria-expanded', 'false');
        setActive(-1);
    };

    const render = () => {
        options = [];
        const seen = new Set();
        const entries = [...local.flatMap(matches), ...places.map(placeEntry)].filter((entry) => {
            const key = entry.title + '|' + entry.subtitle;
            return !seen.has(key) && seen.add(key);
        });
        list.replaceChildren(...entries.map(renderOption));

        if (!entries.length) {
            if (pending) list.append(renderNotice('Suche läuft', 'Einen Moment bitte.'));
            else if (failed) list.append(renderNotice('Die Suche antwortet gerade nicht', 'Versuch es in ein paar Sekunden noch einmal.'));
            else if (query().length < MIN_LENGTH_PLACES) list.append(renderNotice('Noch kein Treffer', 'Gib mindestens drei Zeichen ein.'));
            else list.append(renderNotice('Nichts gefunden', 'Prüf die Schreibweise oder gib eine Postleitzahl ein.'));
        }

        list.hidden = false;
        idle.hidden = true;
        input.setAttribute('aria-expanded', entries.length ? 'true' : 'false');
        if (!pending) status.textContent = entries.length === 1 ? '1 Treffer' : (entries.length || (failed ? 'Suche nicht erreichbar, keine' : 'Keine')) + ' Treffer';
        setActive(-1);
        if (openFirst && options.length) go(options[0].entry);
        if (!pending) openFirst = false;
    };

    const searchPlaces = (text) => {
        request = new AbortController();
        const { signal } = request;
        fetchList(GEOCODE + '?query=' + encodeURIComponent(text), { signal })
            .then((result) => { places = result.slice(0, PER_GROUP); })
            .catch((error) => { if (error.name !== 'AbortError') failed = true; })
            .finally(() => {
                if (signal.aborted) return;
                pending = false;
                render();
            });
    };

    input.addEventListener('input', () => {
        const text = query();
        window.clearTimeout(debounce);
        if (request) request.abort();
        places = [];
        failed = false;
        openFirst = false;
        pending = text.length >= MIN_LENGTH_PLACES;
        if (text.length < MIN_LENGTH) { close(); return; }
        if (pending) debounce = window.setTimeout(() => searchPlaces(text), 260);
        render();
    });

    const endSearch = () => {
        window.clearTimeout(debounce);
        if (request) request.abort();
        input.value = '';
        places = [];
        pending = false;
        openFirst = false;
        close();
        input.blur();
        document.body.classList.remove('sucht');
    };

    // Auf dem Handy fährt das Blatt nach oben: Platz für Treffer und Tastatur.
    input.addEventListener('focus', () => { document.body.classList.add('sucht'); window.scrollTo(0, 0); });

    input.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') { event.preventDefault(); endSearch(); return; }
        if (!options.length) return;
        if (event.key === 'ArrowDown') { event.preventDefault(); setActive((active + 1) % options.length); }
        if (event.key === 'ArrowUp') { event.preventDefault(); setActive(active <= 0 ? options.length - 1 : active - 1); }
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (options.length) go(options[Math.max(active, 0)].entry);
        else openFirst = pending;
    });

    document.querySelector('[data-suche-schluss]').addEventListener('click', endSearch);
    window.addEventListener('pageshow', (event) => { if (event.persisted) endSearch(); });
}
