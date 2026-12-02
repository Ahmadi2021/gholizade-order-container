<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Jobs\IncreaseMoneybagJob;
use App\Models\Bank;
use App\Services\Mellat;
use App\Services\Saman;
use App\Services\Zarinpal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;

class MoneybagController extends Controller
{
    public function increase(Request $request)
    {
        $bank = Bank::find($request->gateway);
        $price = str_replace(",", "", $request->price);
        if ($bank->name == 'ZARINPAL') {
            $zarinpal = new Zarinpal($request->user_id);
            $zarinpal->setPrice($price * 10);
            $responseOfGateway = $zarinpal->sendRequest();
            if ($responseOfGateway['status'] == 'success') {
                return Response::json(['status' => 'success', 'url' => $responseOfGateway['address']]);
            } else {
                return Response::json(['status' => 'error', 'message' => $responseOfGateway['message']], 503);
            }
        }

        if ($bank->name == 'SAMAN') {
            $saman = new Saman($request->user_id);
            $saman->setPrice($price * 10);
            $responseOfGateway = $saman->sendRequest();
            if ($responseOfGateway['status'] == 'success') {
                return Response::json(['status' => 'success', 'url' => $responseOfGateway['address']]);
            } else {
                return Response::json(['status' => 'error', 'message' => $responseOfGateway['message']], 503);
            }
        }
        if ($bank->name == 'MELLAT') {
            $mellat = new Mellat($request->user_id);
            $mellat->setPrice($price * 10);
            $responseOfGateway = $mellat->sendRequest();
            if ($responseOfGateway['status'] == 'success') {
                return Response::json(['status' => 'success', 'url' => $responseOfGateway['address'], "factor_id" => $mellat->getFactorId()]);
            } else {
                return Response::json(['status' => 'error', 'message' => $responseOfGateway['message']], 503);
            }
        }
    }

    public function verifyPayment(Request $request)
    {
        Log::info("bank:" . $request->gateway);
        $bank = Bank::find($request->gateway);
        if ($bank->name == 'ZARINPAL') {
            $zarinpal = new Zarinpal($request->user_id);
            $result = $zarinpal->verifyPayment(['Authority' => $request->Authority, 'amount' => $request->amount]);
            if ($result['status'] == 'success')
                dispatch(new IncreaseMoneybagJob($request->user_id, $request->amount, $result['status'], $result['ref_id']));
            else
                dispatch(new IncreaseMoneybagJob($request->user_id, $request->amount, $result['status']));
            return Response::json($result);
        }

        if ($bank->name == 'SAMAN') {
            $zarinpal = new Saman($request->user_id);
            $result = $zarinpal->verifyPayment(['amount' => $request->amount * 10, 'Status' => $request->Status, 'RefNum' => $request->RefNum]);
            if ($result['status'] == 'success')
                dispatch(new IncreaseMoneybagJob($request->user_id, $request->amount, $result['status'], $result['ref_id']));
            else
                dispatch(new IncreaseMoneybagJob($request->user_id, $request->amount, $result['status']));
            return Response::json($result);
        }

        if ($bank->name == 'MELLAT') {
            Log::info($request->all());
            $mellat = new Mellat($request->user_id);
            $fields = ["orderId" => $request->order_id, 'SaleReferenceId' => $request->SaleReferenceId, 'refId' => $request->RefId];
            $result = $mellat->verifyPayment($fields);
            Log::info($result);
            if ($result['status'] == 'success')
                dispatch(new IncreaseMoneybagJob($request->user_id, $request->amount, $result['status'], $result['ref_id']));
            else
                dispatch(new IncreaseMoneybagJob($request->user_id, $request->amount, $result['status']));
            return Response::json($result);
        }
    }
}
