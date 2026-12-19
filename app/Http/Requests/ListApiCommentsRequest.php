<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ListApiCommentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'after' => ['sometimes', 'nullable', 'string', 'max:512'],
            'before' => ['sometimes', 'nullable', 'string', 'max:512'],
            'include_replies' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('include_replies')) {
            $value = $this->input('include_replies');

            if (is_string($value)) {
                $this->merge([
                    'include_replies' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value,
                ]);
            }
        }
    }

    /**
     * @return array{limit?: int, after?: string, before?: string, include_replies?: bool}
     */
    public function commentOptions(): array
    {
        $validated = $this->validated();
        $options = [];

        if (isset($validated['limit'])) {
            $options['limit'] = (int) $validated['limit'];
        }

        if (! empty($validated['after'])) {
            $options['after'] = $validated['after'];
        }

        if (! empty($validated['before'])) {
            $options['before'] = $validated['before'];
        }

        if (array_key_exists('include_replies', $validated)) {
            $options['include_replies'] = (bool) $validated['include_replies'];
        }

        return $options;
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Validation failed.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
