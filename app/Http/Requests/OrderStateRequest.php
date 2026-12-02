<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class OrderStateRequest extends FormRequest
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
            'title' => 'required',
            'type' => ['required', Rule::in(['in_progress', 'ready'])]
        ];
    }

    /**
     * Get errors when exception has been occurred
     * @param Validator $validator
     * @return void
     */
    public function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(
            data: [
                "status" => "error",
                "message" => implode(",", $validator->errors()->all()),
                "data" => $validator->errors()],
            status: 422));
    }

    public function attributes()
    {
        return [
            'type' => 'تنظیمات وضعیت سفارش'
        ];
    }
}
