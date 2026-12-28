<?php

namespace App\Http\Requests;

use App\Services\PrintService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ShopSettingsRequest extends FormRequest
{
    /** "C:\scontrini", "\\server\scontrini" o, fuori da Windows, "/srv/scontrini". */
    private const FULL_PATH = '#^([a-z]:[\\\\/]|\\\\\\\\[^\\\\/]|/)#i';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'print_folder' => ['bail', 'required', 'string', 'max:255', 'regex:'.self::FULL_PATH, $this->works(...)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'print_folder.required' => 'Scrivi la cartella di stampa.',
            'print_folder.regex' => 'Scrivi il percorso completo, per esempio C:\scontrini.',
        ];
    }

    /**
     * Una cartella sbagliata si scopre qui, non alla prima stampa.
     */
    private function works(string $attribute, mixed $value, Closure $fail): void
    {
        $problem = app(PrintService::class)->testFolder((string) $value);

        if ($problem !== null) {
            $fail($problem);
        }
    }
}
