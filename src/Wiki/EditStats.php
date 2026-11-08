<?php

namespace App\Wiki;

/**
 * Rolling aggregates over the recent changes of every Wikimedia wiki: the
 * firehose worker feeds them event by event and publishes their snapshots.
 */
final class EditStats
{
    /** Seconds behind the rate, the timeline and the breakdowns */
    public const RATE_WINDOW = 60;

    /** Seconds behind the hot pages and the biggest changes */
    public const PAGE_WINDOW = 300;

    private const TOP = 8;
    private const TICKER = 14;
    private const TYPES = ['edit', 'new', 'log', 'categorize'];

    /** Tells the runs of the worker apart: a restart starts a new one */
    private readonly string $run;
    private readonly float $startedAt;
    private int $total = 0;

    /** @var array<int, int> Events per second, keyed by Unix time */
    private array $perSecond = [];

    /** @var \SplQueue<array{time: float, site: string, type: string, bot: bool, title: string, url: string, user: string, delta: ?int, article: bool}> */
    private \SplQueue $changes;

    /** @var list<array<string, mixed>> */
    private array $ticker = [];

    private bool $connected = false;
    private string $source = 'live';
    private int $reconnects = 0;
    private ?string $error = null;

    public function __construct(float $now)
    {
        $this->run = bin2hex(random_bytes(3));
        $this->startedAt = $now;
        $this->changes = new \SplQueue();
    }

    /**
     * @param string $source "live", or "replay" of a recording
     */
    public function connected(string $source = 'live'): void
    {
        $this->connected = true;
        $this->source = $source;
        $this->error = null;
    }

    public function disconnected(string $error): void
    {
        $this->connected = false;
        $this->error = $error;
        ++$this->reconnects;
    }

    /**
     * @param array<string, mixed> $event A recentchange event, see https://stream.wikimedia.org/?doc
     */
    public function add(array $event, float $now): void
    {
        ++$this->total;
        $second = (int) $now;
        $this->perSecond[$second] = ($this->perSecond[$second] ?? 0) + 1;

        $length = \is_array($event['length'] ?? null) ? $event['length'] : [];
        $change = [
            'time' => $now,
            'site' => (string) ($event['server_name'] ?? $event['meta']['domain'] ?? '?'),
            'type' => \in_array($event['type'] ?? null, self::TYPES, true) ? $event['type'] : 'other',
            'bot' => (bool) ($event['bot'] ?? false),
            'title' => (string) ($event['title'] ?? ''),
            'url' => (string) ($event['meta']['uri'] ?? ''),
            'user' => (string) ($event['user'] ?? ''),
            'delta' => isset($length['new']) ? (int) $length['new'] - (int) ($length['old'] ?? 0) : null,
            'article' => 0 === ($event['namespace'] ?? null),
        ];
        $this->changes->enqueue($change);

        if ('edit' === $change['type'] || 'new' === $change['type']) {
            array_unshift($this->ticker, self::page($change) + [
                'user' => $change['user'],
                'bot' => $change['bot'],
                'type' => $change['type'],
                'delta' => $change['delta'],
                'time' => $change['time'],
            ]);
            array_splice($this->ticker, self::TICKER);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(float $now): array
    {
        $this->expire($now);

        $second = (int) $now;
        $timeline = [];
        for ($s = $second - self::RATE_WINDOW + 1; $s <= $second; ++$s) {
            $timeline[] = $this->perSecond[$s] ?? 0;
        }

        $types = array_fill_keys([...self::TYPES, 'other'], 0);
        $bots = $humans = 0;
        $sites = $pages = $changes = [];
        foreach ($this->changes as $change) {
            if ($change['time'] >= $now - self::RATE_WINDOW) {
                ++$types[$change['type']];
                $change['bot'] ? ++$bots : ++$humans;
                $sites[$change['site']] = ($sites[$change['site']] ?? 0) + 1;
            }
            if ('' === $change['url']) {
                continue;
            }
            // bots touch thousands of pages a minute, and Wikidata items have
            // no names: the articles people edit tell what matters
            if ($change['article'] && !$change['bot'] && str_ends_with($change['site'], '.wikipedia.org')) {
                $pages[$change['url']] ??= self::page($change) + ['edits' => 0, 'editors' => []];
                ++$pages[$change['url']]['edits'];
                $pages[$change['url']]['editors'][$change['user']] = true;
            }
            if (null !== $change['delta'] && !$change['bot']) {
                $changes[] = $change;
            }
        }

        arsort($sites);
        $sites = \array_slice($sites, 0, self::TOP, true);
        foreach ($pages as &$page) {
            $page['editors'] = \count($page['editors']);
        }
        unset($page);
        usort($pages, static fn (array $a, array $b): int => [$b['edits'], $b['editors']] <=> [$a['edits'], $a['editors']]);
        usort($changes, static fn (array $a, array $b): int => abs($b['delta']) <=> abs($a['delta']));

        return [
            'run' => $this->run,
            'startedAt' => $this->startedAt,
            'updatedAt' => $now,
            'connected' => $this->connected,
            'source' => $this->source,
            'reconnects' => $this->reconnects,
            'error' => $this->error,
            'total' => $this->total,
            // the current second is still filling up
            'rate' => round(array_sum(\array_slice($timeline, -11, 10)) / 10, 1),
            'timeline' => $timeline,
            'types' => $types,
            'bots' => $bots,
            'humans' => $humans,
            'sites' => array_map(
                static fn (string $site, int $count): array => ['site' => $site, 'count' => $count],
                array_keys($sites),
                $sites,
            ),
            'hot' => \array_slice($pages, 0, self::TOP),
            'biggest' => array_map(
                static fn (array $change): array => self::page($change) + ['delta' => $change['delta'], 'user' => $change['user']],
                \array_slice($changes, 0, 6),
            ),
            'ticker' => $this->ticker,
            'memory' => memory_get_usage(),
        ];
    }

    private function expire(float $now): void
    {
        while (!$this->changes->isEmpty() && $this->changes->bottom()['time'] < $now - self::PAGE_WINDOW) {
            $this->changes->dequeue();
        }

        // keys come in ascending order
        foreach ($this->perSecond as $second => $count) {
            if ($second > $now - self::RATE_WINDOW) {
                break;
            }
            unset($this->perSecond[$second]);
        }
    }

    /**
     * @param array{title: string, site: string, url: string} $change
     *
     * @return array{title: string, site: string, url: string}
     */
    private static function page(array $change): array
    {
        return ['title' => $change['title'], 'site' => $change['site'], 'url' => $change['url']];
    }
}
