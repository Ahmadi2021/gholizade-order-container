<?php

namespace App\Http\Requests\Transmission;

use App\Models\Transmission;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateTransmissionRequest extends FormRequest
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
            'transmission_id' => 'required',
            'title' => 'required',
            'picture' => ['nullable'],
            'status' => 'required',
            'take_address' => 'required',
            'price' => ['nullable', "string",],
            'free_transmission' => ["nullable", "string",],
            'city_id' => ["numeric", 'nullable', Rule::requiredIf(fn() => $this->input('for_other_cities') == 'active' and $this->input('pricing_type') === Transmission::BY_LOCATION),],
            'pricing_type' => ['required', Rule::in(Transmission::getAllPricingTypes()),],
            'for_tehran' => ['nullable', "required_without:for_other_cities",
                Rule::requiredIf(fn() => $this->input('pricing_type') === Transmission::BY_LOCATION and $this->input('for_other_cities') !== 'active'),],
            'for_other_cities' => ['nullable', "required_without:for_tehran",
                Rule::requiredIf(fn() => $this->input('pricing_type') === Transmission::BY_LOCATION and $this->input('for_tehran') !== 'active'),],
            'provience_id' => ['nullable', Rule::requiredIf(fn() => $this->input('for_other_cities') == 'active' and $this->input('pricing_type') === Transmission::BY_LOCATION),],
            'zone' => ['nullable', Rule::requiredIf(fn() => $this->input('for_tehran') == true and $this->input('pricing_type') === Transmission::BY_LOCATION), 'numeric', 'between:1,22'],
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

    public function attributes(): array
    {
        return [
            'title' => 'عنوان',
            'picture' => 'تصویر',
            'status' => 'وضعیت',
            'take_address' => 'دریافت آدرس',
            'price' => 'قیمت',
            'pricing_type' => 'نوع قیمت گذاری',
            'for_tehran' => 'برای تهران',
            'for_other_cities' => 'برای شهرستان ها',
            'provience_id' => 'شناسه استان',
            'zone' => 'منطقه',
            'city_id' => 'شناسه شهر',
        ];
    }
}
