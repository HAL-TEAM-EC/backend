<?php

namespace App\Http\Requests;

use App\Constants\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 注文確定。
 *
 * 会員情報を持たないため、配送先は毎回入力してもらう前提。
 * 入力値はそのまま orders のスナップショット列に入る。
 * 桁数は orders の列定義に合わせてある（超えると MySQL で切り捨て or エラーになる）。
 */
class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'payment_method'         => ['required', 'string', Rule::in(PaymentMethod::all())],
            'shipping_name'          => ['required', 'string', 'max:100'],
            'shipping_name_kana'     => ['nullable', 'string', 'max:100'],
            // 郵便番号はハイフンありの8文字に統一する
            'shipping_postal_code'   => ['required', 'string', 'regex:/\A\d{3}-\d{4}\z/'],
            'shipping_prefecture'    => ['required', 'string', 'max:10'],
            'shipping_city'          => ['required', 'string', 'max:100'],
            'shipping_address_line1' => ['required', 'string', 'max:255'],
            'shipping_address_line2' => ['nullable', 'string', 'max:255'],
            'shipping_phone'         => ['required', 'string', 'max:20', 'regex:/\A[0-9\-]+\z/'],
            'note'                   => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'shipping_postal_code.regex' => '郵便番号は 123-4567 の形式で入力してください。',
            'shipping_phone.regex'       => '電話番号は数字とハイフンで入力してください。',
            'payment_method.in'          => '対応していない支払い方法です。',
        ];
    }

    /**
     * OrderService に渡す配送先スナップショット。
     *
     * @return array<string, mixed>
     */
    public function shippingAttributes(): array
    {
        return $this->safe()->except(['payment_method', 'user_id']);
    }
}
