<?php

namespace App\Services\ProductSync;

use Illuminate\Support\Facades\Validator;

class ProductValidator
{
    /**
     * Validate a normalized product array. Returns [bool ok, array data|array errors]
     */
    public static function Validate(array $p): array
    {
        $rules = [
            'external_id' => ['required', 'string'],
            'name' => ['required', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'category' => ['nullable', 'string'],
            'image' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
        ];

        $v = Validator::make($p, $rules);
        if ($v->fails()) {
            return [false, $v->errors()->all()];
        }
        return [true, $v->validated()];
    }
}
