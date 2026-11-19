<?php

namespace App\Http\Requests;

use App\Services\Leaderboards;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class LeaderboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['sometimes', 'string', 'in:home,diaspora'],
            'cursor' => ['sometimes', 'string', 'max:200'],
        ];
    }

    /**
     * La position portée par le curseur : niveau et identifiant du dernier joueur de la page précédente.
     *
     * @return array{0: int, 1: string}|null
     */
    public function position(): ?array
    {
        $cursor = $this->validated('cursor');

        if ($cursor === null) {
            return null;
        }

        return Leaderboards::decodeCursor($cursor)
            ?? throw ValidationException::withMessages(['cursor' => __('validation.regex', ['attribute' => 'cursor'])]);
    }
}
