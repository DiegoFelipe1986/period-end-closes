<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ClosePeriodRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'actor_id' => ['nullable', 'integer', 'exists:users,id'],
            'initiated_by' => ['nullable', 'string', 'max:255'],
            'correlation_id' => ['nullable', 'uuid'],
            'force' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'initiated_by' => $this->input('initiatedBy', $this->input('initiated_by')),
            'correlation_id' => $this->input('correlationId', $this->input('correlation_id')),
        ]);
    }
}
