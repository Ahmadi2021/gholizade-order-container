<?php

namespace App\Http\Controllers\Api\V2\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\Source\SourceUpdateRequest;
use App\Http\Requests\Transaction\Source\StoreRequest;
use App\Http\Resources\Transaction\Source\SourceResource;
use App\Models\Transaction;
use App\Models\TransactionSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Exception;

class TransactionSourceController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function index()
    {
        $transactionSources = TransactionSource::query()
            ->get();
        return SourceResource::collection($transactionSources);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @return Response
     */
    public function store(StoreRequest $request): JsonResponse
    {
        try {
            $transactionRes = new TransactionSource();
            $transactionRes->title = $request->title;
            $transactionRes->save();
            return response()->json(['status' => 'success', 'message' => 'منبع تراکنش موفقانه ذخیره شد'], 201);
        } catch (Exception $e) {
            Log::error(
                message: 'transactionSource store' .
                'Line:' . $e->getLine() . PHP_EOL .
                "Message:" . $e->getMessage() . PHP_EOL .
                "Code:" . $e->getCode() . PHP_EOL .
                "File:" . $e->getFile()
            );
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در ذخیره منبع تراکنش کاربران"], status: 422);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param \App\Models\TransactionSource $transactionSource
     * @return Response
     */
    public function show(TransactionSource $transactionSource)
    {
        return SourceResource::make($transactionSource);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Models\TransactionSource $transactionSource
     * @return Response
     */
    public function update(SourceUpdateRequest $request, TransactionSource $transactionSource)
    {
        try{
            $transactionSource->title = $request->title ?? $transactionSource->title;
            $transactionSource->save();
            return response()->json(['status' => 'succes', 'message' => 'مبدا سر نخ با موفقیت بروز رسانی شد  ']);
        } catch (Exception $e){
            Log::error(
                message: 'transactionSource Update' .
                'Line:' . $e->getLine() . PHP_EOL .
                "Message:" . $e->getMessage() . PHP_EOL .
                "Code:" . $e->getCode() . PHP_EOL .
                "File:" . $e->getFile()
            );
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در بروز رسانی مبدا سر نخ رخ داد "], status: 422);
        }

    }

    /**
     * Remove the specified resource from storage.
     *
     * @param \App\Models\TransactionSource $transactionSource
     * @return Response
     */
    public function destroy(TransactionSource $transactionSource)
    {
        try{
            if ($transactionSource->transactions()->exists())
                return response()->json(['status' => 'error', 'message' => 'این مبدا سر نخ دارای تراکنش میباشد و امکان حذف وجود ندارد'], 422);
            $transactionSource->delete();
            return response()->json(['status' => 'succes', 'message' => 'مبدا سر نخ با موفقیت حذف شد  ']);
        } catch (Exception $e){
            Log::error(
                message: 'transactionSource Delete' .
                'Line:' . $e->getLine() . PHP_EOL .
                "Message:" . $e->getMessage() . PHP_EOL .
                "Code:" . $e->getCode() . PHP_EOL .
                "File:" . $e->getFile()
            );
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در حذف مبدا سر نخ رخ داد "], status: 422);
        }

    }
}
