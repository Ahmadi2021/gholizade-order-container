<?php

namespace App\Http\Requests\Order;

use App\Models\OrderItem;
use App\Models\Transaction;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class EnrollProductRequest extends FormRequest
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
            "price" => ["nullable", "string"],
            "by_user_id" => ["required", "numeric",],
            "item_id" => ["bail", "required", "numeric"],
            "item_type" => ["bail", "required", "string", "in:" . implode(",", OrderItem::getAllAvailableContentType())],
            "package_id" => ["nullable", "numeric",],
            "service_items" => ["nullable", "array",],
            "service_items.*" => ["required", "numeric",],
            "user_ids" => ["bail", "required", "array", "filled"],
            "user_ids.*" => ["bail", "required", "numeric"],
            "description" => ["required", "string", "max:1024",],
            "transaction_type" => ["required", "string", "in:" . implode(",", Transaction::getConcern())],
            "add_to_crm" => ["nullable", "bool",],
        ];
    }

    public function attributes(): array
    {
        return [
            "price" => "قیمت",
            "item_id" => "شناسه محصول",
            "item_type" => "نوع محصول",
            "user_ids" => "شناسه های کاربران",
            "user_ids.*" => "شناسه کاربر",
            "description" => "علت تراکنش",
            "transaction_type" => "نوع تراکنش",
            "package_id" => "شناسه پکیج",
            "service_items" => "شناسه سرویس ها",
            "add_to_crm" => "آیا به CRM افزوده شود",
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
}
