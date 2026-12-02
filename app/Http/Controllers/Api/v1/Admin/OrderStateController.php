<?php

namespace App\Http\Controllers\Api\v1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderStateRequest;
use App\Http\Resources\OrderStateCollection;
use App\Models\OrderState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class OrderStateController extends Controller
{
    public function index(Request $request)
    {
        $states = OrderState::query();
        if ($request->has('filters')) {
            foreach ($request->filters as $column => $filter) {
                if (is_array($filter) and count($filter)) {
                    $states = $states->whereIn($column, $filter);
                }
            }
        }
        if ($request->has('order')) {
            $order = $request->order == 'ascend' ? 'asc' : 'desc';
            $states = $states->orderBy($request->input('columnKey'), $order);
        }

        $states = $states->paginate($request->input('pagination.pageSize'));
        return new OrderStateCollection($states);
    }

    public function store(OrderStateRequest $request)
    {
        $orderState = new OrderState();
        $orderState->title = $request->title;
        $orderState->ready = $request->type === 'ready';
        $orderState->in_progress = $request->type === 'in_progress';
        $orderState->save();

        return Response::json(['status' => 'success']);
    }

    public function update(OrderStateRequest $request)
    {
        $orderState = OrderState::query()->find($request->order_state_id);
        $orderState->title = $request->title;
        $orderState->ready = $request->type === 'ready';
        $orderState->in_progress = $request->type === 'in_progress';
        $orderState->save();

        return Response::json(['status' => 'success']);
    }
}
