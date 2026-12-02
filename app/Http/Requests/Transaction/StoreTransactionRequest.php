<?php

namespace App\Http\Requests\Transaction;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreTransactionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'products' => ["array"],
            'user_id' => ['required'],

            'is_installment' => ['required', 'in:0,1',],
            'price' => [Rule::when($this->is_installment == 0, ['required'])],
            'transactionId' => [Rule::when($this->is_installment == 0, ['required'])],

            'isSuccess' => ['required', 'boolean'],
            'description' => ['required'],
            'type' => ['required'],
            'real_name' => ['nullable'],
            'last_four_digit_card_number' => ['nullable'],
            'last_six_digit_tracking_code' => ['nullable'],
            'deposit_date' => ['nullable'],
            'transaction_source_id' => ['nullable', 'exists:transaction_sources,id']
        ];
    }

    public function attributes(): array
    {
        return [
            "products" => "محصولات",
            'description' => 'توضیحات تراکنش',
            'user_id' => 'کاربر',
            'price' => 'مبلغ تراکنش',
            'type' => 'نوع تراکنش'
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json(
            data: [
                'status' => "error",
                'message' => implode(' , ', $validator->errors()->all()),
                'data' => $validator->errors()],
            status: 422));
    }
}
