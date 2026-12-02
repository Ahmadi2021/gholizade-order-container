<?php

namespace App\Http\Requests\Discount;

use App\Models\Discount;
use App\Rules\CheckValueBetweenRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreDiscountRequest extends FormRequest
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
            "title" => ["bail", "required", "string", "min:3", "max:255"],
            "expired_at" => ["nullable", "gt:" . time()],
            "usable_count" => ["nullable", "numeric", "min:1"],
            "code" => ["bail", "required", "string", "min:1", "max:255", "unique:discounts,code"],
            "type" => ["bail", "required", "in:0,1"],
            "value" => ["bail", "required", new CheckValueBetweenRule($this->type)],
            "first_order" => ["nullable", "boolean"],
            "min_order_price" => ["nullable", "string"],
            "max_discount_price" => ["nullable", "string"],
            "is_user_specific" => ["nullable", "boolean",],
            "is_product_specific" => ["nullable", "boolean",],
            "user_ids" => ["nullable", "array", Rule::requiredIf(fn() => $this->input("is_user_specific")),],
            "product_ids" => ["nullable", "array", Rule::requiredIf(fn() => $this->input("is_product_specific")),],
        ];
    }

    public function attributes()
    {
        return [
            "title" => "عنوان",
            "type" => "نوع",
            "user_ids.*" => "شناسه کاربری",
            "expired_at" => "تاریخ انقضا",
            "usable_count" => "تعداد قابل استفاده",
            "code" => "کد",
            "value" => "مقدار",
            "first_order" => "اولین سفارش",
            "min_order_price" => "حداقل مبلغ سفارش",
            "max_discount_price" => "حداکثر مبلغ تخفیف",
            "product_ids.*" => "شناسه محصول",
        ];
    }

    public function messages()
    {
        return [
            "expired_at.after" => "تاریخ انقضا باید جلو تر از زمان حال باشد",
            "code.unique" => "کد تخفیف قبلا ثبت شده است",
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
