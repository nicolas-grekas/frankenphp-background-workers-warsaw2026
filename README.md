# Wikipedia, live

Every change on every Wikimedia wiki, about 30 a second, aggregated by a PHP
background worker and pushed to the browser. Symfony serves the pages and
streams Wikimedia's events into the worker, and a pool of background threads
analyzes pages on demand. The audience plays from their phones, counted by
another background worker: how much Wikipedia can a room make in a minute?
One FrankenPHP binary runs it all.

The app is also the deck of "The PHP runtime I want to see", SymfonyCon
Warsaw 2026: the slides are served by the app they talk about, and the live
ones show it running.

It needs FrankenPHP with background workers, shared vars and tasks
(php/frankenphp#2617, #2635 and #2636). On this machine, the static binary
that live.symfony.com runs too (the older build of the playground refuses the
hub configuration of the Caddyfile, see "The room"):

```console
cd ~/Code/frankenphp-wikipedia-live
~/Code/frankenphp-bg-playground/dist/frankenphp-linux-x86_64 run
```

Then open http://localhost:8080 for the dashboard, http://localhost:8080/talk
for the deck, http://localhost:8080/warmup for the warmup of the opening.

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
or [templates/warmup/slides](templates/warmup/slides) for the warmup, in the
order of the file names, numbered by tens so that a new one fits in
between. A slide has a `slide` block, a `notes` block for the presenter view,
and an optional `layout` block: `title`, `statement`, `listing` for long code,
`live`, `screen` for a page of the app loaded in full screen while its slide
is on screen, or the default. The dashboard keeps how it's built for the end:
its footer, worker run and restart button show with `?how`, as on the reveal
slide. Elements with the `step` class appear one press at a
time. `snippet('src/Wiki/Firehose.php', 'run', '10-16')` shows the code of the
app itself, by method, line range or `@needle` for the block around a line,
with marked lines; `{% apply highlight('php') %}` formats code written on the
slide. The live widgets are elements with a `data-live` attribute, see
[live.js](public/js/live.js), plus `data-probe` and `data-threads`, polled
while their slide is on screen.

The warmup cues the room: a step with `data-cue` starts a race, lights the
phones up or sends them back to the lobby when the next key shows it. The
cues take the stage token, as the restart button of the dashboard does: set `STAGE_TOKEN` in
`.env.local`, then open a deck once as `/warmup?stage=<token>`; the browser
keeps it, for the presenter view, the talk and the dashboard too.

### The room

The room plays from `/play`, behind the QR code of the slides: one minute to
make as much Wikipedia as it can, the whole room together. Each tap counts as
a change, and Wikimedia's wikis make about 40 a second, so a tap is worth
25 ms of Wikipedia: the screen shows the room's Wikipedia time racing toward
an hour. The best race is the record, kept in the share directory too, so that
a restart of the server keeps it.

`/warmup` is the deck of the opening, 7 minutes on stage, and the only time
the room plays: the phones join and light up with the changes of Wikipedia,
then the room races. While it taps, "Where your taps go" draws the app as the
four jobs of its server, each with the piece it takes: answer every phone (a
web server), remember the count (a memory all requests share), tell every
screen (a push channel), watch Wikipedia (a process that never stops). Then
the room gets its numbers, the four jobs again, and the question: how would
you build this backend, with the tools you use today? The warmup gives no
answer and no name of what runs the jobs: not on its slides, not in
[the drawing](public/js/xray.js), not in the scripts the phones load.

The talk answers, with no part for the phones: "How would you build this
today?" says "At the opening, I asked you" once the room has a record, and
"Orders of magnitude" gives the taps and the phones of that record.

Before the opening, forget the races of the rehearsals:

```console
curl -X POST -H "Authorization: Bearer $STAGE_TOKEN" https://<host>/stage/reset
```

On the first slide of the warmup, the next press lights the phones up: lights
down, phones up, and each phone fades in now and then with a share of the
changes of Wikipedia, blue for humans, purple for bots. The room worker reads
them from the vars of the firehose. The fades are gentle, never more than one
in 2 seconds per phone.

The phones can't reach `localhost`: run the app where the room can reach it,
and set `APP_PUBLIC_URL` to the URL printed under the QR code. On a server,
the static binary in `~/Code/frankenphp-bg-playground/dist` (no dependency,
PHP 8.5.12, see the README there) and the same Caddyfile, with the site
address set to its domain: Caddy gets the certificate. From the laptop, a tunnel works too, but every
push to every phone then goes through its uplink. Keep the admin API on
localhost either way.

`php bin/console app:audience:simulate --phones=300` sends phones that aren't
there: they tap during races, and say hello every 15 seconds since they don't
follow the hub. To rehearse, to load the server, and as the fallback when the
network of the room fails; `--empty` sends the totals of a race without taps,
its load without touching the record. On this laptop, 300 of them racing send
30 to 45 requests a second, at about 10 ms, and the room counts every tap they
make: the command says so at the end.

A room full of phones does everything at once: on live.symfony.com, where
the app gets 0.4 CPU, the first scan of the QR code killed the server. So a
phone costs as little as it can:

- the router of the platform keeps `/play` 10 seconds and `/room.json` a
  second;
- the hub pushes the room to phones once a second, and at once when the phase
  or the race changes, and phones move their clocks themselves in between:
  each update costs the hub about 130 µs of CPU per phone;
- a phone sends nothing outside a race, as the room worker counts the phones
  from the subscriptions of the hub, which takes `subscriptions` and a
  `subscriber_jwt` in the `mercure` block of the Caddyfile, and the
  `MERCURE_URL` and `MERCURE_SUBSCRIBER_JWT_KEY` variables;
- during a race, a phone sends its total, not its last taps, as often as the
  room tells it: the room aims at 40 sends a second whatever the number of
  phones. A total sent twice, or lost, changes nothing, and the room counts
  totals for 12 seconds past the end, so that the last taps count too;
- a send that fails is retried later and later, up to 30 seconds, and a phone
  that loses the hub reconnects 5 to 20 seconds later, at a random moment, so
  that the room never comes back at once.

On a copy of live.symfony.com, 500 phones racing while following the hub take
0.2 CPU, against about 2.4 before.

### On live.symfony.com

The talk is served at https://live.symfony.com/wikipedia/ (`/talk`,
`/warmup`, `/play`) by the FrankenPHP that serves the whole site, see its
`prod.Caddyfile`: a path that says nothing of what runs the app, since the
room scans it at the opening. To ship a new version of this app or of the binary:

```console
bin/release --upload
```

It packages this app as committed, with its production dependencies, and the
static binary of `~/Code/frankenphp-bg-playground/dist` as
`frankenphp-talk.tgz` and `frankenphp.tgz`, and uploads those that changed to
the v0.1 release of symfony-tools/binary-utils; without `--upload`, the
archives are left in `var/release`. Each start of live.symfony.com downloads
them and installs what changed (its `bin/frankenphp-start`). To deploy them,
run `bin/frankenphp-deploy [environment]` from live.symfony.com: it restarts
the site and checks what it installed. A plain `symfony cloud:redeploy` is
not enough: with nothing changed in the project, it restarts nothing. Set
`STAGE_TOKEN` as a variable of the project too.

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

The [Caddyfile](Caddyfile) declares four workers in one `php_server`:

- `public/index.php`, Symfony in worker mode, 8 threads;
- `firehose`, a background worker publishing the `wiki` vars;
- `analyzer`, a background worker of 4 threads receiving the `wiki.analyze`
  tasks;
- `room`, a background worker publishing the `room` vars and receiving the
  `room.play` and `room.stage` tasks.

The background workers run [bin/worker.php](bin/worker.php): it boots the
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
[AnalyzerWorker](src/Wiki/AnalyzerWorker.php) waits in `tick(null)` and takes
the tasks with `receive()`, and [PageAnalyzer](src/Wiki/PageAnalyzer.php) calls the MediaWiki
and page view APIs with Symfony's HttpClient, reporting each step with
`update()`; when the browser goes away, `update()` returns false and the
analysis stops.

[PlayController](src/Controller/PlayController.php) serves `/play` and takes
the totals of the phones during a race. [RoomTasks](src/Room/RoomTasks.php) sends each total to the
room worker as a task: requests can't write the room, they ask its owner.
[RoomWorker](src/Room/RoomWorker.php) waits in `tick()` for the next task or
the next quarter of a second, counts the taps in [Room](src/Room/Room.php), the
phones from the subscriptions of the hub with [HubSubscribers](src/Room/HubSubscribers.php), and
publishes the room with `setVars()` and to the hub, a small payload for the
phones and the whole of it for the deck. One thread owns the count: no lock,
no Redis. When it starts after a restart, it reads its own last snapshot with
`frankenphp_get_vars()` and resumes from there; its first run can't, nothing
was published yet, so it starts from the record on disk,
[RecordStore](src/Room/RecordStore.php), and a snapshot of an older version
of the code that remembered less resumes in the lobby. [StageController](src/Controller/StageController.php)
sends the cues of the deck the same way.

[TalkController](src/Controller/TalkController.php) serves the talk and the
warmup, built by [Deck](src/Talk/Deck.php), plus what the live slides poll: `/talk/probe` times
a read of the snapshot, and `/talk/threads` relays the threads of the process
from the admin API. The drawing of the warmup polls nothing: it runs on the
snapshots of the room and of the firehose, which the hub pushes to the deck.
[WorkersController](src/Controller/WorkersController.php) calls the admin API
for the restart button, without waiting: the restart waits for every thread,
the one running that request included.

## Notes

- Public files are versioned with a hash of their content, see
  [App\Asset](src/Asset), and an import map points the modules' imports to
  those versions: after a deploy, no cache in between, Cloudflare's included,
  can serve an older copy.
- No persistence but the record of the room, and no authentication but the
  stage token, which the restart button and the cues of the deck take: the
  app faces a room full of developers.
- The admin API is expected on `localhost:2019`: set `FRANKENPHP_ADMIN_URL`
  when the Caddyfile says otherwise.
- `php vendor/bin/phpunit` runs the tests: the aggregates, the recording, the
  analyzer and its archive, the services of the background workers, the code
  shown on the slides, the rendering of every slide, the warmup keeping the
  answer for the talk, the race and its record, the stage token, and the validation of `/analyze`, which only accepts Wikimedia wikis
  since the analyzer calls their API, and of the taps.
