<?php

namespace App\Http\Requests\Transaction\Source;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class SourceUpdateRequest extends FormRequest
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
            'title' => ['required',Rule::unique('transaction_sources','title')->ignore($this->transactionSource->id)]
        ];
    }

    public function attributes():array
    {
        return [
            'title' => 'عنوان'
        ];
    }

    public function failedValidation(Validator $validator){
        throw  new HttpResponseException(response()->json(
            [
                'status' => 'error' ,
                'message' => implode(',' , $validator->errors()->all()),
                'data'    => $validator->errors()
            ]
            ,422));
    }

    public function failedAuthorization()
    {
        return new HttpResponseException(response()->json(
            [
                'status'  => 'error',
                'message' => "مجوز دسترسی به تراکنش ها معتبر نمی باشد",
            ],
            403));
    }
}
