<?php

namespace App\Http\Requests\Discount;

use App\Models\OrderItem;
use App\Rules\CheckPostRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class ValidateDiscountCodeRequest extends FormRequest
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
            "item_id" => ["required", "numeric", new CheckPostRule()],
            "item_type" => ["required", "string", Rule::in(array_diff(OrderItem::getAllAvailableContentType(), [OrderItem::PHYSICAL])),],
            "package_id" => ["nullable", "numeric",],
            "service_items" => ["nullable", "array",],
            "service_items.*" => ["required", "numeric",],
            "qty" => ["nullable", "numeric", "min:1",],
            "user_id" => ["required", "numeric",],
            "discount_code" => ["required", "string", "exists:discounts,code",],
        ];
    }

    public function attributes(): array
    {
        return [
            "item_id" => "شناسه محصول",
            "package_id" => "شناسه پکیج",
            "service_items" => "شناسه های خدمت",
            "service_items.*" => "شناسه خدمت",
            "qty" => "تعداد",
            "user_id" => "شناسه کاربر",
            "discount_code" => "کد تخفیف",
        ];
    }

    /**
     * Throw an exception when validation has been failed
     * @param Validator $validator
     * @return void
     */
    public function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(
            data: ['status' => "error",
                'message' => implode(' , ', $validator->errors()->all()),
                'data' => $validator->errors()],
            status: 422));
    }
}
