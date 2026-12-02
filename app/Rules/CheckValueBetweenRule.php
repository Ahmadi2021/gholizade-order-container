<?php

namespace App\Rules;

use App\Models\Discount;
use Illuminate\Contracts\Validation\Rule;

class CheckValueBetweenRule implements Rule
{
    private bool $type;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($type)
    {
        $this->type = $type;
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param string $attribute
     * @param mixed $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        return $this->type
            ? ($value <= 100 && $value > 0)
            : ($value > 0);

    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public
    function message()
    {
        return ' مقدار وارد شده برای ' . $this->type ? " تخفیف درصدی " : " تخفیف ثابت " . 'مناسب نیست';
    }
}
