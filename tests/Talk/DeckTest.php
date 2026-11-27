<?php

namespace App\Tests\Talk;

use App\Talk\Deck;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DeckTest extends KernelTestCase
{
    public function testEverySlideOfTheTalkRenders()
    {
        $slides = static::getContainer()->get(Deck::class)->slides();

        $this->assertGreaterThan(20, \count($slides));
        $this->assertSame('010-title', $slides[0]['name']);
        $this->assertSame('title', $slides[0]['layout']);
        $byName = array_column($slides, 'html', 'name');
        $this->assertStringContainsString('<pre class="code" data-language="caddyfile" data-source="Caddyfile @name firehose">', $byName['100-background-worker']);
        $this->assertStringContainsString('<span class="call">tick</span>', $byName['110-the-loop']);
        $this->assertStringContainsString('<pre class="code" data-language="caddyfile" data-source="Caddyfile @name analyzer">', $byName['178-tasks-pool'], 'tasks, a worker of their own');
        $this->assertStringContainsString('<span class="call">getStream</span>', $byName['176-event-loop']);
        foreach (['100-background-worker', '140-remember-code', '170-watch', '178-tasks-pool', '180-tasks-sender'] as $name) {
            $this->assertStringContainsString('<figure class="on-dashboard"', $byName[$name], $name.' shows where it is on the dashboard');
        }
        $this->assertDoesNotMatchRegularExpression('/this laptop/', implode('', array_column($slides, 'notes')).implode('', $byName), 'served from SymfonyCloud');
        $this->assertStringContainsString('<iframe data-src="/"', $byName['012-dashboard']);
        $this->assertStringContainsString('<iframe data-src="/?how=1#how"', $byName['255-reveal']);
        $this->assertStringContainsString('data-room="opening"', $byName['014-build-it']);
        $this->assertStringContainsString('data-room="record-taps"', $byName['230-numbers'], 'what the room did at the opening');
        $this->assertSame([], $this->cues($slides), 'the room plays at the opening only');
        $this->assertStringNotContainsString('class="qr"', implode('', $byName), 'nothing to join during the talk');

        $names = array_column($slides, 'name');
        $this->assertSame(
            ['210-tasks-costs', '230-numbers', '235-use-cases', '240-next-step', '242-alternatives', '244-three-servers', '246-when-you-need-it', '250-want', '255-reveal', '260-thanks'],
            \array_slice($names, array_search('210-tasks-costs', $names, true)),
            'the numbers, a few ideas, then why this step, on three servers too, and complexity when you need it',
        );
        $this->assertStringContainsString('<div class="step ours"><b>Background workers</b>', $byName['242-alternatives']);
        $this->assertStringContainsString('<div class="node-box"><small>node 3</small>', $byName['244-three-servers']);

        foreach ($slides as $slide) {
            $this->assertNotSame('', trim($slide['html']), $slide['name']);
            $this->assertNotSame('', $slide['notes'], $slide['name'].' has no notes');
            $this->assertDoesNotMatchRegularExpression('/no Redis/i', strip_tags($slide['html'].$slide['notes']), $slide['name'].': Redis when you need it, not never');
        }
    }

    /**
     * The warmup of the opening asks the question, and leaves the answer to
     * the talk: the room plays, sees the jobs of the server, never what runs
     * them.
     */
    public function testTheWarmupKeepsTheAnswerForTheTalk()
    {
        $slides = static::getContainer()->get(Deck::class)->slides('warmup');

        $this->assertSame(['010-join', '020-race', '025-xray', '030-result', '040-jobs', '050-question'], array_column($slides, 'name'));
        $this->assertSame(['lights', 'race'], $this->cues($slides));
        $byName = array_column($slides, 'html', 'name');
        foreach (['010-join', '020-race'] as $name) {
            $this->assertStringContainsString('<div class="qr"><svg', $byName[$name], 'the QR code to join');
            $this->assertStringContainsString('localhost/<wbr>play</p>', $byName[$name], 'and its address, for those who type it');
        }
        $this->assertStringContainsString('data-room="wiki-time"', $byName['020-race']);
        $this->assertStringContainsString('<canvas class="xray" data-xray', $byName['025-xray']);
        $this->assertStringContainsString('backend', $byName['050-question'], 'the question is about the servers, not the screens');

        $stack = '/worker|thread|FrankenPHP|Caddy|Redis|Mercure/i';
        foreach ($slides as $slide) {
            $this->assertDoesNotMatchRegularExpression($stack, strip_tags($slide['html']), $slide['name']);
            $this->assertNotSame('', $slide['notes'], $slide['name'].' has no notes');
        }

        // nor do the scripts that draw the jobs, or that the phones load
        foreach (['xray.js', 'play.js', 'wiki-time.js'] as $script) {
            $this->assertDoesNotMatchRegularExpression($stack, file_get_contents(static::getContainer()->getParameter('kernel.project_dir').'/public/js/'.$script), $script);
        }
    }

    /**
     * @param list<array{html: string}> $slides
     *
     * @return list<string> The cues of the steps, in order
     */
    private function cues(array $slides): array
    {
        preg_match_all('/data-cue="(\w+)"/', implode('', array_column($slides, 'html')), $matches);

        return $matches[1];
    }
}
