<?php

namespace Tests\Feature;

use App\Support\Languages;
use Symfony\Component\Finder\Finder;
use Tests\Concerns\ReadsTexts;
use Tests\TestCase;

/**
 * Legge il codice, non le pagine: se fallisce dice quale testo manca e dove.
 * I testi italiani fuori da `t` nelle pagine li cerca invece `npm run check`.
 */
class TranslationsTest extends TestCase
{
    use ReadsTexts;

    public function test_every_text_is_translated_in_every_language()
    {
        $texts = $this->texts();
        $this->assertGreaterThan(200, count($texts));

        foreach (array_diff(Languages::codes(), [Languages::DEFAULT]) as $language) {
            $lines = array_filter($this->dictionary($language), fn (string $line) => trim($line) !== '');
            $missing = array_diff_key($texts, $lines);

            $this->assertSame([], array_map(fn (string $text, string $file) => "{$file}: {$text}", array_keys($missing), $missing), "Traduzioni mancanti in lang/{$language}.json");
            $this->assertSame([], array_keys(array_diff_key($lines, $texts)), "Testi in lang/{$language}.json che l'app non usa più");
        }
    }

    public function test_translations_keep_names_and_plurals()
    {
        foreach (array_diff(Languages::codes(), [Languages::DEFAULT]) as $language) {
            foreach ($this->dictionary($language) as $text => $line) {
                $this->assertSame($this->names($text), $this->names($line), "lang/{$language}.json, nomi con i due punti diversi: {$text}");
                $this->assertSame(substr_count($text, '|'), substr_count($line, '|'), "lang/{$language}.json, singolare e plurale: {$text}");
            }
        }
    }

    public function test_server_messages_go_through_the_translations()
    {
        /** @var list<string> $pending tappa 17: file ancora da tradurre */
        $pending = json_decode((string) file_get_contents(base_path('scripts/pending-texts.json')), true, flags: JSON_THROW_ON_ERROR)['php'];
        $loose = [];

        // I comandi del server restano in italiano; le province sono nomi propri.
        foreach (Finder::create()->files()->in(app_path())->notPath(['Console', 'Support/Server', 'Support/Province', 'Services/BackupService', 'Services/RestoreService', 'Services/ShopOpeningService'])->name('*.php') as $file) {
            $name = str_replace('\\', '/', $file->getRelativePathname());

            foreach ($this->phpTexts($file->getContents())['loose'] as ['line' => $line, 'text' => $text]) {
                $loose[$name][] = "app/{$name}:{$line} {$text}";
            }
        }

        $this->assertSame([], array_merge(...array_values(array_diff_key($loose, array_flip($pending)))), 'Testi fuori dalle traduzioni');
        $this->assertSame([], array_values(array_diff($pending, array_keys($loose))), 'Già tradotti: vanno tolti da scripts/pending-texts.json');
    }

    /**
     * @return list<string>
     */
    private function names(string $text): array
    {
        preg_match_all('/:[a-z_]+/i', $text, $found);
        $names = array_unique($found[0]);
        sort($names);

        return $names;
    }
}
