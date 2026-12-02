<?php

namespace App\Http\Requests\Order\installment;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class IndividualInstallmentPayRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            "payment_method" => ['required','exists:banks,name'],
            "order_installment_id" => ['required', Rule::exists('order_installments','id')
//                ->where(function($query){
//                $query->where('user_id', $this->user()->id);
//            })
            ],
            'user_id' => ['required'],
        ];
    }

    public function attributes(): array
    {
        return [
            "payment_method" => " روش پرداخت",
            "order_installment_id" => "شناسه قسط",
            "user_id" => "شناسه کاربر",

        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'status' => "error",
            'message' => implode(' , ', $validator->errors()->all()),
            'data' => $validator->errors()
        ], 422));
    }
}
