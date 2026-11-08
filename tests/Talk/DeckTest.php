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
        $this->assertStringContainsString('localhost/play</p>', $byName['212-race']);
        $this->assertStringContainsString('data-room="wiki-time"', $byName['212-race']);
        $this->assertStringContainsString('<canvas class="xray" data-xray', $byName['214-xray']);
        $this->assertSame(['race', 'lights'], $this->cues($slides), 'no poll, no deploy');

        foreach ($slides as $slide) {
            $this->assertNotSame('', trim($slide['html']), $slide['name']);
            $this->assertNotSame('', $slide['notes'], $slide['name'].' has no notes');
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
