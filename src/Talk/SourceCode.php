<?php

namespace App\Talk;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * The code shown on the slides: snippet() reads it from the files of this
 * very app, so what the audience sees is what runs, and the highlight filter
 * formats code written on the slide itself.
 */
final class SourceCode
{
    public function __construct(
        private readonly Highlighter $highlighter,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * @param string|null $part A method name, a range of lines like "12-30", "@needle" for the
     *                          block holding the first line with that needle, or null for the whole file
     * @param string      $mark Lines of the excerpt to bring forward, like "2-4,9"
     */
    #[AsTwigFunction('snippet', isSafe: ['html'])]
    public function render(string $path, ?string $part = null, string $mark = ''): string
    {
        $language = match (true) {
            str_ends_with($path, '.php') => 'php',
            'Caddyfile' === basename($path) => 'caddyfile',
            default => 'text',
        };

        return $this->pre($this->excerpt($path, $part), $language, $mark, $path.($part ? " $part" : ''));
    }

    /**
     * Code written on the slide itself.
     */
    #[AsTwigFilter('highlight', isSafe: ['html'])]
    public function highlight(string $code, string $language = 'php', string $mark = ''): string
    {
        return $this->pre(self::dedent(explode("\n", trim($code, "\n"))), $language, $mark);
    }

    private function pre(string $code, string $language, string $mark, ?string $source = null): string
    {
        $marked = self::lines($mark);
        $html = '';
        foreach (self::split($this->highlighter->highlight($code, $language)) as $i => $line) {
            $class = !$marked ? 'line' : (isset($marked[$i + 1]) ? 'line mark' : 'line dim');
            $html .= "<span class=\"$class\">$line</span>\n";
        }

        return \sprintf('<pre class="code" data-language="%s"%s><code>%s</code></pre>', $language, null !== $source ? ' data-source="'.htmlspecialchars($source).'"' : '', $html);
    }

    public function excerpt(string $path, ?string $part = null): string
    {
        $file = $this->projectDir.'/'.ltrim($path, '/');
        if (!is_file($file) || !str_starts_with((string) realpath($file), $this->projectDir.'/')) {
            throw new \InvalidArgumentException(\sprintf('No file "%s" in the project.', $path));
        }
        $source = file_get_contents($file);
        $lines = explode("\n", rtrim($source, "\n"));

        [$from, $to] = match (true) {
            null === $part => [1, \count($lines)],
            (bool) preg_match('/^(\d+)-(\d+)$/', $part, $m) => [(int) $m[1], (int) $m[2]],
            str_starts_with($part, '@') => self::block($lines, substr($part, 1), $path),
            default => self::method($source, $part, $path),
        };

        return self::dedent(\array_slice($lines, $from - 1, $to - $from + 1));
    }

    /**
     * @return array{int, int} The first and last lines of the method
     */
    private static function method(string $source, string $name, string $path): array
    {
        $tokens = \PhpToken::tokenize($source);
        foreach ($tokens as $i => $token) {
            if (!$token->is(\T_FUNCTION)) {
                continue;
            }
            for ($j = $i + 1; $tokens[$j]->isIgnorable(); ++$j) {
            }
            if ($tokens[$j]->text !== $name) {
                continue;
            }

            $depth = 0;
            for (; isset($tokens[$j]); ++$j) {
                if ('{' === $tokens[$j]->text || $tokens[$j]->is([\T_CURLY_OPEN, \T_DOLLAR_OPEN_CURLY_BRACES])) {
                    ++$depth;
                } elseif ('}' === $tokens[$j]->text && 0 === --$depth) {
                    return [$token->line, $tokens[$j]->line];
                }
            }
        }

        throw new \InvalidArgumentException(\sprintf('No method "%s" in "%s".', $name, $path));
    }

    /**
     * @param list<string> $lines
     *
     * @return array{int, int} The lines opening and closing the block that holds the first line with $needle
     */
    private static function block(array $lines, string $needle, string $path): array
    {
        foreach ($lines as $i => $line) {
            if (!str_contains($line, $needle)) {
                continue;
            }
            for ($from = $i; $from > 0 && !str_ends_with(rtrim($lines[$from]), '{'); --$from) {
            }
            $depth = 0;
            for ($to = $from; isset($lines[$to]); ++$to) {
                $depth += substr_count($lines[$to], '{') - substr_count($lines[$to], '}');
                if (0 === $depth) {
                    return [$from + 1, $to + 1];
                }
            }
        }

        throw new \InvalidArgumentException(\sprintf('No "%s" in "%s".', $needle, $path));
    }

    /**
     * @param list<string> $lines
     */
    private static function dedent(array $lines): string
    {
        $indent = min(array_map(
            static fn (string $line): int => \strlen($line) - \strlen(ltrim($line)),
            array_filter($lines, static fn (string $line): bool => '' !== trim($line)) ?: [''],
        ));

        return implode("\n", array_map(static fn (string $line): string => substr($line, $indent), $lines));
    }

    /**
     * Splits highlighted HTML into lines, closing and reopening the spans a
     * multi-line token crosses.
     *
     * @return list<string>
     */
    private static function split(string $html): array
    {
        $lines = [];
        $open = null;
        foreach (explode("\n", $html) as $line) {
            $line = (null !== $open ? $open : '').$line;
            $last = strrpos($line, '<span');
            $close = strrpos($line, '</span>');
            $open = false !== $last && (false === $close || $close < $last) ? substr($line, $last, strpos($line, '>', $last) - $last + 1) : null;
            $lines[] = $line.(null !== $open ? '</span>' : '');
        }

        return $lines;
    }

    /**
     * @return array<int, true> The line numbers of a spec like "2-4,9"
     */
    private static function lines(string $spec): array
    {
        $lines = [];
        foreach (array_filter(explode(',', $spec)) as $range) {
            [$from, $to] = array_map('intval', explode('-', $range)) + [1 => null];
            foreach (range($from, $to ?? $from) as $line) {
                $lines[$line] = true;
            }
        }

        return $lines;
    }
}
