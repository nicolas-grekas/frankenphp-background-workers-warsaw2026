<?php

namespace App\Wiki;

use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sizes up a wiki page from its recent history and its audience, or from the
 * archive of its last report when the network is down.
 */
final class PageAnalyzer
{
    private const REVISIONS = 100;
    private const DAYS = 30;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly AnalysisArchive $archive,
    ) {
    }

    /**
     * @param \Closure(int, string): bool $progress Told each step, false stops the analysis
     *
     * @return array<string, mixed>|null The report, null once stopped
     */
    public function analyze(string $domain, string $title, \Closure $progress, ?\DateTimeImmutable $today = null): ?array
    {
        try {
            $report = $this->live($domain, $title, $progress, $today ?? new \DateTimeImmutable('today', new \DateTimeZone('UTC')));
        } catch (TransportExceptionInterface $e) {
            if (null === $report = $this->archive->find($domain, $title)) {
                throw $e;
            }
            $progress(90, 'The network is down, here is the last report archived');

            return ['archived' => true] + $report;
        }

        if (null !== $report) {
            $this->archive->save($domain, $title, $report);
        }

        return $report;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function live(string $domain, string $title, \Closure $progress, \DateTimeImmutable $today): ?array
    {
        if (!$progress(10, \sprintf('Fetching the last %d revisions of the page', self::REVISIONS))) {
            return null;
        }
        $page = $this->httpClient->request('GET', "https://$domain/w/api.php", ['query' => [
            'action' => 'query',
            'format' => 'json',
            'formatversion' => 2,
            'prop' => 'revisions',
            'titles' => $title,
            'rvprop' => 'timestamp|user|size',
            'rvlimit' => self::REVISIONS,
        ]])->toArray()['query']['pages'][0] ?? [];
        if (isset($page['missing']) || isset($page['invalid'])) {
            throw new \RuntimeException(\sprintf('No page "%s" on %s', $title, $domain));
        }

        if (!$progress(55, \sprintf('Fetching %d days of page views', self::DAYS))) {
            return null;
        }
        $views = $this->views($domain, $page['title'] ?? $title, $today);

        if (!$progress(90, 'Crunching the numbers')) {
            return null;
        }

        // newest first from the API, oldest first in the report
        $revisions = array_reverse($page['revisions'] ?? []);
        $editors = array_count_values(array_column($revisions, 'user'));
        arsort($editors);
        $topEditors = \array_slice($editors, 0, 5, true);

        $perDay = array_fill_keys(array_map(
            static fn (int $daysAgo): string => $today->modify("-$daysAgo days")->format('Y-m-d'),
            range(13, 0),
        ), 0);
        foreach ($revisions as $revision) {
            $day = substr($revision['timestamp'], 0, 10);
            if (isset($perDay[$day])) {
                ++$perDay[$day];
            }
        }

        return [
            'title' => $page['title'] ?? $title,
            'site' => $domain,
            'url' => \sprintf('https://%s/wiki/%s', $domain, rawurlencode(strtr($page['title'] ?? $title, ' ', '_'))),
            'revisions' => \count($revisions),
            'since' => $revisions[0]['timestamp'] ?? null,
            'editors' => \count($editors),
            'topEditors' => array_map(
                static fn (string|int $user, int $edits): array => ['user' => (string) $user, 'edits' => $edits],
                array_keys($topEditors),
                $topEditors,
            ),
            'size' => array_column($revisions, 'size'),
            'editsPerDay' => array_values($perDay),
            'views' => $views,
        ];
    }

    /**
     * @return list<int>|null Daily views of the last days, null where the wiki has no such statistics
     */
    private function views(string $domain, string $title, \DateTimeImmutable $today): ?array
    {
        $url = \sprintf(
            'https://wikimedia.org/api/rest_v1/metrics/pageviews/per-article/%s/all-access/user/%s/daily/%s/%s',
            $domain,
            rawurlencode(strtr($title, ' ', '_')),
            $today->modify(\sprintf('-%d days', self::DAYS))->format('Ymd'),
            $today->modify('-1 day')->format('Ymd'),
        );

        try {
            return array_column($this->httpClient->request('GET', $url)->toArray()['items'] ?? [], 'views');
        } catch (HttpExceptionInterface) {
            return null;
        }
    }
}
