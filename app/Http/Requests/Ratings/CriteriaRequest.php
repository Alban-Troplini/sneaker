<?php

namespace App\Http\Requests\Ratings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CriteriaRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'criteria' => ['present', 'array', 'max:20'],
            'criteria.*.id' => ['nullable', 'integer', 'distinct'],
            'criteria.*.name' => ['bail', 'required', 'string', 'max:60', 'distinct:ignore_case'],
            'criteria.*.active' => ['required', 'boolean'],
            'known' => ['present', 'array'],
            'known.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'criteria.max' => 'Al massimo :max criteri per categoria.',
            'criteria.*.name.required' => 'Scrivi il nome del criterio.',
            'criteria.*.name.max' => 'Al massimo :max caratteri.',
            'criteria.*.name.distinct' => 'Questo criterio c\'è già. Se è disattivato, basta riattivarlo.',
        ];
    }

    /**
     * @return list<array{id: int|null, name: string, active: bool}>
     */
    public function criteria(): array
    {
        return array_values(array_map(fn (array $row) => [
            'id' => isset($row['id']) ? (int) $row['id'] : null,
            'name' => $row['name'],
            'active' => (bool) $row['active'],
        ], $this->validated('criteria')));
    }

    /**
     * @return array<int, int>
     */
    public function known(): array
    {
        return array_map(intval(...), $this->validated('known'));
    }
}
