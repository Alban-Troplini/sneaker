<?php

namespace App\Http\Requests\Ratings;

use App\Models\ProductRating;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * I voti cambiati nella pagina, per id del criterio. Senza `score` il voto si
 * toglie. `seen` è ciò che la pagina mostrava: serve a non coprire il voto di un
 * altro senza dirlo.
 */
class VotesRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'votes' => ['required', 'array'],
            'votes.*' => ['array'],
            'votes.*.score' => ['nullable', 'required_with:votes.*.note', 'integer', 'between:'.ProductRating::MIN.','.ProductRating::MAX],
            'votes.*.note' => ['nullable', 'string', 'max:500'],
            'votes.*.seen_score' => ['nullable', 'integer'],
            'votes.*.seen_note' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'votes.required' => 'Non c\'è nessun voto da salvare.',
            'votes.*.score.required_with' => 'Per scrivere una nota serve anche il voto.',
            'votes.*.score.*' => 'Il voto va da 1 a 5.',
            'votes.*.note.max' => 'La nota può avere al massimo :max caratteri.',
        ];
    }

    /**
     * @return array<int, array{score: int|null, note: string|null, seen_score: int|null, seen_note: string|null}>
     */
    public function votes(): array
    {
        $number = fn (mixed $value) => $value === null ? null : (int) $value;

        return array_map(fn (array $vote) => [
            'score' => $number($vote['score'] ?? null),
            'note' => $vote['note'] ?? null,
            'seen_score' => $number($vote['seen_score'] ?? null),
            'seen_note' => $vote['seen_note'] ?? null,
        ], $this->validated('votes'));
    }
}
