<?php

namespace App\Http\Requests\Admin\Transaction\Installment;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

class TransactionInstallmentsRequest extends FormRequest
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
            'transaction_id' => ['required', 'numeric', 'exists:transactions,id',],
        ];
    }

    public function attributes(): array
    {
        return [
            'transaction_id' => 'شناسه تراکنش',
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
