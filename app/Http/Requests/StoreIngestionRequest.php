<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIngestionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var array<string, string> $storefronts */
        $storefronts = config('reviews.app_store.storefronts');

        return [
            'url' => ['required', 'string', 'max:2048'],
            'country' => ['nullable', 'string', Rule::in(array_keys($storefronts))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'url.required' => 'Paste an App Store link or app ID.',
            'country.in' => 'Pick a storefront from the list.',
        ];
    }
}
