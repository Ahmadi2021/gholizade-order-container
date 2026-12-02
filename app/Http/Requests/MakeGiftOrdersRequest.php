<?php

namespace App\Http\Requests;

use App\Models\OrderItem;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class MakeGiftOrdersRequest extends FormRequest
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
            "user_ids" => ["required", "array", "filled",],
            "user_ids.*" => ["required", "numeric", "min:1",],
            "by_user" => ["required", "numeric", "min:1",],
            "description" => ["required", "string", "max:1024",],
            "qty" => ["required", "numeric", "min:1",],
            "item_id" => ["required", "numeric", "min:1",],
            "item_type" => ["required", "string", Rule::in(OrderItem::getAllAvailableContentType())],
        ];
    }

    public function attributes(): array
    {
        return [
            "user_ids" => "کاربران",
            "user_ids.*" => "کاربر",
            "by_user" => "اپراتور",
            "description" => "توضیحات",
            "qty" => "تعداد",
            "item_id" => "محصول",
            "item_type" => "نوع محصول",
        ];
    }
    public function failedValidation(Validator $validator)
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
}
