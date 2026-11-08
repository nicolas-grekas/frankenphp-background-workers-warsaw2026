<?php

namespace App\Tests\Talk;

use App\Talk\Deck;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DeckTest extends KernelTestCase
{
    public function testEverySlideRenders()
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
        $this->assertStringContainsString('<svg', $byName['212-race'], 'the QR code to join');
        $this->assertStringContainsString('localhost/play</p>', $byName['212-race']);
        $this->assertStringContainsString('data-cue="race"', $byName['212-race']);
        $this->assertStringContainsString('<canvas class="xray" data-xray', $byName['214-xray']);
        $this->assertStringContainsString('data-cue="restart"', $byName['214-xray']);
        $this->assertStringContainsString('data-cue="poll"', $byName['014-build-it']);
        $this->assertStringContainsString('data-room="voters"', $byName['014-build-it']);
        $this->assertSame(4, substr_count($byName['016-sprawl'], 'data-room="answer"'));
        $this->assertStringContainsString('data-cue="lights"', $byName['260-thanks']);

        foreach ($slides as $slide) {
            $this->assertNotSame('', trim($slide['html']), $slide['name']);
            $this->assertNotSame('', $slide['notes'], $slide['name'].' has no notes');
        }
    }
}
