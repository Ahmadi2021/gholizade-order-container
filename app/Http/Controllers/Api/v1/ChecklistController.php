<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class ChecklistController extends Controller
{
    public function getUserChecklistCount(): JsonResponse
    {
        $checklistCount = OrderItem::query()->checklist()->verified()->count();
        return Response::json([
            'data' => [
                'checklistCount' => $checklistCount
            ]
        ]);
    }
}
