// luft.jetzt: JavaScript des Seitengerüsts, ohne Bootstrap und jQuery.
// Leaflet und die Diagramme werden nur auf den Seiten nachgeladen, die sie brauchen.
import initLocate from './modules/Locate';
import initPageHeader from './modules/PageHeader';
import initPlaceSearch from './modules/PlaceSearch';
import { initOverviewMap, initSmallMaps } from './modules/StationMap';
import { initTimeAgo } from './modules/TimeAgo';

// Silvester-Diagramm (/silvester): eigenes kleines SVG-Modul, nur dort nachgeladen.
async function initSilvesterChart() {
    const el = document.querySelector('[data-silvester-chart]');
    if (!el) return;

    const { default: createSilvesterChart } = await import('./modules/SilvesterChart');
    createSilvesterChart(el, JSON.parse(el.dataset.silvesterChart));
}

// Frühere Messwerte einer Station: ein Diagramm je Schadstoff, ebenfalls nur dort nachgeladen.
async function initHistoryCharts() {
    const charts = document.querySelectorAll('[data-verlauf]');
    if (!charts.length) return;

    const { default: createHistoryChart } = await import('./modules/HistoryChart');
    charts.forEach((el) => createHistoryChart(el, JSON.parse(el.dataset.verlauf)));
}

function init() { initPageHeader(); initLocate(); initPlaceSearch(); initSmallMaps(); initOverviewMap(); initSilvesterChart(); initHistoryCharts(); initTimeAgo(); }
if (document.readyState !== 'loading') init();
else document.addEventListener('DOMContentLoaded', init);
