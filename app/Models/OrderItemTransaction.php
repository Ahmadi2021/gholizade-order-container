<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class OrderItemTransaction extends Pivot
{
    protected $table = "order_item_transaction";

}
