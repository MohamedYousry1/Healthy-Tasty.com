<?php

namespace App\Shared\Http;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class ApiFormRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        $errors = [];
        foreach ($validator->errors()->toArray() as $field => $messages) {
            $text = (string) ($messages[0] ?? '');
            $errors[] = [
                'code' => 'validation_error',
                'field' => $field,
                'message' => ['ar' => $text, 'en' => $text],
            ];
        }

        throw new HttpResponseException(response()->json([
            'data' => null,
            'meta' => (object) [],
            'errors' => $errors,
        ], 422));
    }
}
