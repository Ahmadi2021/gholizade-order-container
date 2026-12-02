<?php

namespace App\Http\Controllers\Api\v1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\BankCollection;
use App\Http\Resources\BankDetailResource;
use App\Models\Bank;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class BankController extends Controller
{
    public function detail(Request $request): BankDetailResource
    {
        $bank = Bank::query()->find($request->bank_id);
        return new BankDetailResource($bank);
    }

    public function detailByName(Request $request): BankDetailResource
    {
        $bank = Bank::query()->where('name', $request->name)->first();
        return new BankDetailResource($bank);
    }

    public function update(Request $request)
    {
        $bank = Bank::query()->find($request->bank_id);
        $bank->config = $request->config;
        $bank->status = $request->status;
        if ($request->has('picture') and $request->picture)
            $bank->logo = $request->picture;
        $bank->save();
        return Response::json(['status' => 'success']);
    }

    public function index(Request $request): JsonResponse
    {
        $banks = Bank::query();
        if ($request->has('filters')) {
            foreach ($request->filters as $column => $filter) {
                if (is_array($filter) and count($filter)) {
                    $banks = $banks->whereIn($column, $filter);
                }
            }
        }
        if ($request->has('order')) {
            $order = $request->order == 'ascend' ? 'asc' : 'desc';
            $banks = $banks->orderBy($request->input('columnKey'), $order);
        }
        $banks = new BankCollection($banks->paginate($request->input('pagination.pageSize')));
        return Response::json(['data' => $banks]);
    }


}
