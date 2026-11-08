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

        foreach ($slides as $slide) {
            $this->assertNotSame('', trim($slide['html']), $slide['name']);
            $this->assertNotSame('', $slide['notes'], $slide['name'].' has no notes');
        }
    }
}
