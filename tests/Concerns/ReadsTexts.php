<?php

namespace Tests\Concerns;

use PhpToken;
use Symfony\Component\Finder\Finder;

/**
 * I testi dell'app, letti dal codice: quelli da tradurre e quelli dimenticati.
 */
trait ReadsTexts
{
    /** Le funzioni che traducono, nelle pagine e nel server. */
    private const JS_CALL = '/(?<![\w.])(?:t|tn|rich)\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/u';

    private const PHP_FUNCTIONS = ['__', 'trans', 'trans_choice'];

    /** Qui dentro il testo lo legge solo chi sviluppa, nei log. */
    private const NOT_FOR_PEOPLE = ['LogicException', 'RuntimeException', 'InvalidArgumentException'];

    /** Una frase, cioè due parole vicine, oppure una parola con la maiuscola. */
    private const SENTENCE = '/^[\s"(]*\p{Lu}[\p{L}\']+([ ,.:]|$)|\p{Ll}{2,},? \p{L}/u';

    /** SQL, HTML, intestazioni HTTP e caratteri dei PDF. */
    private const CODE = '/[_<>=]| as |^(Accept|Referer|DejaVu Sans)$/';

    /**
     * Ogni testo da tradurre, con un file in cui compare.
     *
     * @return array<string, string>
     */
    private function texts(): array
    {
        $texts = [];

        foreach (Finder::create()->files()->in(resource_path('js'))->notPath(['/^(actions|routes|wayfinder)\//', 'lib/i18n.ts'])->name('/\.tsx?$/') as $file) {
            preg_match_all(self::JS_CALL, $file->getContents(), $found);

            foreach ($found[1] as $literal) {
                $texts[$this->unquote($literal)] ??= $file->getRelativePathname();
            }
        }

        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            foreach ($this->phpTexts($file->getContents())['translated'] as $text) {
                $texts[$text] ??= $file->getRelativePathname();
            }
        }

        foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
            preg_match_all('/(?:__|@lang|trans_choice|\$t)\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/u', $file->getContents(), $found);

            foreach ($found[1] as $literal) {
                $texts[$this->unquote($literal)] ??= $file->getRelativePathname();
            }
        }

        // I messaggi di Laravel: conta il testo italiano, non il codice.
        foreach (Finder::create()->files()->in(lang_path('it'))->name('*.php') as $file) {
            $lines = require $file->getPathname();
            array_walk_recursive($lines, function (string $line) use (&$texts, $file): void {
                $texts[$line] ??= 'lang/it/'.$file->getFilename();
            });
        }

        foreach ($this->dictionary('it') as $line) {
            $texts[$line] ??= 'lang/it.json';
        }

        // Un codice di Laravel usato dall'app, come `auth.throttle`, è già tra quelli sopra.
        return array_filter($texts, fn (string $text) => preg_match('/^[a-z_]+\.[a-z_.]+$/', $text) !== 1 && trim($text) !== '', ARRAY_FILTER_USE_KEY);
    }

    /**
     * @return array<string, string>
     */
    private function dictionary(string $language): array
    {
        return json_decode((string) file_get_contents(lang_path("{$language}.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * I testi di un file PHP: quelli dentro una funzione che traduce e le frasi
     * scritte fuori, che resterebbero in italiano.
     *
     * @return array{translated: list<string>, loose: list<array{line: int, text: string}>}
     */
    private function phpTexts(string $code): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($code), fn (PhpToken $token) => ! $token->isIgnorable()));
        $translated = [];
        $loose = [];
        $skipUntil = -1;

        foreach ($tokens as $index => $token) {
            if ($index <= $skipUntil) {
                continue;
            }

            $calls = ($tokens[$index + 1] ?? null)?->text === '(';

            if ($calls && $token->is(T_STRING) && in_array($token->text, self::PHP_FUNCTIONS, true)) {
                $text = $tokens[$index + 2];

                if ($text->is(T_CONSTANT_ENCAPSED_STRING)) {
                    $translated[] = $this->unquote($text->text);
                    $skipUntil = $index + 2;
                } elseif ($text->text !== ')') {
                    $loose[] = ['line' => $token->line, 'text' => 'il testo da tradurre va scritto per intero'];
                }
            } elseif ($token->is(T_ATTRIBUTE) || ($calls && in_array($token->text, self::NOT_FOR_PEOPLE, true))) {
                $skipUntil = $this->closing($tokens, $index);
            } elseif ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])) {
                $text = $token->is(T_CONSTANT_ENCAPSED_STRING) ? $this->unquote($token->text) : $token->text;

                if (preg_match(self::SENTENCE, $text) === 1 && preg_match(self::CODE, $text) !== 1) {
                    $loose[] = ['line' => $token->line, 'text' => trim($text)];
                }
            }
        }

        return ['translated' => $translated, 'loose' => $loose];
    }

    /**
     * @param  list<PhpToken>  $tokens
     */
    private function closing(array $tokens, int $start): int
    {
        $depth = $tokens[$start]->is(T_ATTRIBUTE) ? 1 : 0;

        for ($index = $start + 1; $index < count($tokens); $index++) {
            $depth += match (true) {
                in_array($tokens[$index]->text, ['(', '['], true) => 1,
                in_array($tokens[$index]->text, [')', ']'], true) => -1,
                default => 0,
            };

            if ($depth === 0) {
                return $index;
            }
        }

        return count($tokens);
    }

    private function unquote(string $literal): string
    {
        return strtr(substr($literal, 1, -1), ['\\\\' => '\\', "\\'" => "'", '\\"' => '"', '\n' => $literal[0] === '"' ? "\n" : '\n']);
    }
}
