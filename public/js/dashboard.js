// The dashboard: the first snapshot comes with the page, the next ones from
// the Mercure hub; a click on a page opens its analysis in the drawer.
import { analyze, render, restart, stopAnalysis, subscribe } from './live.js';

const app = document.getElementById('app');
const drawer = document.getElementById('drawer');

render(app, JSON.parse(app.dataset.snapshot));
subscribe(app.dataset.hub, { message: { on: (snapshot) => render(app, snapshot), fallback: app.dataset.stats } });

function open(site, title) {
    drawer.hidden = false;
    analyze(drawer, app.dataset.analyze, site, title);
}

document.addEventListener('click', (event) => {
    const page = event.target.closest('[data-title]');
    if (page) open(page.dataset.site, page.dataset.title);
});

drawer.querySelector('.close').addEventListener('click', () => {
    stopAnalysis(drawer);
    drawer.hidden = true;
});

document.getElementById('restart')?.addEventListener('click', () => restart(app.dataset.restart, document.getElementById('toast')));

// #analyze/<site>/<title> opens an analysis right away, for links and demos
const [, site, ...title] = decodeURIComponent(location.hash).split('/');
if (location.hash.startsWith('#analyze/') && site && title.length) open(site, title.join('/'));
