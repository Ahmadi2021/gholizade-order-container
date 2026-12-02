<?php

namespace App\Http\Requests\Admin\Transaction\Installment;

use App\Models\Transaction;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class StorePaymentRequest extends FormRequest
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
            'deposit_date' => ['required', 'numeric',],
//            'user_id' => ['required', 'numeric',],
            'order_installment_id' => ['required', 'numeric', Rule::exists('order_installments', 'id')],
            'transaction_code' => ['required', 'string',],
            'description' => ['required', 'string',],
            'concern' => ['required', 'string', 'in:' . implode(',', Transaction::getConcern()),],
            'is_accountant' => ['required', 'boolean',],
        ];
    }

    public function attributes(): array
    {
        return [
            'deposit_date' => 'تاریخ واریز',
            'order_installment_id' => 'شناسه قسط',
            'transaction_code' => 'کد رهگیری',
            'description' => 'توضیحات',
            'concern' => 'روش پرداخت',
//            'user_id' => 'کاربر',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            response()->json(
                data: [
                    'message' => implode(', ', $validator->errors()->all()),
                    'status' => 'error',
                    'data' => $validator->errors()->all(),
                ],
                status: Response::HTTP_UNPROCESSABLE_ENTITY
            ));
    }

    protected function failedAuthorization()
    {
        throw new HttpResponseException(
            response()->json(
                data: [
                    'message' => "مجوز دسترسی نامعتبر است",
                    'status' => 'error',
                ],
                status: Response::HTTP_FORBIDDEN
            ));
    }
}
