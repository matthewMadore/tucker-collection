<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string|ValidationRule|Rule|\Stringable>|string>
     */
    public function rules(): array
    {
        // The settings routes require login, so there's always a user here.
        return $this->profileRules($this->user() ?? throw new AuthenticationException);
    }
}
