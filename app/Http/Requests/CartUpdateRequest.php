<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** カートの数量変更。0 を指定した場合は行の削除として扱う。 */
class CartUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
