<?php

namespace App\Http\Requests\Till;

use App\Enums\PrinterType;
use App\Models\Printer;
use App\Models\Register;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Le stampanti sono facoltative: una cassa può non averne ancora una.
 */
class RegisterRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $register = $this->register();

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique(Register::class)->ignore($register)],
            'receipt_printer_id' => $this->printer(PrinterType::Receipts, $register?->receipt_printer_id),
            'invoice_printer_id' => $this->printer(PrinterType::Invoices, $register?->invoice_printer_id),
            'active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'receipt_printer_id.*' => 'Scegli una stampante attiva per le ricevute.',
            'invoice_printer_id.*' => 'Scegli una stampante attiva per le fatture.',
        ];
    }

    /**
     * Una stampante disattivata si può solo tenere, se era già questa.
     *
     * @return array<mixed>
     */
    private function printer(PrinterType $type, ?int $currentId): array
    {
        return ['bail', 'present', 'nullable', 'integer', Rule::exists(Printer::class, 'id')
            ->where('type', $type->value)
            ->where(fn (Builder $query) => $query->where('active', true)->orWhere('id', $currentId))];
    }

    private function register(): ?Register
    {
        $register = $this->route('register');

        return $register instanceof Register ? $register : null;
    }
}
