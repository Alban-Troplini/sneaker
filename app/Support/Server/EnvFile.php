<?php

namespace App\Support\Server;

use App\Exceptions\ServerProblem;

/**
 * Cambia qualche valore nel file `.env` e lascia il resto com'è.
 */
class EnvFile
{
    public function __construct(private ?string $path = null) {}

    /**
     * @param  array<string, string>  $values
     */
    public function set(array $values): void
    {
        $path = $this->path();
        $content = $this->content();
        $newLine = str_contains($content, "\r\n") ? "\r\n" : "\n";

        foreach ($values as $key => $value) {
            $line = $key.'='.$this->quote($value);
            $pattern = '/^'.preg_quote($key, '/').'=[^\r\n]*/m';

            $content = preg_match($pattern, $content) === 1
                ? (string) preg_replace_callback($pattern, fn () => $line, $content, 1)
                : rtrim($content).$newLine.$line.$newLine;
        }

        // Prima un file nuovo e poi lo scambio: a metà non resta mai un `.env` rotto.
        if (@file_put_contents($path.'.nuovo', $content) !== strlen($content) || ! @rename($path.'.nuovo', $path)) {
            throw new ServerProblem("Non riesco a scrivere il file {$path}.");
        }
    }

    public function get(string $key): string
    {
        return self::read($this->content(), $key);
    }

    /** Il valore di una riga in un file `.env`, vuoto se manca. */
    public static function read(string $content, string $key): string
    {
        return preg_match('/^'.preg_quote($key, '/').'=([^\r\n]*)/m', $content, $found) === 1
            ? stripslashes(trim($found[1], " \t\""))
            : '';
    }

    public function content(): string
    {
        $content = @file_get_contents($this->path());

        if ($content === false) {
            throw new ServerProblem("Il file {$this->path()} non c'è o non si legge.");
        }

        return $content;
    }

    private function path(): string
    {
        return $this->path ?? app()->environmentFilePath();
    }

    private function quote(string $value): string
    {
        return preg_match('/^[A-Za-z0-9_.:\/+=,-]*$/', $value) === 1 ? $value : '"'.addcslashes($value, '"\\$').'"';
    }
}
