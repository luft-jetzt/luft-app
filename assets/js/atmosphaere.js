// luft.jetzt: JavaScript des Seitengerüsts, ohne Bootstrap und jQuery.
// Leaflet und das Silvester-Diagramm werden nur auf den Seiten nachgeladen, die sie brauchen.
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

function init() { initPageHeader(); initLocate(); initPlaceSearch(); initSmallMaps(); initOverviewMap(); initSilvesterChart(); initTimeAgo(); }
if (document.readyState !== 'loading') init();
else document.addEventListener('DOMContentLoaded', init);
