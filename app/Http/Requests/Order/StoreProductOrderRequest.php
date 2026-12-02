<?php

namespace App\Http\Requests\Order;

use App\Models\OrderItem;
use App\Rules\CheckPostRule;
use App\Rules\CheckServiceItemRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreProductOrderRequest extends FormRequest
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
            "package_id" => [Rule::requiredIf(fn() => in_array($this->input("item_type"), OrderItem::postPackage())), "nullable",],
            "service_items" => ["nullable", "array",],
            "service_items.*" => ["required", "numeric", new CheckServiceItemRule()],
            "qty" => ["nullable", "integer", "min:1",],
            "user_id" => ["required", "numeric"],
            "discount_code" => ["nullable", "string", "exists:discounts,code",],
            "payment_method" => ["nullable", "string", "max:255"],
        ];
    }

    public function attributes(): array
    {
        return [
            "item_id" => "شناسه محصول",
            "item_type" => "نوع محصول",
            "package_id" => "شناسه پکیج",
            "service_items" => "شناسه های خدمت",
            "service_items.*" => "شناسه خدمت",
            "qty" => "تعداد",
            "user_id" => "شناسه کاربر",
            "discount_code" => "کد تخفیف",
            "payment_method" => "روش پرداخت",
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
