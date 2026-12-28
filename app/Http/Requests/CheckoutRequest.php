<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Guest checkout. Deliberately has no amount field: the price is always
 * read from the art piece in CheckoutService. Ships within the United
 * States only (customs, import VAT and overseas insurance aren't worth it
 * at this size), so the country must be US.
 */
final class CheckoutRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'shipping_address' => ['required', 'array'],
            'shipping_address.name' => ['required', 'string', 'max:255'],
            'shipping_address.line1' => ['required', 'string', 'max:255'],
            'shipping_address.line2' => ['nullable', 'string', 'max:255'],
            'shipping_address.city' => ['required', 'string', 'max:255'],
            'shipping_address.state' => ['required', 'string', 'max:255'],
            'shipping_address.postal_code' => ['required', 'string', 'max:20'],
            'shipping_address.country' => ['required', 'string', Rule::in(['US'])],
        ];
    }

    /**
     * Readable names for error messages ("The city field is required."
     * instead of "The shipping address.city field is required.").
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'shipping_address.name' => 'name',
            'shipping_address.line1' => 'address',
            'shipping_address.line2' => 'address line 2',
            'shipping_address.city' => 'city',
            'shipping_address.state' => 'state',
            'shipping_address.postal_code' => 'ZIP / postal code',
            'shipping_address.country' => 'country',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'shipping_address.country.in' => __('We only ship within the United States.'),
        ];
    }

    /**
     * The validated address; line 2 only when given, as before.
     *
     * @return array{name: string, line1: string, line2?: string, city: string, state: string, postal_code: string, country: string}
     */
    public function shippingAddress(): array
    {
        $field = fn (string $name): string => $this->string("shipping_address.{$name}")->value();

        return [
            'name' => $field('name'),
            'line1' => $field('line1'),
            ...($this->filled('shipping_address.line2') ? ['line2' => $field('line2')] : []),
            'city' => $field('city'),
            'state' => $field('state'),
            'postal_code' => $field('postal_code'),
            'country' => $field('country'),
        ];
    }
}
