<?php

namespace App\Concerns;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait ProfileValidationRules
{
    /**
     * Get the validation rules used to validate user profiles.
     *
     * @return array<string, list<string|ValidationRule|\Illuminate\Contracts\Validation\Rule|\Stringable>>
     */
    protected function profileRules(User $user): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($user),
        ];
    }

    /**
     * Get the validation rules used to validate user names.
     *
     * @return list<string|ValidationRule|\Illuminate\Contracts\Validation\Rule|\Stringable>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * Get the validation rules used to validate user emails: unique, except
     * for the user's own address.
     *
     * @return list<string|ValidationRule|\Illuminate\Contracts\Validation\Rule|\Stringable>
     */
    protected function emailRules(User $user): array
    {
        return [
            'required',
            'string',
            'email',
            'max:255',
            Rule::unique(User::class)->ignore($user->id),
        ];
    }
}
