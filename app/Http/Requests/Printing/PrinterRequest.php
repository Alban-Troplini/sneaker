<?php

namespace App\Http\Requests\Printing;

use App\Enums\PrinterType;
use App\Models\Printer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Il tipo si sceglie solo alla creazione: una stampa già fatta si deve poter
 * ripetere sulla stessa stampante.
 */
class PrinterRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $printer = $this->printer();
        $type = $this->type();
        $limits = ($type ?? PrinterType::Labels)->limits();

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique(Printer::class)->ignore($printer)],
            'type' => $printer === null ? ['required', Rule::enum(PrinterType::class)] : ['exclude'],
            'paper_width_mm' => ['bail', 'required', 'integer', 'between:'.implode(',', $limits['width'])],
            'paper_height_mm' => $type?->hasHeight() === false
                ? ['exclude']
                : ['bail', 'required', 'integer', 'between:'.implode(',', $limits['height'])],
            'system_name' => ['nullable', 'string', 'max:255'],
            'active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'paper_width_mm.integer' => 'Scrivi la larghezza in millimetri, senza virgola.',
            'paper_height_mm.integer' => 'Scrivi l\'altezza in millimetri, senza virgola.',
        ];
    }

    private function printer(): ?Printer
    {
        $printer = $this->route('printer');

        return $printer instanceof Printer ? $printer : null;
    }

    private function type(): ?PrinterType
    {
        $sent = $this->input('type');

        return $this->printer()->type ?? (is_string($sent) ? PrinterType::tryFrom($sent) : null);
    }
}
