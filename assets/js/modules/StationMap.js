// Karten mit Leaflet und OpenStreetMap: die kleine auf Orts- und Stationsseiten und die große (/karte).
// Die Namensnennung steht im Template neben der Karte, damit nichts sie verdecken kann.
import { timeAgo } from './TimeAgo';

const TILE_URL = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
const GERMANY = [[47.25, 5.85], [55.08, 15.05]];
const SENSOR_MIN_ZOOM = 9;
const BADGE_DISTANCE = 28; // px zwischen zwei Marken mit Ziffer
const TOUCH_RADIUS = 30;   // px um den Finger, in denen der nächste Punkt gilt

const WORDS = ['Keine Daten', 'Sehr gut', 'Gut', 'Mäßig', 'Schlecht', 'Sehr schlecht'];
const POLLUTANTS = {
    PM10: 'Feinstaub PM10', PM25: 'Feinstaub PM2,5', O3: 'Ozon', NO2: 'Stickstoffdioxid', SO2: 'Schwefeldioxid',
    CO: 'Kohlenmonoxid', UVIndex: 'UV-Index', UVIndexMax: 'UV-Index', Temperature: 'Temperatur',
};

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const addTiles = (L, map) => L.tileLayer(TILE_URL, { maxZoom: 19 }).addTo(map);

// Marke mit Ziffer. Der Inhalt ist immer eine einzelne Ziffer, nie Text aus den Daten.
const badgeIcon = (L, level) => L.divIcon({
    className: 'punkt karte__punkt stufe-' + (Number(level) || 0),
    html: Number(level) ? String(Number(level)) : '–',
    iconSize: [26, 26],
});

const meMarker = (L, latLng) => L.marker(latLng, {
    icon: L.divIcon({ className: 'karte__ich', iconSize: [18, 18] }),
    interactive: false,
    keyboard: false,
    zIndexOffset: 2000,
});

// ---------- Kleine Karte: Vorschau, nicht bedienbar -------------------------
async function drawSmallMap(element) {
    const { default: L } = await import('leaflet');
    const stations = JSON.parse(element.dataset.kleineKarte);
    const me = element.dataset.ich ? JSON.parse(element.dataset.ich) : null;

    const map = L.map(element, {
        attributionControl: false, zoomControl: false, dragging: false, touchZoom: false, doubleClickZoom: false,
        scrollWheelZoom: false, boxZoom: false, keyboard: false, zoomAnimation: false, fadeAnimation: false,
    });
    element.removeAttribute('tabindex');

    const points = stations.map((station) => [station.lat, station.lon]);
    if (me) points.push([me.lat, me.lon]);
    if (points.length === 1) map.setView(points[0], 13);
    else map.fitBounds(points, { padding: [30, 30], maxZoom: 13 });

    addTiles(L, map);
    stations.forEach((station) => {
        L.marker([station.lat, station.lon], { icon: badgeIcon(L, station.level), interactive: false, keyboard: false, zIndexOffset: station.level * 100 }).addTo(map);
    });
    if (me) meMarker(L, [me.lat, me.lon]).addTo(map);
}

export function initSmallMaps() {
    // Kacheln erst laden, wenn die Karte in die Nähe kommt.
    const observer = new IntersectionObserver((entries) => entries.filter((entry) => entry.isIntersecting).forEach((entry) => {
        observer.unobserve(entry.target);
        drawSmallMap(entry.target);
    }), { rootMargin: '200px' });
    document.querySelectorAll('[data-kleine-karte]').forEach((element) => observer.observe(element));
}

// ---------- Große Karte -----------------------------------------------------

// Stationen von Sensor.Community tragen in der API ihren Code als Namen, siehe StationLabel::nameFor().
function stationName(properties) {
    const name = properties.n || properties.c || '';
    if (properties.pr === 'ld' && name === properties.c) return 'Bürgersensor ' + (name.replace(/^\D+/, '') || name);
    return name === properties.c ? 'Messstation ' + name : name;
}

// Die API kennt nur die Stufen bis „Schlecht". Über dem obersten Grenzwert gilt wie auf den
// Stationsseiten „Sehr schlecht", siehe HighestLimit.php.
const levelOf = ({ l, p, v }, limits) => (v > (limits[String(p).toLowerCase()] ?? Infinity) ? 5 : Number(l) || 0);

const toPoints = (geo, limits, accept) => ((geo && geo.features) || []).map(({ geometry, properties }) => ({
    latLng: [geometry.coordinates[1], geometry.coordinates[0]],
    level: levelOf(properties, limits),
    citizen: properties.pr === 'ld',
    code: properties.c,
    name: stationName(properties),
    url: properties.u,
    value: properties.v,
    unit: properties.un,
    pollutant: POLLUTANTS[properties.p] || properties.p,
    time: properties.t,
})).filter(accept);

export async function initOverviewMap() {
    const element = document.querySelector('[data-karte]');
    if (!element) return;

    const { default: L } = await import('leaflet');

    const apiUrl = element.dataset.karte;
    const limits = JSON.parse(element.dataset.hoechsteGrenzen);
    const selectionElement = document.querySelector('[data-karte-auswahl]');
    const errorElement = document.querySelector('[data-karte-fehler]');
    const hint = selectionElement.firstElementChild;
    const hintText = hint.textContent;

    const map = L.map(element, { preferCanvas: true, attributionControl: false, zoomControl: false, zoomSnap: 0.25, zoomDelta: 1 });
    const wide = window.matchMedia('(min-width: 900px)');
    const germany = () => ({ paddingTopLeft: [12, 12], paddingBottomRight: [12, wide.matches ? 12 : 48], animate: !reducedMotion() });
    if (wide.matches) L.control.zoom({ position: 'topright', zoomInTitle: 'Vergrößern', zoomOutTitle: 'Verkleinern' }).addTo(map);
    map.fitBounds(GERMANY, germany());
    addTiles(L, map);

    const dots = L.layerGroup().addTo(map);
    const badges = L.layerGroup().addTo(map);
    const me = L.layerGroup().addTo(map);

    let pollutant = 'all';
    let official = [];
    let officialLoaded = false;
    let sensors = [];
    let selected = null;
    let officialRequest = null;
    let sensorRequest = null;
    let sensorTracked = false;
    let moveTimer = null;

    const showError = (message) => { errorElement.textContent = message; errorElement.hidden = !message; };

    const color = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();

    // Jede Station ist mindestens ein kleiner Punkt. Wo Platz ist, bekommt sie die Marke mit Ziffer;
    // die schlechteren Stufen zuerst, damit keine davon unter einer guten verschwindet.
    function draw() {
        const focusedCode = element.contains(document.activeElement) ? document.activeElement.dataset.code : null;
        dots.clearLayers();
        badges.clearLayers();

        const all = [...official, ...sensors];
        const border = color('--blatt');
        const quiet = color('--schrift-leise');
        const colors = [quiet, 1, 2, 3, 4, 5].map((level) => (typeof level === 'number' ? color('--stufe-' + level) : level));
        const area = map.getPixelBounds().pad(0.3);
        const zoom = map.getZoom();
        const cells = new Map();
        const cell = (x, y) => Math.floor(x / BADGE_DISTANCE) + ':' + Math.floor(y / BADGE_DISTANCE);

        const isFree = ({ x, y }) => {
            for (let i = -1; i <= 1; i += 1) {
                for (let j = -1; j <= 1; j += 1) {
                    const neighbours = cells.get(cell(x + i * BADGE_DISTANCE, y + j * BADGE_DISTANCE)) || [];
                    if (neighbours.some((other) => Math.hypot(other.x - x, other.y - y) < BADGE_DISTANCE)) return false;
                }
            }
            return true;
        };

        const rank = (point) => (point === selected ? 100 : 0) + (point.citizen ? 0 : 10) + point.level;
        const order = [...all].sort((a, b) => rank(b) - rank(a) || (a.code < b.code ? -1 : 1));

        const placed = [];
        const rest = [];
        order.forEach((point) => {
            const position = map.project(point.latLng, zoom);
            if (!area.contains(position)) return;
            if (!isFree(position)) { rest.push(point); return; }
            const key = cell(position.x, position.y);
            cells.set(key, [...(cells.get(key) || []), position]);
            placed.push(point);
        });

        rest.reverse().forEach((point) => {
            L.circleMarker(point.latLng, {
                radius: point.citizen ? 4.5 : 6, color: border, weight: 1.5, fillColor: colors[point.level], fillOpacity: 1, interactive: false,
            }).addTo(dots);
        });

        placed.forEach((point) => {
            const marker = L.marker(point.latLng, { icon: badgeIcon(L, point.level), zIndexOffset: point === selected ? 1500 : point.level * 100 });
            marker.on('click', () => select(point));
            marker.addTo(badges);
            const badge = marker.getElement();
            badge.dataset.code = point.code;
            badge.setAttribute('aria-label', point.name + ': ' + WORDS[point.level]);
            badge.setAttribute('aria-pressed', point === selected ? 'true' : 'false');
            badge.addEventListener('keydown', (event) => { if (event.key === ' ' || event.key === 'Enter') { event.preventDefault(); select(point); } });
            if (point.code === focusedCode) badge.focus({ preventScroll: true });
        });
    }

    // Ohne Punkte gibt es nichts zu tippen: dann sagen, dass zur gewählten Angabe Werte fehlen.
    function renderHint() {
        const empty = officialLoaded && !official.length && !sensors.length;
        const label = pollutant === 'all' ? '' : document.querySelector('[data-schadstoff][aria-pressed=true]').textContent + ': ';
        const text = empty ? label + 'Gerade liegen keine amtlichen Werte vor.' : hintText;
        if (hint.textContent !== text) hint.textContent = text;
        if (!hint.isConnected) selectionElement.replaceChildren(hint);
    }

    function renderSelection() {
        if (!selected) { renderHint(); return; }

        const link = document.createElement('a');
        link.className = 'zeile';
        link.href = selected.url;
        const dot = document.createElement('span');
        dot.className = 'tupfer stufe-' + selected.level;
        const main = document.createElement('span');
        main.className = 'zeile__haupt';
        const title = document.createElement('b');
        title.textContent = selected.name;
        const details = document.createElement('span');
        details.className = 'leise';
        const value = typeof selected.value === 'number' ? selected.value.toLocaleString('de-DE') : selected.value;
        details.textContent = [
            WORDS[selected.level],
            value === null || value === undefined ? '' : [selected.pollutant, value, selected.unit].filter(Boolean).join(' '),
            selected.time ? timeAgo(selected.time) : '',
        ].filter(Boolean).join(', ');
        main.append(title, details);
        const template = document.createElement('template');
        template.innerHTML = '<svg class="symbol" aria-hidden="true"><use href="#i-weiter"/></svg>';
        link.append(dot, main, template.content);
        selectionElement.replaceChildren(link);
    }

    function select(point) {
        selected = point;
        renderSelection();
        draw();
    }

    // Nach dem Neuladen dieselbe Station wiederfinden, sonst die Auswahl aufheben.
    function refresh() {
        if (selected) selected = [...official, ...sensors].find((point) => point.code === selected.code) || null;
        renderSelection();
        draw();
    }

    const load = (parameters, signal) => fetch(apiUrl + '?' + new URLSearchParams({ pollutant, ...parameters }), { signal }).then((response) => {
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.json();
    });

    const loadOfficial = () => {
        if (officialRequest) officialRequest.abort();
        officialRequest = new AbortController();
        load({ scope: 'official' }, officialRequest.signal)
            .then((geo) => { showError(''); official = toPoints(geo, limits, () => true); officialLoaded = true; refresh(); })
            .catch((error) => { if (error.name !== 'AbortError') showError('Die Stationsdaten konnten gerade nicht geladen werden.'); });
    };

    const loadSensors = () => {
        if (sensorRequest) sensorRequest.abort();
        if (map.getZoom() < SENSOR_MIN_ZOOM) {
            if (sensors.length) { sensors = []; refresh(); }
            return;
        }

        if (!sensorTracked) {
            sensorTracked = true;
            if (window._paq) window._paq.push(['trackEvent', 'Karte', 'Quelle', 'sensor-community']);
        }

        sensorRequest = new AbortController();
        const bounds = map.getBounds();
        const bbox = [bounds.getWest(), bounds.getSouth(), bounds.getEast(), bounds.getNorth()].map((n) => n.toFixed(4)).join(',');
        // scope=all liefert amtliche Stationen mit; die sind schon geladen.
        load({ scope: 'all', bbox }, sensorRequest.signal)
            .then((geo) => { sensors = toPoints(geo, limits, (point) => point.citizen); refresh(); })
            .catch((error) => { if (error.name !== 'AbortError') showError('Die Sensor-Daten konnten gerade nicht geladen werden.'); });
    };

    map.on('moveend', () => {
        draw();
        window.clearTimeout(moveTimer);
        moveTimer = window.setTimeout(loadSensors, 300);
    });

    // Tippen: der nächste Punkt in Fingerbreite, damit auch kleine Punkte zu treffen sind.
    map.on('click', (event) => {
        const distance = (point) => map.latLngToContainerPoint(point.latLng).distanceTo(event.containerPoint);
        const nearest = [...official, ...sensors].reduce((best, point) => {
            const d = distance(point);
            return d < best.d ? { d, point } : best;
        }, { d: TOUCH_RADIUS, point: null });
        select(nearest.point);
    });

    const buttons = document.querySelectorAll('[data-schadstoff]');
    buttons.forEach((button) => button.addEventListener('click', () => {
        const identifier = button.dataset.schadstoff;
        if (identifier === pollutant) return;
        pollutant = identifier;
        buttons.forEach((other) => other.setAttribute('aria-pressed', other === button ? 'true' : 'false'));
        button.scrollIntoView({ block: 'nearest', inline: 'center', behavior: reducedMotion() ? 'auto' : 'smooth' });
        if (window._paq) window._paq.push(['trackEvent', 'Karte', 'Schadstoff', identifier]);
        loadOfficial();
        loadSensors();
    }));

    const locate = document.querySelector('[data-karte-standort]');
    locate.addEventListener('click', () => {
        if (!navigator.geolocation) { showError('Standort wird von diesem Browser nicht unterstützt.'); return; }
        locate.disabled = true;
        // Nur clientseitig zentrieren — die Koordinaten verlassen den Browser nicht.
        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                const position = [coords.latitude, coords.longitude];
                locate.disabled = false;
                showError('');
                selected = null;
                renderSelection();
                me.clearLayers();
                meMarker(L, position).addTo(me);
                map.setView(position, 11, { animate: !reducedMotion() });
            },
            () => { locate.disabled = false; showError('Dein Standort konnte nicht ermittelt werden.'); },
            { enableHighAccuracy: false, timeout: 15000, maximumAge: 300000 },
        );
    });

    // Nochmal auf „Karte" tippen zeigt wieder ganz Deutschland.
    document.querySelector('[data-karte-ganz]').addEventListener('click', (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey) return;
        event.preventDefault();
        selected = null;
        renderSelection();
        map.fitBounds(GERMANY, germany());
        draw();
    });

    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', draw);
    new ResizeObserver(() => map.invalidateSize({ animate: false })).observe(element);

    loadOfficial();
}
