<?php

namespace App\Talk;

/**
 * Turns source code into HTML for the slides: PHP through the tokenizer of
 * PHP itself, Caddyfiles and the rest with a few regular expressions.
 */
final class Highlighter
{
    private const KEYWORDS = [
        \T_ABSTRACT, \T_ARRAY, \T_AS, \T_BREAK, \T_CASE, \T_CATCH, \T_CLASS, \T_CLONE, \T_CONST, \T_CONTINUE,
        \T_DEFAULT, \T_DO, \T_ECHO, \T_ELSE, \T_ELSEIF, \T_ENUM, \T_EXTENDS, \T_FINAL, \T_FINALLY, \T_FN,
        \T_FOR, \T_FOREACH, \T_FUNCTION, \T_GLOBAL, \T_IF, \T_IMPLEMENTS, \T_INSTANCEOF, \T_INTERFACE,
        \T_LIST, \T_MATCH, \T_NAMESPACE, \T_NEW, \T_PRINT, \T_PRIVATE, \T_PROTECTED, \T_PUBLIC, \T_READONLY,
        \T_REQUIRE, \T_REQUIRE_ONCE, \T_RETURN, \T_STATIC, \T_SWITCH, \T_THROW, \T_TRAIT, \T_TRY, \T_USE,
        \T_WHILE, \T_YIELD, \T_YIELD_FROM,
    ];

    public function highlight(string $code, string $language): string
    {
        return match ($language) {
            'php' => $this->php($code),
            'caddyfile' => $this->caddyfile($code),
            default => htmlspecialchars($code),
        };
    }

    private function php(string $code): string
    {
        $opening = !str_starts_with(ltrim($code), '<?php');
        $tokens = \PhpToken::tokenize($opening ? "<?php\n".$code : $code);
        if ($opening) {
            array_shift($tokens);
        }

        $html = '';
        foreach ($tokens as $i => $token) {
            $class = match (true) {
                $token->is([\T_COMMENT, \T_DOC_COMMENT]) => 'comment',
                $token->is([\T_VARIABLE]) => 'var',
                $token->is([\T_CONSTANT_ENCAPSED_STRING, \T_ENCAPSED_AND_WHITESPACE]) => 'str',
                $token->is([\T_LNUMBER, \T_DNUMBER]) => 'num',
                $token->is([\T_ATTRIBUTE]) => 'attr',
                $token->is(self::KEYWORDS) => 'kw',
                $token->is([\T_STRING, \T_NAME_QUALIFIED, \T_NAME_FULLY_QUALIFIED]) => $this->name($token, $tokens, $i),
                default => null,
            };
            $text = htmlspecialchars($token->text);
            $html .= null === $class ? $text : "<span class=\"$class\">$text</span>";
        }

        return $html;
    }

    /**
     * @param list<\PhpToken> $tokens
     */
    private function name(\PhpToken $token, array $tokens, int $i): ?string
    {
        if (\in_array(strtolower($token->text), ['true', 'false', 'null'], true)) {
            return 'kw';
        }

        // what follows tells a call from a type
        for ($j = $i + 1; isset($tokens[$j]) && $tokens[$j]->isIgnorable(); ++$j) {
        }
        if ('(' === ($tokens[$j]->text ?? '')) {
            return 'call';
        }

        return ctype_upper(ltrim($token->text, '\\')[0] ?? '') ? 'type' : null;
    }

    private function caddyfile(string $code): string
    {
        $lines = [];
        foreach (explode("\n", $code) as $line) {
            if (preg_match('/^(\s*)(#.*)$/', $line, $m)) {
                $lines[] = $m[1].'<span class="comment">'.htmlspecialchars($m[2]).'</span>';
                continue;
            }
            if (preg_match('/^(\s*)([a-z_]+)(.*)$/', $line, $m)) {
                $lines[] = $m[1].'<span class="kw">'.$m[2].'</span>'.htmlspecialchars($m[3]);
                continue;
            }
            $lines[] = htmlspecialchars($line);
        }

        return implode("\n", $lines);
    }
}
