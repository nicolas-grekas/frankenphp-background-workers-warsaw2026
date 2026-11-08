// The deck: one section per slide, the next key reveals the steps of a slide
// then moves on. "s" opens the presenter view, synced through a
// BroadcastChannel; "f" toggles fullscreen, "b" blacks the screen out. In
// the presenter view, "t" or a click on the clock pauses and resumes it, "r"
// resets it. A step with data-cue cues the room or the server when the next
// key shows it, from the window that got the key.
import { analyze, cue, number, render, restart, stopAnalysis, subscribe } from './live.js';
import { renderRoom } from './room.js';
import { Xray } from './xray.js';

const deck = document.getElementById('deck');
const presenter = document.body.classList.contains('presenter');
const stages = [...document.querySelectorAll('.stage')];
const slides = (stage) => [...stage.querySelectorAll(':scope > .slide')];
const main = stages[0];
const count = slides(main).length;
const channel = new BroadcastChannel('frankenphp-talk');

let index = 0;
let step = 0;
let entered = null;

function fit() {
    for (const stage of stages) {
        const box = stage.parentElement.getBoundingClientRect();
        stage.style.setProperty('--scale', Math.min(box.width / 1920, box.height / 1080));
    }
}

function stepsOf(slide) {
    return [...slide.querySelectorAll('.step')];
}

function show(newIndex, newStep, broadcast = true) {
    index = Math.max(0, Math.min(count - 1, newIndex));
    const current = slides(main)[index];
    const steps = stepsOf(current);
    step = newStep === Infinity ? steps.length : Math.max(0, Math.min(steps.length, newStep));

    stages.forEach((stage, i) => {
        // the presenter view shows the next slide in its second stage
        const shown = presenter && i === 1 ? index + 1 : index;
        slides(stage).forEach((slide, j) => {
            slide.classList.toggle('current', j === shown);
            stepsOf(slide).forEach((element, k) => element.classList.toggle('shown', j !== index || k < step || (presenter && i === 1)));
        });
    });

    if (entered !== current) {
        if (entered) leave(entered);
        enter(current);
        entered = current;
    }
    deck.querySelector('.progressbar')?.style.setProperty('width', `${(100 * (index + 1)) / count}%`);
    for (const element of document.querySelectorAll('[data-slide-number]')) element.textContent = `${index + 1} / ${count}`;
    const notes = document.querySelector('.speaker-notes');
    if (notes) notes.innerHTML = current.querySelector('template.notes')?.innerHTML || '<p class="muted">No notes.</p>';
    history.replaceState(null, '', `#${index + 1}`);
    if (broadcast) channel.postMessage({ index, step });
}

function next() {
    const steps = stepsOf(slides(main)[index]);
    if (step < steps.length) {
        stage(steps[step]);
        show(index, step + 1);
    } else {
        show(index + 1, 0);
    }
}

function stage(element) {
    const toast = document.getElementById('toast');
    if ('restart' === element.dataset.cue) {
        restart(deck.dataset.restart, toast);
    } else if (element.dataset.cue) {
        cue(`${JSON.parse(deck.dataset.stage)[element.dataset.cue]}?seconds=${element.dataset.seconds || 60}`, toast);
    }
}

function previous() {
    step > 0 ? show(index, step - 1) : show(index - 1, Infinity);
}

channel.onmessage = ({ data }) => {
    if ('index' in data) show(data.index, data.step, false);
    if ('blackout' in data) document.body.classList.toggle('blackout', data.blackout);
};

function onKey(event) {
    if (event.target.closest?.('input, textarea') || event.metaKey || event.ctrlKey || event.altKey) return;
    switch (event.key) {
        case 'ArrowRight': case 'ArrowDown': case 'PageDown': case ' ': case 'Enter': case 'n':
            next();
            break;
        case 'ArrowLeft': case 'ArrowUp': case 'PageUp': case 'Backspace': case 'p':
            previous();
            break;
        case 'Home': show(0, 0); break;
        case 'End': show(count - 1, Infinity); break;
        case 'f':
            document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen();
            break;
        case 'b': case '.': {
            const blackout = !document.body.classList.contains('blackout');
            document.body.classList.toggle('blackout', blackout);
            channel.postMessage({ blackout });
            break;
        }
        case 's':
            window.open(`${location.pathname}?presenter${location.hash}`, 'frankenphp-talk-presenter', 'width=1400,height=850');
            break;
        case 't':
            toggleClock();
            break;
        case 'r':
            resetClock();
            break;
        default:
            return;
    }
    event.preventDefault();
}

document.addEventListener('keydown', onKey);

// the pages of the app shown full screen: the keys keep driving the deck
// after a click in them
for (const frame of main.querySelectorAll('iframe[data-src]')) {
    frame.addEventListener('load', () => frame.contentWindow.addEventListener('keydown', onKey));
}

// the widgets that poll while their slide is on screen
const pollers = new Map();

function poll(element, url, renderData, every = 1000) {
    const tick = async () => {
        try {
            renderData(await (await fetch(url)).json());
        } catch {
            // the next tick tries again
        }
    };
    tick();
    pollers.set(element, setInterval(tick, every));
}

// the x-ray of the process, fed by the hub and by /talk/xray while on screen
const xray = new Map();

function xrayOf(canvas) {
    if (!xray.has(canvas)) xray.set(canvas, new Xray(canvas));

    return xray.get(canvas);
}

function enter(slide) {
    for (const canvas of slide.querySelectorAll('canvas[data-xray]')) {
        const view = xrayOf(canvas);
        view.start();
        poll(canvas, deck.dataset.xray, (data) => view.sample(data), 250);
    }
    // loaded while on screen only, and never in the presenter view: each
    // page holds an event stream, and browsers allow 6 connections per host
    if (!presenter) {
        for (const frame of slide.querySelectorAll('iframe[data-src]')) frame.src = frame.dataset.src;
    }
    for (const element of slide.querySelectorAll('[data-probe]')) {
        poll(element, deck.dataset.probe, (data) => {
            for (const field of element.querySelectorAll('[data-field]')) {
                const value = data[field.dataset.field];
                field.textContent = field.dataset.field === 'bytes' ? `${(value / 1024).toFixed(1)}` : field.dataset.field === 'age' ? number.format(Math.round(value * 1000)) : value;
            }
        });
    }
    for (const element of slide.querySelectorAll('[data-threads]')) {
        poll(element, deck.dataset.threads, (threads) => {
            const roles = ['symfony', 'background', 'regular'];
            threads.sort((a, b) => roles.indexOf(a.role) - roles.indexOf(b.role));
            element.replaceChildren(...threads.map((thread) => Object.assign(document.createElement('span'), {
                className: `thread ${thread.role}${thread.busy ? ' busy' : ''}`,
                title: `${thread.role}, ${thread.state}, ${thread.requests} requests`,
            })));
            for (const counter of slide.querySelectorAll('[data-thread-count]')) {
                counter.textContent = threads.filter((thread) => thread.role === counter.dataset.threadCount).length;
            }
        });
    }
}

function leave(slide) {
    for (const [element, timer] of pollers) {
        if (slide.contains(element)) {
            clearInterval(timer);
            pollers.delete(element);
        }
    }
    for (const panel of slide.querySelectorAll('[data-analysis-panel]')) stopAnalysis(panel);
    for (const canvas of slide.querySelectorAll('canvas[data-xray]')) xrayOf(canvas).stop();
    for (const frame of slide.querySelectorAll('iframe[data-src]')) frame.src = 'about:blank';
}

// a click on a page analyzes it in the panel of the slide, when it has one
deck.addEventListener('click', (event) => {
    const page = event.target.closest('[data-title]');
    const panel = event.target.closest('.slide')?.querySelector('[data-analysis-panel]');
    if (page && panel) analyze(panel, deck.dataset.analyze, page.dataset.site, page.dataset.title);
    if (event.target.closest('[data-restart-button]')) restart(deck.dataset.restart, document.getElementById('toast'));
});

// the clock of the presenter view: it runs from the moment the window opens,
// minus the time it spent paused
const target = 40 * 60;
let elapsedBefore = 0;
let runningSince = Date.now();

function toggleClock() {
    if (runningSince) {
        elapsedBefore += Date.now() - runningSince;
        runningSince = null;
    } else {
        runningSince = Date.now();
    }
    drawClock();
}

function resetClock() {
    elapsedBefore = 0;
    runningSince = runningSince && Date.now();
    drawClock();
}

function drawClock() {
    const clock = document.querySelector('[data-clock]');
    if (!clock) return;
    const elapsed = Math.floor((elapsedBefore + (runningSince ? Date.now() - runningSince : 0)) / 1000);
    clock.classList.toggle('paused', !runningSince);
    clock.querySelector('[data-elapsed]').textContent = `${Math.floor(elapsed / 60)}:${String(elapsed % 60).padStart(2, '0')}`;
    clock.querySelector('[data-elapsed]').classList.toggle('late', elapsed > target - 5 * 60);
    clock.querySelector('[data-time]').textContent = new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
}

document.querySelector('[data-clock]')?.addEventListener('click', toggleClock);
setInterval(drawClock, 1000);

// the peaks the x-ray measured, for the slide after the race
function renderPeaks() {
    const peaks = { requests: Math.max(0, ...[...xray.values()].map((view) => view.peaks.requests)) };
    for (const element of document.querySelectorAll('[data-xray-peak]')) element.textContent = number.format(peaks[element.dataset.xrayPeak] ?? 0);
}

subscribe(deck.dataset.hub, {
    message: {
        fallback: deck.dataset.stats,
        on(snapshot) {
            render(document, snapshot);
            for (const view of xray.values()) view.onWiki(snapshot);
        },
    },
    room: {
        fallback: deck.dataset.roomUrl,
        on(snapshot) {
            renderRoom(document, snapshot);
            for (const view of xray.values()) view.onRoom(snapshot);
            renderPeaks();
        },
    },
});
addEventListener('resize', fit);
addEventListener('hashchange', () => {
    const target = (parseInt(location.hash.slice(1), 10) || 1) - 1;
    if (target !== index) show(target, 0);
});
fit();
show((parseInt(location.hash.slice(1), 10) || 1) - 1, 0, false);
