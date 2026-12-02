<?php

namespace App\Services;

use App\Traits\ProductTrait;
use Illuminate\Support\Facades\Http;
use App\Models\Bank;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class Saman
{
    use ProductTrait;

    private $takeTokenUrl = "https://sep.shaparak.ir/onlinepg/onlinepg";
    private $price;
    private $user;
    private $type;
    private $config;
    private $factorId;

    public function __construct($user, $type = "moneybag", $factorId = null)
    {
        $this->user = $this->getUserDetail($user)['data'];
        $this->getConfig();
        $this->type = $type;
        if ($factorId)
            $this->factorId = $factorId;
        else
            $this->factorId = Str::uuid();
    }

    public function setPrice($price)
    {
        $this->price = $price;
    }

    public function getUserDetail($user)
    {
        $userDetailRequest = Http::acceptJson()->baseUrl(config('services.UserContainer.domain'))->post('fetchUserInOrderDetail', ['user_id' => $user]);
        if ($userDetailRequest->successful())
            return $userDetailRequest->json();
        return null;
    }

    public function getConfig(): void
    {
        $bankObject = Bank::query()->where('name', 'SAMAN')->first();
        $this->config = (array)json_decode($bankObject->config);
        Log::info($this->config);
    }

    public function getToken()
    {
        $getTokenRequest = Http::acceptJson()->post($this->takeTokenUrl, [
            "action" => "token",
            "TerminalId" => $this->config['terminal_id'],
            "Amount" => $this->price,
            "ResNum" => $this->factorId,
            "RedirectUrl" => $this->getRedirectUrl(type: $this->type),
            "CellNumber" => $this->user['phone']
        ]);
        return $getTokenRequest->json();
    }

    public function sendRequest(): array
    {
        $getTokenRequest = $this->getToken();
        Log::info($getTokenRequest);
        if ($getTokenRequest['status'] != 1) {
            Log::info($getTokenRequest['errorDesc']);
            return [
                'status' => 'error',
                'message' => $getTokenRequest['errorDesc']
            ];
        }
        return ['address' => 'https://sep.shaparak.ir/OnlinePG/SendToken?token=' . $getTokenRequest['token'], 'status' => 'success'];
    }


    public function verifyPayment(array $gatewayResponse)
    {
        if ($gatewayResponse['Status'] == 2) {
            $verifyTransactionRequest = Http::post('https://sep.shaparak.ir/verifyTxnRandomSessionkey/ipg/VerifyTransaction', [
                "RefNum" => $gatewayResponse['RefNum'],
                "TerminalNumber" => $this->config['terminal_id']
            ]);

            if ($verifyTransactionRequest->json()['Success']) {
                return [
                    'status' => 'success',
                    'ref_id' => $verifyTransactionRequest->json()['TransactionDetail']['RefNum'],
                    'message' => 'پرداخت با موفقیت انجام شد'
                ];
            }
            return [
                'status' => 'error',
                'message' => $this->getErrorMessage($verifyTransactionRequest->json()['ResultCode'])
            ];


        } else {
            return [
                'status' => 'error',
                'message' => $this->getErrorMessage($gatewayResponse['Status'])
            ];
        }



    }

    private function getErrorMessage($code): string
    {
        $code = (string)($code);
        return match ($code) {
            "-106" => "آدرس آی پی درخواستی غیر مجاز می باشد",
            "-105" => "ترمینال ارسالی در سیستم موجود نمی باشد",
            "-104" => "ترمینال ارسالی غیرفعال می باشد",
            "-6" => "بیش از نیم ساعت از زمان اجرای تراکنش گذشته است.",
            "-2" => "تراکنش یافت نشد",
            "0" => "موفق",
            "1" => "کاربر انصراف داده است",
            "2" => "درخواست تکراری می باشد.",
            "3" => "پرداخت انجام نشد.",
            "4" => "کاربر در بازه زمانی تعیین شده پاسخی ارسال نکرده است.",
            "5" => "پارامترهای ارسالی نامعتبر است.",
            "8" => "آدرس سرور پذیرنده نامعتبر است (در پرداخت های بر پایه توکن)",
            "10" => "توکن ارسال شده یافت نشد.",
            "11" => "با این شماره ترمینال فقط تراکنش های توکنی قابل پرداخت هستند.",
            "12" => "شماره ترمینال ارسال شده یافت نشد.",
            default => "",
        };
    }
}
