<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreQuizAttemptRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'answers' => ['present', 'array', 'max:200'],
            'answers.*' => ['nullable', function (string $attribute, mixed $value, Closure $fail): void {
                $isChoice = fn (mixed $pick): bool => is_int($pick) && $pick >= 0 && $pick <= 50;
                $valid = $isChoice($value)
                    || (is_string($value) && mb_strlen($value) <= 255)
                    || (is_array($value) && array_is_list($value) && count($value) <= 30
                        && collect($value)->every(fn (mixed $pick) => $pick === null || $isChoice($pick)
                            || (is_string($pick) && mb_strlen($pick) <= 255)));
                if (! $valid) {
                    $fail('An answer was not one of the choices.');
                }
            }],
            'timeSpent' => ['nullable', 'integer', 'min:0', 'max:86400'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'answers.present' => 'Send your answers.',
        ];
    }
}
