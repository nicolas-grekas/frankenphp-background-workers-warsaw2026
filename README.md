# Wikipedia, live

Every change on every Wikimedia wiki, about 30 a second, aggregated by a PHP
background worker and pushed to the browser. Symfony serves the pages and
streams Wikimedia's events into the worker, and a pool of background threads
analyzes pages on demand. One FrankenPHP binary: no Redis, no queue, no Node.

The app is also the deck of "The PHP runtime I want to see", SymfonyCon
Warsaw 2026: the slides are served by the app they talk about, and the live
ones show it running.

It needs FrankenPHP with background workers, shared vars and tasks
(php/frankenphp#2617, #2635 and #2636). On this machine:

```console
cd ~/Code/frankenphp-wikipedia-live
~/Code/frankenphp-bg-playground/frankenphp run
```

Then open http://localhost:8080 for the dashboard, http://localhost:8080/talk
for the deck.

## The deck

Press `f` for fullscreen and `s` to open the presenter view in another window:
current slide, next slide, notes and a clock that starts with the window. Put
the deck on the projector and the presenter view on the laptop; both follow
each other.

| Key | |
| --- | --- |
| `→` `space` `page down` | next build or slide, clickers included |
| `←` `page up` | back |
| `home` `end` | first, last slide |
| `b` | black screen |
| `t` | pause or resume the clock of the presenter view, as a click on it does |
| `r` | reset that clock to 0:00 |

Each slide is a template in [templates/talk/slides](templates/talk/slides),
in the order of the file names, numbered by tens so that a new one fits in
between. A slide has a `slide` block, a `notes` block for the presenter view,
and an optional `layout` block: `title`, `statement`, `listing` for long code,
`live`, `screen` for a page of the app loaded in full screen while its slide
is on screen, or the default. The talk opens on `/?intro`, the dashboard
without the parts that tell how it's built. Elements with the `step` class appear one press at a
time. `snippet('src/Wiki/Firehose.php', 'run', '10-16')` shows the code of the
app itself, by method, line range or `@needle` for the block around a line,
with marked lines; `{% apply highlight('php') %}` formats code written on the
slide. The live widgets are elements with a `data-live` attribute, see
[live.js](public/js/live.js), plus `data-probe` and `data-threads`, polled
while their slide is on screen.

### Before the talk

- `php bin/console app:firehose:record --seconds=600` records the stream. With
  `FIREHOSE_SOURCE=auto`, the default, the firehose replays it in a loop when
  it can't reach Wikimedia; `FIREHOSE_SOURCE=replay` in `.env.local` forces it.
  The pill on the slides says "replay" then.
- `php bin/console app:analyses:warmup en.wikipedia.org/PHP pl.wikipedia.org/Warszawa`
  archives the reports of the pages you'll click: when the network is down,
  the analyzer serves the last report of a page, and says so. Every analysis
  run in the app is archived too.
- After a change to the PHP code or to the slides, run
  `php bin/console cache:clear` then restart the workers, since the app runs in
  the `prod` environment.

## What to show

1. The dashboard fills up with live numbers from a few hundred wikis. The
   header says how long the first paint took to read the snapshot: about
   60 µs, from memory.
2. Click a page: a thread of the analyzer pool fetches its history and its page
   views, and the request streams the progress back as server-sent events. The
   drawer names the thread that did the work.
3. Click "Restart workers", or run
   `curl -X POST http://localhost:2019/frankenphp/workers/restart`: the run id
   in the header changes, the page never goes blank.
4. Load it: 32 clients on `/stats.json` or `/` get about 6,000 requests per
   second from the 8 threads of the Symfony worker, p99 at 11 ms, while the
   firehose keeps going.
5. http://localhost:2019/metrics has the task counts and durations
   (`frankenphp_worker_task_count`, `frankenphp_worker_task_time`) next to the
   usual worker metrics.

## How it works

The [Caddyfile](Caddyfile) declares three workers in one `php_server`:

- `public/index.php`, Symfony in worker mode, 8 threads;
- `firehose`, a background worker publishing the `wiki` vars;
- `analyzer`, a background worker of 4 threads receiving the `wiki.analyze`
  tasks.

Both background workers run [bin/worker.php](bin/worker.php): it boots the
Symfony kernel and hands over to the service tagged with the name of the
worker, `#[AsTaggedItem('firehose')]`, through
[BackgroundWorkers](src/Worker/BackgroundWorkers.php). They share the
configuration and the services of the pages, and a new background worker is a
service implementing [BackgroundWorker](src/Worker/BackgroundWorker.php) plus
a `worker` block in the Caddyfile.

[Firehose](src/Wiki/Firehose.php) reads Wikimedia's
[event stream](https://stream.wikimedia.org/?doc) with Symfony's
`EventSourceHttpClient`, which reconnects when it drops. Streaming with a
timeout of a quarter of a second gives the worker its clock: every event goes
into [EditStats](src/Wiki/EditStats.php), and four times a second the worker
publishes a snapshot twice, with `setVars()` for the pages and with
`mercure_publish()` to the hub built into FrankenPHP, which pushes it to the
browsers, then calls `tick()`, which returns false once FrankenPHP restarts or
stops the worker. No event loop: plain PHP.

[DashboardController](src/Controller/DashboardController.php) reads the
snapshot with `frankenphp_get_vars()`, through
[LiveStats](src/Wiki/LiveStats.php), and renders the first paint; then
[live.js](public/js/live.js) follows the hub.

[AnalyzeController](src/Controller/AnalyzeController.php) hands the page to
[PageAnalysis](src/Wiki/PageAnalysis.php), which sends a
`FrankenPHP\SentTaskHandle` and yields each update `read()` returns, streamed
to the browser by an `EventStreamResponse`. On the other side,
[AnalyzerWorker](src/Wiki/AnalyzerWorker.php) takes the tasks with
`receive()`, and [PageAnalyzer](src/Wiki/PageAnalyzer.php) calls the MediaWiki
and page view APIs with Symfony's HttpClient, reporting each step with
`update()`; when the browser goes away, `update()` returns false and the
analysis stops.

[TalkController](src/Controller/TalkController.php) serves the deck, built by
[Deck](src/Talk/Deck.php), plus what the live slides poll: `/talk/probe` times
a read of the snapshot, `/talk/threads` relays the threads of the process from
the admin API. [WorkersController](src/Controller/WorkersController.php) calls
the admin API for the restart button, without waiting: the restart waits for
every thread, the one running that request included.

## Notes

- No persistence, server-rendered pages plus one JSON endpoint, no
  authentication: the restart button is for a local demo only.
- The admin API is expected on `localhost:2019`: set `FRANKENPHP_ADMIN_URL`
  when the Caddyfile says otherwise.
- `php vendor/bin/phpunit` runs the tests: the aggregates, the recording, the
  analyzer and its archive, the services of the background workers, the code
  shown on the slides, the rendering of every slide, and the validation of
  `/analyze`, which only accepts Wikimedia wikis since the analyzer calls their
  API.
