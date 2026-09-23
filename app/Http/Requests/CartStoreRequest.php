<?php

namespace App\Http\Requests;

use App\Constants\CreatureGrade;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * カート投入。
 *
 * creature_id は「識別個体を名指しで選んだとき」だけ送る。
 * 個体群から数量指定で買う通常のケースでは送らない（null が正常系）。
 */
class CartStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'product_id'  => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            // grade は NOT NULL。未指定なら standard として扱う
            'grade'       => ['nullable', 'string', Rule::in(CreatureGrade::all())],
            'creature_id' => ['nullable', 'integer', Rule::exists('creatures', 'id')->whereNull('deleted_at')],
            'quantity'    => ['nullable', 'integer', 'min:1', 'max:9999'],
        ];
    }

    public function grade(): string
    {
        return $this->input('grade') ?? CreatureGrade::STANDARD;
    }

    public function quantity(): int
    {
        return (int) ($this->input('quantity') ?? 1);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'product_id.exists'  => '指定された商品は取り扱っていません。',
            'creature_id.exists' => '指定された個体は取り扱っていません。',
            'grade.in'           => '指定されたグレードは存在しません。',
        ];
    }
}
