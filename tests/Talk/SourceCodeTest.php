<?php

namespace App\Tests\Talk;

use App\Talk\Highlighter;
use App\Talk\SourceCode;
use PHPUnit\Framework\TestCase;

final class SourceCodeTest extends TestCase
{
    private SourceCode $source;

    protected function setUp(): void
    {
        $this->source = new SourceCode(new Highlighter(), \dirname(__DIR__, 2));
    }

    public function testMethodExcerpt()
    {
        $this->assertSame(<<<'PHP'
            public function snapshot(): array
            {
                return frankenphp_get_vars(Firehose::VARS);
            }
            PHP, $this->source->excerpt('src/Wiki/LiveStats.php', 'snapshot'));
    }

    public function testBlockExcerpt()
    {
        $this->assertSame("worker {\n\tfile ../bin/worker.php\n\tname firehose\n\tbackground\n\tvars wiki\n}", $this->source->excerpt('Caddyfile', '@name firehose'));
    }

    public function testMarkedLines()
    {
        $html = $this->source->highlight("\$a = 1;\n\$b = 'two';", 'php', '2');

        $this->assertStringContainsString('<span class="line dim"><span class="var">$a</span> = <span class="num">1</span>;</span>', $html);
        $this->assertStringContainsString('<span class="line mark"><span class="var">$b</span> = <span class="str">&#039;two&#039;</span>;</span>', $html);
    }

    public function testMultiLineTokensAreSplitPerLine()
    {
        $html = $this->source->highlight("/* one\ntwo */\n\$a();", 'php');

        $this->assertStringContainsString('<span class="line"><span class="comment">/* one</span></span>', $html);
        $this->assertStringContainsString('<span class="line"><span class="comment">two */</span></span>', $html);
    }

    public function testOnlyFilesOfTheProject()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->source->excerpt('../../../etc/passwd');
    }
}
