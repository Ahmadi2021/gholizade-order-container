<?php

namespace App\Http\Requests\Transaction;

use App\Rules\InstallmentValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateTransactionRequest extends FormRequest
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
            'products' => ['nullable',"array"],
            'user_id' => ['required'],
            'price' => ['required'],
            'isSuccess' => ['required', 'boolean'],
            'description' => ['nullable'],
            'type' => ['required'],
            'real_name' => ['nullable'],
            'last_four_digit_card_number' => ['nullable'],
            'last_six_digit_tracking_code' => ['nullable'],
            'deposit_date' => ['nullable'],
            'transaction_source_id' => ['nullable' ,'exists:transaction_sources,id'],
            'is_installment' => ['required' , 'in:0,1'],
            'installments' => [Rule::when($this->is_installment , ['required','array','filled', new InstallmentValidationRule()])],
            'installments.*.id' =>['required','exists:order_installments,id'],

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
