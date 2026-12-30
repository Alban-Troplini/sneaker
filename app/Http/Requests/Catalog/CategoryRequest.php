<?php

namespace App\Http\Requests\Catalog;

use App\Models\Category;
use App\Models\SizeSystem;
use App\Support\CategoryTree;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CategoryRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                // Lo stesso nome può tornare in rami diversi: "Uomo" sotto Scarpe e sotto Maglie.
                Rule::unique(Category::class)
                    ->where('parent_id', $this->filled('parent_id') ? $this->integer('parent_id') : null)
                    ->ignore($this->route('category')),
            ],
            'parent_id' => ['nullable', 'integer', Rule::exists(Category::class, 'id')],
            'size_system_id' => ['required', 'integer', Rule::exists(SizeSystem::class, 'id')],
            'min_stock' => ['nullable', 'integer', 'between:0,999'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $category = $this->route('category');

                if (! $category instanceof Category) {
                    return;
                }

                if ($this->integer('size_system_id') !== $category->size_system_id
                    && $category->products()->whereHas('variants')->exists()) {
                    $validator->errors()->add('size_system_id', 'Le taglie non si possono cambiare: ci sono prodotti che le usano.');
                }

                if ($this->filled('parent_id') && in_array($this->integer('parent_id'), (new CategoryTree)->withDescendants($category->id), true)) {
                    $validator->errors()->add('parent_id', 'Una categoria non può stare dentro sé stessa o una sua sottocategoria.');
                }
            },
        ];
    }
}
