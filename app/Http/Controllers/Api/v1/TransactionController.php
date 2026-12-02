<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Transaction\TransactionResoruce;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TransactionController extends Controller
{
    public function fetchUserTransactions(Request $request): AnonymousResourceCollection
    {
        $transactions = Transaction::query()->where('user_id', $request->user_id)->latest()->get();
        return TransactionResoruce::collection($transactions);
    }

    public function getSumUserTransactionsAmount(Request $request): \Illuminate\Http\JsonResponse
    {
        $transactions = Transaction::query()->whereUser($request->user_id)->completed()->sum('price');
        return response()->json(['data' => ['sum' => $transactions]]);
    }
}
