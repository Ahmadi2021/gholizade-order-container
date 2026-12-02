<?php

namespace App\Http\Controllers\Api\V2\Admin\Transaction;

use App\Http\Controllers\Controller;
use App\Http\Resources\Transaction\CustomersResource;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SaleController extends Controller
{

    public function getCustomers($operatorId)
    {
       $userIds =  Transaction::query()
       ->where('by_user',$operatorId)
       ->pluck('user_id');
       if($userIds->isEmpty())
           return response()->json(['status'=> 'error','message'=>'کاربر دریافت نشد']);
       $customers = [];
       foreach ($userIds as $userId){
           $customers[]  = $this->getUsersInfo($userId);
       }
       return CustomersResource::collection($customers);
    }

    public function getUsersInfo($userId)
    {
        $response = Http::acceptJson()
            ->baseUrl(config('services.UserContainer.domain'))
            ->post('fetchUserInOrderDetail',['user_id'=>$userId]);
        if(!$response->successful()){
            Log::error('user-not-found');
            return [];
        }
        return $response->json('data');
    }

}
