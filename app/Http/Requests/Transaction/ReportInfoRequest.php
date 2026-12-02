<?php

namespace App\Http\Requests\Transaction;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ReportInfoRequest extends FormRequest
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
            "from" => ["required", "numeric", "lte:" . $this->input("to"),],
            "to" => ["required", "numeric", "gte:" . $this->input("from"),],
        ];
    }

    public function attributes(): array
    {
        return [
            "from" => "از تاریخ",
            "to" => "تا تاریخ",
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
