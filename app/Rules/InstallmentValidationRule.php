<?php

namespace App\Rules;

use App\Models\OrderInstallments;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\Log;

class InstallmentValidationRule implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    private $failedInstallments = [];
    private  $message ;
    public function __construct()
    {

    }


    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        foreach ($value as $key=> $installment) {
            if(!array_key_exists('status', $installment)){
                $this->message = 'وضعیت قسط ' . ($key+1) .' وارد نشده است';
                return false;
            }
            if($installment['status'] == 1){
                if (empty($installment['price'])){
                    $this->message = 'مبلغ قسط '. ($key+1) .' وارد نشده است';
                    return false;
                }
                if (empty($installment['transaction_code'])){
                    $this->message = 'کد تراکنش قسط '. ($key+1) .' وارد نشده است';
                    return false;
                }
                if (empty($installment['payment_date'])){
                    $this->message = ' تاریخ قسط '. ($key+1) .' وارد نشده است';
                    return false;
                }
            }elseif($installment['status'] == 0) {
                if (empty($installment['price'])){
                    $this->message = 'مبلغ قسط '. ($key+1) .' وارد نشده است';
                    return false;
                }
                if (empty($installment['payment_date'])){
                    $this->message = ' تاریخ قسط '. ($key+1) .' وارد نشده است';
                    return false;
                }
            }
        }
        return true;
    }
    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message():string
    {
        return $this->message;
    }
}
