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
        $this->assertStringContainsString('<iframe data-src="/?intro=1"', $byName['012-dashboard']);
        $this->assertStringContainsString('<iframe data-src="/#how"', $byName['255-reveal']);
        $this->assertStringContainsString('data-room="opening"', $byName['014-build-it']);
        $this->assertStringContainsString('<svg', $byName['212-race'], 'the QR code to join');
        $this->assertStringContainsString('localhost/<wbr>play</p>', $byName['212-race']);
        $this->assertStringContainsString('data-room="wiki-time"', $byName['212-race']);
        $this->assertStringContainsString('<canvas class="xray" data-xray', $byName['214-xray']);
        $this->assertSame(['race', 'lights'], $this->cues($slides), 'no poll, no deploy');

        $names = array_column($slides, 'name');
        $this->assertSame(
            ['216-results', '230-numbers', '240-next-step', '242-alternatives', '244-three-servers', '246-when-you-need-it', '250-want', '255-reveal', '260-thanks'],
            \array_slice($names, array_search('216-results', $names, true)),
            'the results, then why this step, on three servers too, and complexity when you need it',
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
     * the talk.
     */
    public function testTheWarmupKeepsTheAnswerForTheTalk()
    {
        $slides = static::getContainer()->get(Deck::class)->slides('warmup');

        $this->assertSame(['010-join', '020-race', '030-result', '040-app', '050-question'], array_column($slides, 'name'));
        $this->assertSame(['lights', 'race'], $this->cues($slides));
        foreach ($slides as $slide) {
            $this->assertDoesNotMatchRegularExpression('/worker|thread|FrankenPHP|Redis|Mercure/i', strip_tags($slide['html']), $slide['name']);
            $this->assertNotSame('', $slide['notes'], $slide['name'].' has no notes');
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
