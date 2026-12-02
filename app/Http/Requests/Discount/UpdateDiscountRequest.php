<?php

namespace App\Http\Requests\Discount;

use App\Models\Discount;
use App\Rules\CheckValueBetweenRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateDiscountRequest extends FormRequest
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
            "title" => ["nullable", "string", "min:3", "max:255"],
            "expired_at" => ["nullable", "gt:" . time()],
            "usable_count" => ["nullable", "numeric", "min:1"],
            "code" => ["nullable", "string", "min:1", "max:255", Rule::unique("discounts", "code")->ignore($this->discount_id)],
            "type" => ["nullable", "in:0,1"],
            "value" => ["bail", Rule::requiredIf(fn() => in_array($this->input("type"), [0, 1])), new CheckValueBetweenRule($this->type)],
            "first_order" => ["nullable", "boolean"],
            "min_order_price" => ["nullable"],
            "max_discount_price" => ["nullable"],
            "product_type" => ["nullable", "string",],
            "user_ids" => ["nullable", "array", Rule::requiredIf(fn() => $this->input("is_user_specific")),],
            "product_ids" => ["nullable", "array", Rule::requiredIf(fn() => $this->input("is_product_specific")),],
            "is_user_specific" => ["nullable", "boolean",],
            "is_product_specific" => ["nullable", "boolean",],
        ];
    }

    public function attributes()
    {
        return [
            "discount_id" => "شناسه تخفیف",
            "title" => "عنوان",
            "type" => "نوع",
            "expired_at" => "تاریخ انقضا",
            "usable_count" => "تعداد قابل استفاده",
            "code" => "کد",
            "value" => "مقدار",
            "first_order" => "اولین سفارش",
            "min_order_price" => "حداقل مبلغ سفارش",
            "max_discount_price" => "حداکثر مبلغ تخفیف",
            "user_ids" => "شناسه های کاربری",
            "product_ids" => "شناسه های محصول",
            "is_user_specific" => "مختص کاربران",
            "is_product_specific" => "مختص محصولات",
        ];
    }

    public function messages()
    {
        return [
            "expired_at.after" => "تاریخ انقضا باید جلو تر از زمان حال باشد",
            "discount_id.exists" => "شناسه تخفیف معتبر نمی باشد",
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
