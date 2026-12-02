<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BankResource;
use App\Models\Bank;
use Illuminate\Http\Request;

class BankController extends Controller
{
    public function getActiveBanks(Request $request){
        
        $banks=Bank::query()->active();
        if($request->has('moneybag') and $request->moneybag==0)
            $banks->where('name','<>','MONEY BAG');
        $banks=$banks->get();
        return BankResource::collection($banks);
    }
}
