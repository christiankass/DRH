<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLocaleRequest extends FormRequest
{
    public function rules(): array
    {
        return ['locale' => ['required', 'string', Rule::in(config('sigrh.locales'))]];
    }
}
