<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReopenPeriodRequest extends FormRequest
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
            'reason' => ['nullable', 'string', 'max:500'],
            'correlation_id' => ['nullable', 'uuid'],
            'reversal_entry_ids' => ['sometimes', 'array'],
            'reversal_entry_ids.*' => ['integer', 'exists:journal_entries,id'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'correlation_id' => $this->input('correlationId', $this->input('correlation_id')),
            'reversal_entry_ids' => $this->input('reversalEntryIds', $this->input('reversal_entry_ids', [])),
        ]);
    }
}
