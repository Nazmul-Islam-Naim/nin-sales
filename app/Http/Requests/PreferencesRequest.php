<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PreferencesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'language' => ['required', 'in:bn,en'],
            'density' => ['required', 'in:comfort,compact'],
        ];
    }
}
