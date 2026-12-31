// Silvester-Diagramm: 24 Stundenmittel von 12 bis 12 Uhr, Mitternacht genau in der Mitte.
// Reines SVG ohne Bibliothek. Aussehen kommt vollständig aus assets/scss/_silvester.scss.
//
// data = { hours: ['12 bis 13 Uhr', …], main: Serie, comparisons: [Serie, …] }
// Serie = { label: '2025/26', note: string|null, values: [Zahl|null, …] }

const SVG_NS = 'http://www.w3.org/2000/svg';
const HOURS = 24;
const MIDNIGHT = 12; // Index der Stunde 0 bis 1 Uhr
const MARGIN = { top: 26, bottom: 26 };
const LABEL_STEP = 18;

const svgNode = (name, attributes = {}, text = null) => {
    const node = document.createElementNS(SVG_NS, name);
    Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
    if (text !== null) node.textContent = text;
    return node;
};

const htmlNode = (name, className, text = null) => {
    const node = document.createElement(name);
    if (className) node.className = className;
    if (text !== null) node.textContent = text;
    return node;
};

const lastIndex = (values) => values.reduce((last, value, index) => (value === null ? last : index), -1);
const peakIndex = (values) => values.reduce((peak, value, index) => (value !== null && (peak < 0 || value > values[peak]) ? index : peak), -1);

// Zusammenhängende Abschnitte: Über fehlende Stunden wird nie hinweggezeichnet.
function segments(values) {
    const result = [];
    values.forEach((value, index) => {
        if (value === null) return;
        if (index === 0 || values[index - 1] === null) result.push([]);
        result[result.length - 1].push({ index, value });
    });
    return result;
}

// Monotone kubische Interpolation (nach Steffen): Die Kurve geht durch jeden Wert
// und verlässt zwischen zwei Werten nie deren Bereich.
export function monotonePath(points) {
    if (points.length < 2) return '';

    const slopes = points.slice(1).map((point, i) => (point.y - points[i].y) / (point.x - points[i].x));
    const tangents = points.map((point, i) => {
        if (i === 0 || i === points.length - 1) return null;
        const before = slopes[i - 1], after = slopes[i];
        if (before * after <= 0) return 0;
        return Math.sign(before) * Math.min(Math.abs(before), Math.abs(after), Math.abs(before + after) / 4) * 2;
    });
    const edge = (slope, neighbour) => (neighbour === null ? slope : (3 * slope - neighbour) / 2);
    const last = points.length - 1;
    tangents[0] = edge(slopes[0], tangents[1]);
    tangents[last] = edge(slopes[last - 1], last === 1 ? null : tangents[last - 1]);

    const f = (number) => number.toFixed(2);
    return points.slice(1).reduce((path, point, i) => {
        const start = points[i], third = (point.x - start.x) / 3;
        return path + `C${f(start.x + third)},${f(start.y + third * tangents[i])} ${f(point.x - third)},${f(point.y - third * tangents[i + 1])} ${f(point.x)},${f(point.y)}`;
    }, `M${f(points[0].x)},${f(points[0].y)}`);
}

// Runde Achsenschritte, höchstens fünf Linien.
function axisStep(maximum) {
    const magnitude = 10 ** Math.floor(Math.log10(Math.max(maximum, 10) / 4));
    return [1, 2, 5, 10].map((factor) => factor * magnitude).find((step) => maximum / step <= 5);
}

export default function createSilvesterChart(root, data) {
    const series = [data.main, ...data.comparisons];
    const allValues = series.flatMap((item) => item.values).filter((value) => value !== null);
    const step = axisStep(Math.max(...allValues));
    const axisMaximum = Math.ceil(Math.max(...allValues, step) / step) * step;
    const format = (value) => value.toLocaleString('de-DE');

    const readout = htmlNode('div', 'sv-readout');
    readout.setAttribute('aria-hidden', 'true'); // Der Regler nennt dieselben Werte in aria-valuetext.
    const plot = htmlNode('div', 'sv-plot');
    Object.entries({
        tabindex: '0', role: 'slider', 'aria-label': 'Feinstaub je Stunde, mit den Pfeiltasten ablesen',
        'aria-valuemin': '0', 'aria-valuemax': String(HOURS - 1),
    }).forEach(([key, value]) => plot.setAttribute(key, value));
    root.replaceChildren(readout, plot);

    let selected = null;
    let scale = null;
    let cursor = null;

    const describe = (index) => `${data.hours[index]}: ` + series
        .map((item) => `${item.label} ${item.values[index] === null ? 'kein Wert' : format(item.values[index]) + ' Mikrogramm'}`)
        .join(', ');

    function renderReadout() {
        if (selected === null) {
            readout.replaceChildren(htmlNode('span', '', 'Feinstaub je Stunde, in Mikrogramm je Kubikmeter Luft'));
            return;
        }
        const values = htmlNode('div', 'sv-readout__values');
        series.forEach((item, i) => {
            const entry = htmlNode('div', 'sv-readout__item' + (i === 0 ? ' sv-readout__item--main' : ''));
            const value = item.values[selected];
            entry.append(htmlNode('b', '', value === null ? '–' : format(value)), htmlNode('span', '', item.label.slice(2)));
            values.append(entry);
        });
        const missing = series.some((item) => item.values[selected] === null);
        readout.replaceChildren(
            htmlNode('span', 'sv-readout__hour', `${data.hours[selected]}, in µg/m³${missing ? ' (–: kein Wert)' : ''}`),
            values,
        );
    }

    function renderCursor() {
        cursor.replaceChildren();
        if (selected === null) return;
        const x = scale.x(selected);
        // Nur bis zum höchsten Punkt der Stunde, damit die Linie keine Beschriftung durchkreuzt.
        const highest = Math.max(0, ...series.map((item) => item.values[selected] ?? 0));
        cursor.append(svgNode('path', { class: 'sv-cursor', d: `M${x},${scale.y(highest)}V${scale.y(0)}` }));
        [...series].reverse().forEach((item) => {
            const value = item.values[selected];
            if (value === null) return;
            const main = item === data.main;
            cursor.append(svgNode('circle', { class: 'sv-dot' + (main ? ' sv-dot--main' : ''), cx: x, cy: scale.y(value), r: main ? 6 : 4 }));
        });
    }

    function select(index) {
        selected = index === null ? null : Math.max(0, Math.min(HOURS - 1, index));
        const current = selected ?? MIDNIGHT;
        plot.setAttribute('aria-valuenow', String(current));
        plot.setAttribute('aria-valuetext', describe(current));
        renderReadout();
        renderCursor();
    }

    // Vorjahre: Ihre Spitzen liegen fast aufeinander. Die Namen stehen deshalb als Spalte in der
    // freien Fläche rechts daneben, jeder mit einer feinen Linie zu seiner Spitze.
    function comparisonLabels(svg) {
        const labels = data.comparisons
            .filter((item) => !item.note && peakIndex(item.values) >= 0)
            .map((item) => {
                const peak = peakIndex(item.values);
                return { item, x: scale.x(peak), y: scale.y(item.values[peak]), value: item.values[peak] };
            })
            .sort((a, b) => a.y - b.y);
        if (!labels.length) return;

        const middle = labels.reduce((sum, label) => sum + label.y, 0) / labels.length;
        const top = Math.max(MARGIN.top + 10, middle - ((labels.length - 1) * LABEL_STEP) / 2);
        const column = rightColumn();
        labels.forEach((label, i) => {
            const y = top + i * LABEL_STEP;
            svg.append(
                svgNode('path', { class: 'sv-leader', d: `M${label.x + 5},${label.y}L${column - 5},${y}` }),
                svgNode('text', { x: column, y: y + 4.5 }, `${label.item.label}: ${format(label.value)}`),
            );
        });
    }

    // Mitte des untersten Streifens zwischen zwei Gitterlinien, in dem zwischen left und right keine Kurve liegt.
    function freeBand(left, right) {
        const from = Math.max(0, Math.ceil(left / scale.hour - 1));
        const to = Math.min(HOURS - 1, Math.floor(right / scale.hour));
        const highest = Math.max(0, ...series.flatMap((item) => item.values.slice(from, to + 1).filter((value) => value !== null)));
        return scale.y(Math.min((Math.ceil(highest / step) + 0.5) * step, axisMaximum - 0.5 * step));
    }

    // Zwei Textzeilen, senkrecht um y zentriert.
    function twoLines(svg, className, x, y, anchor, lines) {
        const gap = className ? 19 : 16;
        const group = svgNode('g');
        lines.forEach((line, i) => group.append(svgNode('text', { class: className, x, y: y + 5 + (i - 0.5) * gap, 'text-anchor': anchor }, line)));
        svg.append(group);
        return group;
    }

    const rightColumn = () => scale.x(MIDNIGHT) + Math.max(30, scale.hour * 2);

    // Liefert die Beschriftung neben der Spitze (als Hindernis) und ob sie links von Mitternacht den Platz des Hinweis-Jahrs belegt.
    function mainLabel(svg) {
        const { values, label } = data.main;
        const peak = peakIndex(values);
        const finished = peak === MIDNIGHT;
        const index = finished ? peak : lastIndex(values);
        if (index < 0) return { obstacle: null, takesLeft: false };

        const px = scale.x(index), py = scale.y(values[index]);
        const lines = [label, `${format(values[index])} µg/m³`];
        const dot = svgNode('circle', { class: 'sv-dot sv-dot--main', cx: px, cy: py, r: 6 });
        if (finished) {
            const y = Math.max(py, MARGIN.top + 14) + 4;
            const group = twoLines(svg, 'sv-label-main', scale.x(MIDNIGHT) - scale.hour / 2 - 10, y, 'end', lines);
            svg.append(dot);
            return { obstacle: group, takesLeft: false };
        }

        // Unvollständige Nacht: Text in die freie Fläche über dem letzten Punkt, mit feiner Linie dorthin.
        const takesLeft = index < MIDNIGHT;
        const group = twoLines(svg, 'sv-label-main', 0, 0, 'start', lines);
        const textWidth = group.getBBox().width;
        const [minimum, maximum] = takesLeft
            ? [26, scale.hour * MIDNIGHT - 10 - textWidth]
            : [rightColumn(), scale.hour * HOURS - textWidth];
        const x = Math.max(minimum, Math.min(maximum, px - textWidth / 2));
        const y = freeBand(x, x + textWidth);
        group.setAttribute('transform', `translate(${x},${y})`);
        svg.append(
            svgNode('path', { class: 'sv-leader', d: `M${Math.max(x, Math.min(x + textWidth, px))},${y + 21}L${px},${py - 8}` }),
            dot,
        );
        return { obstacle: null, takesLeft };
    }

    // Jahre mit Hinweis (Verkaufsverbot) links, wo unter der Spitze Platz ist. Steht dort schon
    // die unvollständige Nacht, weichen sie nach rechts aus.
    function notedLabels(svg, { obstacle, takesLeft }) {
        data.comparisons.filter((item) => item.note && peakIndex(item.values) >= 0).forEach((item) => {
            const peak = peakIndex(item.values);
            const px = scale.x(peak), py = scale.y(item.values[peak]);
            const lines = [`${item.label}: ${format(item.values[peak])}`, item.note];
            const x = takesLeft ? rightColumn() : scale.x(MIDNIGHT) - Math.max(26, scale.hour * 1.6);
            let y = takesLeft ? freeBand(x, x + 90) : scale.y(1.5 * step);
            const group = twoLines(svg, '', x, y, takesLeft ? 'start' : 'end', lines);

            if (obstacle) {
                const a = obstacle.getBBox(), b = group.getBBox();
                const overlaps = a.x < b.x + b.width && b.x < a.x + a.width && a.y < b.y + b.height + 4 && b.y < a.y + a.height + 4;
                if (overlaps) {
                    const shift = a.y - 24 - y;
                    group.setAttribute('transform', `translate(0,${shift})`);
                    y += shift;
                }
            }
            svg.append(
                svgNode('path', { class: 'sv-leader', d: takesLeft ? `M${x - 5},${y}L${px + 3},${py - 3}` : `M${x + 5},${y}L${px - 3},${py - 3}` }),
                svgNode('circle', { class: 'sv-dot', cx: px, cy: py, r: 4 }),
            );
        });
    }

    function draw() {
        const width = plot.clientWidth, height = plot.clientHeight;
        if (!width || !height) return;

        const hour = width / HOURS;
        const bottom = height - MARGIN.bottom;
        scale = {
            hour,
            // Stundenmittel sitzen in der Mitte ihrer Stunde, nie auf der vollen Stunde.
            x: (index) => (index + 0.5) * hour,
            y: (value) => bottom - (value / axisMaximum) * (bottom - MARGIN.top),
        };

        const svg = svgNode('svg', { width, height, viewBox: `0 0 ${width} ${height}`, 'aria-hidden': 'true' });
        plot.replaceChildren(svg);

        for (let value = 0; value <= axisMaximum; value += step) {
            const y = Math.round(scale.y(value)) + 0.5;
            svg.append(svgNode('path', { class: 'sv-grid', d: `M0,${y}H${width}` }));
            if (value > 0) svg.append(svgNode('text', { x: 0, y: y - 5 }, format(value)));
        }

        const center = width / 2;
        svg.append(
            svgNode('path', { class: 'sv-midnight', d: `M${center},${MARGIN.top - 8}V${bottom}` }),
            svgNode('text', { class: 'sv-label-midnight', x: center, y: 12, 'text-anchor': 'middle' }, 'Mitternacht'),
        );
        [[0, '12 Uhr', 'start'], [6, '18 Uhr', 'middle'], [12, '0 Uhr', 'middle'], [18, '6 Uhr', 'middle'], [24, '12 Uhr', 'end']]
            .forEach(([position, text, anchor]) => svg.append(svgNode('text', { x: position * hour, y: height - 6, 'text-anchor': anchor }, text)));

        const paths = (values) => segments(values).map((segment) => segment.map((point) => ({ x: scale.x(point.index), y: scale.y(point.value) })));

        [...data.comparisons].reverse().forEach((item) => paths(item.values).forEach((points) => {
            svg.append(svgNode('path', { class: 'sv-compare', d: monotonePath(points) }));
        }));
        comparisonLabels(svg);

        paths(data.main.values).forEach((points) => {
            if (points.length === 1) {
                svg.append(svgNode('circle', { class: 'sv-dot sv-dot--main', cx: points[0].x, cy: points[0].y, r: 5 }));
                return;
            }
            svg.append(svgNode('path', { class: 'sv-curve', d: monotonePath(points), pathLength: 1 }));
        });
        notedLabels(svg, mainLabel(svg));

        cursor = svgNode('g');
        svg.append(cursor);
        select(selected);
    }

    const indexAt = (event) => Math.floor(((event.clientX - plot.getBoundingClientRect().left) / plot.clientWidth) * HOURS);

    plot.addEventListener('pointerdown', (event) => {
        if (event.button !== 0) return;
        plot.setPointerCapture(event.pointerId);
        select(indexAt(event));
    });
    plot.addEventListener('pointermove', (event) => {
        if (event.pointerType === 'mouse' || plot.hasPointerCapture(event.pointerId)) select(indexAt(event));
    });
    plot.addEventListener('pointerleave', (event) => {
        // Nach dem Antippen bleibt die Ablesung stehen, bis woanders getippt wird.
        if (event.pointerType === 'mouse') select(null);
    });
    plot.addEventListener('pointercancel', () => select(null)); // Der Browser scrollt.
    document.addEventListener('pointerdown', (event) => {
        if (selected !== null && !plot.contains(event.target)) select(null);
    });
    plot.addEventListener('focus', () => { if (selected === null) select(MIDNIGHT); });
    plot.addEventListener('blur', () => select(null));
    plot.addEventListener('keydown', (event) => {
        const current = selected ?? MIDNIGHT;
        const target = {
            ArrowLeft: current - 1, ArrowDown: current - 1, ArrowRight: current + 1, ArrowUp: current + 1,
            Home: 0, End: HOURS - 1, Escape: null,
        }[event.key];
        if (target === undefined || event.altKey || event.ctrlKey || event.metaKey) return;
        event.preventDefault();
        select(target);
    });

    root.classList.add('is-entering');
    draw();
    root.addEventListener('animationend', (event) => {
        if (event.animationName === 'sv-draw') root.classList.remove('is-entering');
    });
    let drawnWidth = plot.clientWidth, drawnHeight = plot.clientHeight;
    new ResizeObserver(() => {
        if (plot.clientWidth === drawnWidth && plot.clientHeight === drawnHeight) return;
        drawnWidth = plot.clientWidth;
        drawnHeight = plot.clientHeight;
        root.classList.remove('is-entering');
        draw();
    }).observe(plot);
}
