// The live parts of the pages: the snapshots of the firehose worker, pushed
// by the Mercure hub, rendered into the elements marked with data-live; the
// analyses streamed by /analyze; and the restart button, for the stage.

export const number = new Intl.NumberFormat('en');
export const decimal = new Intl.NumberFormat('en', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
export const plural = (count, word) => `${number.format(count)} ${word}${count === 1 ? '' : 's'}`;
const signed = (delta) => (delta > 0 ? '+' : '') + number.format(delta);
const deltaClass = (delta) => (delta > 0 ? 'plus' : delta < 0 ? 'minus' : '');

// builds an element; children are nodes or text, never HTML
export function h(tag, attributes = {}, ...children) {
    const element = document.createElement(tag);
    for (const [name, value] of Object.entries(attributes)) {
        if (value === null || value === undefined || value === false) continue;
        if (name === 'class') element.className = value;
        else if (name === 'style') element.style.cssText = value;
        else if (name.startsWith('data-')) element.dataset[name.slice(5).replace(/-(\w)/g, (_, c) => c.toUpperCase())] = value;
        else element.setAttribute(name, value);
    }
    element.append(...children.filter((child) => child !== null && child !== undefined));

    return element;
}

export function ago(seconds) {
    if (seconds < 60) return `${Math.round(seconds)}s ago`;
    if (seconds < 3600) return `${Math.round(seconds / 60)} min ago`;

    return `${(seconds / 3600).toFixed(1)} h ago`;
}

// counts are scaled from zero, other values from their own minimum
export function sparkline(svg, values, fromZero = true, width = 300, height = 60) {
    const min = fromZero ? 0 : Math.min(...values);
    const range = Math.max(1, Math.max(...values) - min);
    const step = width / Math.max(1, values.length - 1);
    const points = values.map((value, i) => [i * step, height - 2 - ((value - min) / range) * (height - 6)]);
    const line = points.map(([x, y], i) => `${i ? 'L' : 'M'}${x.toFixed(1)},${y.toFixed(1)}`).join('');
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    svg.setAttribute('preserveAspectRatio', 'none');
    svg.replaceChildren();
    svg.insertAdjacentHTML('beforeend', `<path class="area" d="${line}L${width},${height}L0,${height}Z"/><path class="line" d="${line}"/>`);
}

// calls back with the page of a wiki the pointer selects in root. The lists
// re-render four times a second, and a click needs the press and the release on
// the same element: a render in between loses it. So a mouse press selects;
// touch keeps the click, or scrolling a list would open what it starts on.
export function onPage(root, callback) {
    let pressedAt = 0;
    root.addEventListener('pointerdown', (event) => {
        const page = event.target.closest('[data-title]');
        if (!page || 0 !== event.button || 'touch' === event.pointerType) return;
        pressedAt = Date.now();
        callback(page, event);
    });
    root.addEventListener('click', (event) => {
        const page = event.target.closest('[data-title]');
        if (page && Date.now() - pressedAt > 1000) callback(page, event);
    });
}

// a page of a wiki, which opens its analysis when clicked
function pageItem(page, ...extra) {
    return h('li', { 'data-title': page.title, 'data-site': page.site, title: `${page.title} on ${page.site}` },
        h('span', { class: 'title' }, page.title),
        h('span', { class: 'site' }, page.site),
        ...extra,
    );
}

const typeLabels = { edit: 'edits', new: 'new pages', log: 'log events', categorize: 'categories', other: 'other' };

// what changed since the first snapshot this page got, across restarts
let counted = null;
let sinceLoad = 0;

const renderers = {
    status(element, snapshot) {
        element.className = `pill ${snapshot.connected ? 'on' : 'off'}`;
        element.textContent = snapshot.connected ? (snapshot.source === 'replay' ? 'replay' : 'live') : (snapshot.error ? 'reconnecting' : 'connecting');
        element.title = snapshot.error || '';
    },
    run: (element, snapshot) => (element.textContent = snapshot.run),
    rate: (element, snapshot) => (element.textContent = decimal.format(snapshot.rate)),
    timeline: (element, snapshot) => sparkline(element, snapshot.timeline),
    total: (element, snapshot) => (element.textContent = number.format(snapshot.total)),
    uptime: (element, snapshot) => (element.textContent = ago(snapshot.updatedAt - snapshot.startedAt)),
    sinceLoad: (element) => (element.textContent = number.format(sinceLoad)),
    publishedIn: (element, snapshot) => (element.textContent = decimal.format(snapshot.publishedIn ?? 0)),
    humans: (element, snapshot) => (element.textContent = number.format(snapshot.humans)),
    bots: (element, snapshot) => (element.textContent = number.format(snapshot.bots)),
    humansBar: (element, snapshot) => (element.style.width = `${(100 * snapshot.humans) / (snapshot.humans + snapshot.bots || 1)}%`),
    botsBar: (element, snapshot) => (element.style.width = `${(100 * snapshot.bots) / (snapshot.humans + snapshot.bots || 1)}%`),
    types(element, snapshot) {
        const most = Math.max(1, ...Object.values(snapshot.types));
        element.replaceChildren(...Object.entries(snapshot.types).map(([type, count]) => h('li', {},
            h('span', {}, typeLabels[type] || type),
            h('span', { class: 'bar', style: `width: ${(100 * count) / most}%` }),
            h('span', { class: 'count' }, number.format(count)),
        )));
    },
    sites(element, snapshot) {
        const busiest = Math.max(1, ...snapshot.sites.map((site) => site.count));
        element.replaceChildren(...snapshot.sites.slice(0, +(element.dataset.limit || 8)).map((site) => h('li', { style: `--w: ${(100 * site.count) / busiest}%` },
            h('span', {}, site.site),
            h('span', { class: 'count' }, number.format(site.count)),
        )));
    },
    hot(element, snapshot) {
        element.replaceChildren(...snapshot.hot.slice(0, +(element.dataset.limit || 8)).map((page) => pageItem(page,
            h('span', { class: 'num' }, `${plural(page.edits, 'edit')}, ${plural(page.editors, 'editor')}`),
        )));
    },
    biggest(element, snapshot) {
        element.replaceChildren(...snapshot.biggest.map((change) => pageItem(change,
            h('span', { class: `num ${deltaClass(change.delta)}` }, `${signed(change.delta)} B`),
        )));
    },
    // only the new entries are added, so they come in one by one
    ticker(element, snapshot) {
        const last = +(element.dataset.last || 0);
        const fresh = snapshot.ticker.filter((change) => change.time > last);
        if (snapshot.ticker.length) element.dataset.last = snapshot.ticker[0].time;
        element.prepend(...fresh.map((change) => pageItem(change,
            change.type === 'new' ? h('span', { class: 'badge new' }, 'new') : null,
            change.bot ? h('span', { class: 'badge' }, 'bot') : null,
            change.delta === null ? null : h('span', { class: `num ${deltaClass(change.delta)}` }, signed(change.delta)),
        )));
        const limit = +(element.dataset.limit || 14);
        while (element.children.length > limit) element.lastElementChild.remove();
    },
};

// a block marked data-pause-on-hover holds still under the mouse, to be read
// or clicked, and catches up when the mouse leaves; touch screens keep their
// updates, as a tap leaves a hover behind
const hovering = matchMedia('(hover: hover)');

export function render(root, snapshot) {
    if (counted) sinceLoad += snapshot.run === counted.run ? Math.max(0, snapshot.total - counted.total) : snapshot.total;
    counted = snapshot;
    for (const block of root.querySelectorAll('[data-pause-on-hover]')) block.toggleAttribute('data-paused', hovering.matches && block.matches(':hover'));
    for (const element of root.querySelectorAll('[data-live]')) {
        if (element.closest('[data-paused]')) continue;
        renderers[element.dataset.live.replace(/-(\w)/g, (_, c) => c.toUpperCase())]?.(element, snapshot);
    }
}

// follows the hub, or polls when it is out of reach: feeds maps the type of
// the events to {on, fallback}, "message" for the untyped ones
export function subscribe(hubUrl, feeds) {
    const source = new EventSource(hubUrl);
    let failures = 0;
    for (const [type, feed] of Object.entries(feeds)) {
        source.addEventListener(type, (event) => {
            failures = 0;
            feed.on(JSON.parse(event.data));
        });
    }
    source.onerror = () => {
        if (++failures < 5) return;
        source.close();
        for (const feed of Object.values(feeds)) {
            setInterval(async () => {
                try {
                    feed.on(await (await fetch(feed.fallback)).json());
                } catch {
                    // next second
                }
            }, 1000);
        }
    };
}

// the stage token, given once as ?stage=<token> to a page of the deck
const storage = (() => {
    try {
        return localStorage;
    } catch {
        return {};
    }
})();
const query = new URLSearchParams(location.search);
if (query.has('stage')) {
    storage.stageToken = query.get('stage');
    query.delete('stage');
    history.replaceState(null, '', `${location.pathname}${query.size ? `?${query}` : ''}${location.hash}`);
}

// what changes the room or the server: refused without the stage token
export async function cue(url, toast) {
    const response = await fetch(url, { method: 'POST', headers: storage.stageToken ? { Authorization: `Bearer ${storage.stageToken}` } : {} });
    if (response.ok || !toast) return response.ok;
    toast.textContent = 401 === response.status ? 'This needs the stage token: open the deck once with ?stage=<token>' : `The server said ${response.status}`;
    toast.hidden = false;
    setTimeout(() => (toast.hidden = true), 5000);

    return false;
}

function columns(values) {
    const max = Math.max(1, ...values);

    return h('div', { class: 'columns' }, ...values.map((value) => h('span', { style: `height: ${(100 * value) / max}%`, title: number.format(value) })));
}

function sizeChart(sizes) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.classList.add('spark', 'size');
    sparkline(svg, sizes, false);

    return svg;
}

function renderReport(report) {
    const views = report.views ? report.views.reduce((sum, value) => sum + value, 0) : null;
    const since = report.since ? new Date(report.since).toLocaleDateString('en', { dateStyle: 'medium' }) : '?';

    return h('div', { class: 'report' },
        h('div', { class: 'kpis' },
            h('div', {}, h('strong', {}, number.format(report.revisions)), h('span', {}, `edits since ${since}`)),
            h('div', {}, h('strong', {}, number.format(report.editors)), h('span', {}, 'editors')),
            h('div', {}, h('strong', {}, views === null ? 'n/a' : number.format(views)), h('span', {}, 'views, 30 days')),
        ),
        h('h3', {}, 'Edits per day, last 14 days'),
        columns(report.editsPerDay),
        report.views ? h('h3', {}, 'Views per day, last 30 days') : null,
        report.views ? columns(report.views) : null,
        report.size.length > 1 ? h('h3', { class: 'size' }, `Page size over these edits, ${number.format(report.size.at(-1))} bytes now`) : null,
        report.size.length > 1 ? sizeChart(report.size) : null,
        h('h3', { class: 'editors' }, 'Top editors'),
        h('ol', { class: 'editors' }, ...report.topEditors.map((editor) => h('li', {}, `${editor.user}, ${plural(editor.edits, 'edit')}`))),
    );
}

// streams the analysis of a page into a panel holding [data-analysis] parts
export function analyze(panel, analyzeUrl, site, title) {
    panel.analysis?.close();
    const part = (name) => panel.querySelector(`[data-analysis="${name}"]`);
    part('title').textContent = title;
    const link = part('link');
    if (link) {
        link.textContent = site;
        link.href = `https://${site}/wiki/${encodeURIComponent(title.replaceAll(' ', '_'))}`;
    }
    // the intro of the talk doesn't tell yet where the analysis runs
    const quiet = panel.closest('[data-intro]');
    part('bar').style.width = '2%';
    part('step').textContent = quiet ? 'Analyzing…' : 'Sending the task to the analyzer pool…';
    part('report').replaceChildren();

    const source = panel.analysis = new EventSource(`${analyzeUrl}?${new URLSearchParams({ domain: site, title })}`);
    const started = performance.now();
    source.addEventListener('progress', (event) => {
        const update = JSON.parse(event.data);
        part('bar').style.width = `${update.progress}%`;
        part('step').textContent = quiet ? update.step : `${update.step}, on analyzer thread ${update.thread}`;
    });
    source.addEventListener('report', (event) => {
        const { report } = JSON.parse(event.data);
        part('bar').style.width = '100%';
        part('step').textContent = `Done in ${Math.round(performance.now() - started)} ms${quiet ? '' : ` by analyzer thread ${report.thread}`}${report.archived ? ', from the archive: the network is down' : ''}`;
        part('report').replaceChildren(renderReport(report));
    });
    source.addEventListener('failure', (event) => {
        part('step').replaceChildren(h('span', { class: 'error' }, JSON.parse(event.data).error));
    });
    source.addEventListener('end', () => source.close());
    source.onerror = () => {
        source.close();
        if (!part('report').children.length) {
            part('step').replaceChildren(h('span', { class: 'error' }, 'The analysis could not be streamed.'));
        }
    };
}

export function stopAnalysis(panel) {
    panel.analysis?.close();
}

// restarts the workers through the app, which calls the admin API
export async function restart(url, toast) {
    if (!await cue(url, toast) || !toast) return;
    toast.textContent = 'Restarting the workers: the page keeps the last snapshot until the new run publishes';
    toast.hidden = false;
    setTimeout(() => (toast.hidden = true), 5000);
}
