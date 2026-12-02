<?php

namespace App\Http\Requests\Order\TelegramCourse;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class TelegramCourseEnrollRequest extends FormRequest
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
            'user_id' => 'required|integer',
            'post_id' => 'required|integer',
        ];
    }

    public function attributes()
    {
        return
        [
            'user_id' => 'شناسه کاربر' ,
            'post_id' => 'شناسه دوره' ,
        ];
    }

    public function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(
            data: [
                "status" => "error",
                "message" => implode(",", $validator->errors()->all()),
                "data" => $validator->errors()],
            status: 422));
    }
}
