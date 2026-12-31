// Verlauf eines Schadstoffs auf der Seite „Frühere Messwerte": eine Linie, reines SVG ohne Bibliothek.
// Aussehen kommt vollständig aus assets/scss/_history.scss.
//
// data = { from, until: Zeitstempel, days: [[Zeitstempel, 'Do', '31.12.'], …],
//          points: [[Zeitstempel, Wert, Stufe 0–5], …], unit: 'µg/m³', decimals: 0 }

const SVG_NS = 'http://www.w3.org/2000/svg';
const HOUR = 3600;
const MARGIN = { top: 14, bottom: 26, right: 6 };
const DIGIT_WIDTH = 8;
const DAY_LABEL_WIDTH = 72;
const WORDS = ['', 'Sehr gut', 'Gut', 'Mäßig', 'Schlecht', 'Sehr schlecht'];
const TIME = new Intl.DateTimeFormat('de-DE', { timeZone: 'Europe/Berlin', weekday: 'short', day: 'numeric', month: 'numeric', hour: 'numeric' });

const svgNode = (name, attributes = {}, text = null) => {
    const node = document.createElementNS(SVG_NS, name);
    Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
    if (text !== null) node.textContent = text;
    return node;
};

// „Do, 31.12., 14 Uhr"
function formatTime(timestamp) {
    const part = Object.fromEntries(TIME.formatToParts(timestamp * 1000).map(({ type, value }) => [type, value]));
    return `${part.weekday.replace('.', '')}, ${part.day}.${part.month}., ${Number(part.hour)} Uhr`;
}

// Runde Achsenschritte, höchstens vier Abschnitte; nie feiner als die angezeigten Nachkommastellen.
function axisStep(range, decimals) {
    const magnitude = 10 ** Math.floor(Math.log10(range / 4));
    const step = [1, 2, 5, 10].map((factor) => factor * magnitude).find((candidate) => range / candidate <= 4);
    return Math.max(step, 10 ** -decimals);
}

// Zusammenhängende Stunden: Über fehlende Stunden wird nie hinweggezeichnet.
function segments(points) {
    const result = [];
    points.forEach((point, index) => {
        if (index === 0 || point[0] - points[index - 1][0] > HOUR) result.push([]);
        result[result.length - 1].push(point);
    });
    return result;
}

export default function createHistoryChart(root, data) {
    const { points, days, unit, decimals } = data;
    const from = Number(data.from), until = Number(data.until);
    const readout = root.previousElementSibling;
    const summary = readout.textContent;

    const values = points.map((point) => point[1]);
    let low = Math.min(...values), high = Math.max(...values);
    // Die Achse beginnt bei null. Nur CO₂ liegt so weit darüber, dass der Verlauf sonst nicht zu sehen wäre.
    if (unit !== 'ppm') { low = Math.min(low, 0); high = Math.max(high, 0); }
    const step = axisStep(Math.max(high - low, 4 * 10 ** -decimals), decimals);
    const bottomValue = Math.floor(low / step) * step;
    const topValue = Math.max(Math.ceil(high / step) * step, bottomValue + step);

    // „+ 0" macht aus −0 eine 0.
    const format = (value, digits = decimals) => (Number(value.toFixed(digits)) + 0).toLocaleString('de-DE', { minimumFractionDigits: digits, maximumFractionDigits: digits });
    const axisDigits = Math.max(0, -Math.floor(Math.log10(step) + 1e-9));
    const describe = ([timestamp, value, level]) => `${formatTime(timestamp)}: ${format(value)}${unit ? ` ${unit}` : ''}${level ? `, ${WORDS[level]}` : ''}`;

    let selected = null;
    let scale = null;
    let cursor = null;

    Object.entries({ tabindex: '0', role: 'slider', 'aria-valuemin': '0', 'aria-valuemax': String(points.length - 1) })
        .forEach(([key, value]) => root.setAttribute(key, value));

    function select(index) {
        selected = index === null ? null : Math.max(0, Math.min(points.length - 1, index));
        const current = selected ?? points.length - 1;
        root.setAttribute('aria-valuenow', String(current));
        root.setAttribute('aria-valuetext', describe(points[current]));
        readout.textContent = selected === null ? summary : describe(points[selected]);

        cursor.replaceChildren();
        if (selected === null) return;
        const x = scale.x(points[selected][0]);
        cursor.append(
            svgNode('path', { class: 'verlauf__zeiger', d: `M${x},${MARGIN.top}V${scale.y(bottomValue)}` }),
            svgNode('circle', { class: 'verlauf__punkt verlauf__punkt--gewaehlt', cx: x, cy: scale.y(points[selected][1]), r: 5 }),
        );
    }

    function draw() {
        const width = root.clientWidth, height = root.clientHeight;
        if (!width || !height) return;

        const bottom = height - MARGIN.bottom;
        // Links bleibt eine Spalte für die Achsenwerte frei.
        const left = Math.max(format(bottomValue, axisDigits).length, format(topValue, axisDigits).length) * DIGIT_WIDTH + 8;
        const secondWidth = (width - left - MARGIN.right) / (until - from);
        scale = {
            // Ein Wert steht in der Mitte seiner Stunde.
            x: (timestamp) => left + (timestamp + HOUR / 2 - from) * secondWidth,
            y: (value) => bottom - ((value - bottomValue) / (topValue - bottomValue)) * (bottom - MARGIN.top),
        };

        const svg = svgNode('svg', { width, height, viewBox: `0 0 ${width} ${height}`, 'aria-hidden': 'true' });

        const lines = Math.round((topValue - bottomValue) / step);
        for (let i = 0; i <= lines; i++) {
            const value = bottomValue + i * step;
            const y = Math.round(scale.y(value));
            svg.append(
                svgNode('path', { class: 'verlauf__gitter', d: `M${left},${y + 0.5}H${width}` }),
                svgNode('text', { x: left - 8, y: y + 5, 'text-anchor': 'end' }, format(value, axisDigits)),
            );
        }

        // Tagesbeginn als kleiner Strich, beschriftet nur, was nebeneinander passt.
        const every = Math.ceil(DAY_LABEL_WIDTH / (24 * HOUR * secondWidth));
        days.forEach(([timestamp, weekday, date], index) => {
            const x = Math.round(left + (Number(timestamp) - from) * secondWidth) + 0.5;
            svg.append(svgNode('path', { class: 'verlauf__gitter', d: `M${x},${bottom}v6` }));
            if (index % every === 0 && x + DAY_LABEL_WIDTH - 8 <= width) svg.append(svgNode('text', { x: x - 0.5, y: height - 4 }, `${weekday} ${date}`));
        });

        segments(points).forEach((segment) => {
            if (segment.length === 1) {
                svg.append(svgNode('circle', { class: 'verlauf__punkt', cx: scale.x(segment[0][0]), cy: scale.y(segment[0][1]), r: 2.5 }));
                return;
            }
            svg.append(svgNode('path', { class: 'verlauf__linie', d: `M${segment.map(([timestamp, value]) => `${scale.x(timestamp).toFixed(1)},${scale.y(value).toFixed(1)}`).join('L')}` }));
        });

        cursor = svgNode('g');
        svg.append(cursor);
        root.replaceChildren(svg);
        select(selected);
    }

    // Der Wert, der dem Zeiger am nächsten liegt
    function indexAt(event) {
        const x = event.clientX - root.getBoundingClientRect().left;
        return points.reduce((nearest, point, index) => (Math.abs(scale.x(point[0]) - x) < Math.abs(scale.x(points[nearest][0]) - x) ? index : nearest), 0);
    }

    root.addEventListener('pointerdown', (event) => {
        if (event.button !== 0) return;
        root.setPointerCapture(event.pointerId);
        select(indexAt(event));
    });
    root.addEventListener('pointermove', (event) => {
        if (event.pointerType === 'mouse' || root.hasPointerCapture(event.pointerId)) select(indexAt(event));
    });
    root.addEventListener('pointerleave', (event) => {
        // Nach dem Antippen bleibt die Ablesung stehen, bis woanders getippt wird.
        if (event.pointerType === 'mouse') select(null);
    });
    root.addEventListener('pointercancel', () => select(null)); // Der Browser scrollt.
    document.addEventListener('pointerdown', (event) => {
        if (selected !== null && !root.contains(event.target)) select(null);
    });
    root.addEventListener('focus', () => { if (selected === null) select(points.length - 1); });
    root.addEventListener('blur', () => select(null));
    root.addEventListener('keydown', (event) => {
        const current = selected ?? points.length - 1;
        const target = {
            ArrowLeft: current - 1, ArrowDown: current - 1, ArrowRight: current + 1, ArrowUp: current + 1,
            PageDown: current - 24, PageUp: current + 24, Home: 0, End: points.length - 1, Escape: null,
        }[event.key];
        if (target === undefined || event.altKey || event.ctrlKey || event.metaKey) return;
        event.preventDefault();
        select(target);
    });

    draw();
    new ResizeObserver(draw).observe(root);
}
