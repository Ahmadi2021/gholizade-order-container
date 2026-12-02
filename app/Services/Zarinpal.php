<?php

namespace App\Services;

use App\Models\Bank;
use App\Traits\ProductTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Zarinpal
{
    use ProductTrait;

    private $config;
    private int $price;
    private $user;
    private $type;
    private $factorId;

    public function __construct($user, $type = "moneybag", $factorId = null)
    {
        $this->user = $this->getUserDetail($user)['data'];
        $this->getConfig();
        $this->type = $type;
        $this->factorId = $factorId;
    }

    public function setPrice(int $price): void
    {
        $this->price = $price;
    }

    public function getPrice(): int
    {
        return $this->price;
    }

    public function getConfig(): void
    {
        $bankObject = Bank::query()->where('name', 'ZARINPAL')->first();
        $this->config = (array)json_decode($bankObject->config);
    }

    private function getGatewayData(): array
    {
//        if ($this->type == 'moneybag')
        return [
            "merchant_id" => $this->config['merchant-id'],
            "amount" => $this->getPrice(),
            "callback_url" => $this->getRedirectUrl(type: $this->type),
            "description" => ($this->type == 'moneybag') ? "افزایش کیف پول" : ("پرداخت سفارش " . $this->factorId),
            "metadata" => ["email" => $this->user['email'], "mobile" => $this->user['phone']],
        ];
//        return [
//            "merchant_id" => $this->config['merchant-id'],
//            "amount" => $this->getPrice(),
//            "callback_url" => env('APP_URL') . '/verifyOrderPayment',
//            "description" => "پرداخت سفارش " . $this->factorId,
//            "metadata" => ["email" => $this->user['email'], "mobile" => $this->user['phone']],
//        ];
    }

    public function sendRequest()
    {

        $jsonData = json_encode($this->getGatewayData());
        $ch = curl_init('https://api.zarinpal.com/pg/v4/payment/request.json');
        curl_setopt($ch, CURLOPT_USERAGENT, 'ZarinPal Rest Api v1');
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/json',
            'Content-Length: ' . strlen($jsonData)
        ));

        $result = curl_exec($ch);
        $err = curl_error($ch);
        $result = json_decode($result, true, JSON_PRETTY_PRINT);
        curl_close($ch);


        if ($err) {
            return [
                'status' => 'error',
                'message' => "cURL Error #:" . $err
            ];
        } else {
            if (empty($result['errors'])) {
                if ($result['data']['code'] == 100) {
                    return ['address' => 'https://www.zarinpal.com/pg/StartPay/' . $result['data']["authority"], 'status' => 'success'];
                }
            } else {
                return [
                    'status' => 'error',
                    'message' => $result['errors']['message']
                ];
            }
        }
    }

    public function getUserDetail($user)
    {
        $userDetailRequest = Http::baseUrl(config('services.UserContainer.domain'))->post('fetchUserInOrderDetail', ['user_id' => $user]);
        if ($userDetailRequest->successful())
            return $userDetailRequest->json();
        return null;
    }

    public function verifyPayment(array $gatewayResponse)
    {
        $Authority = $gatewayResponse["Authority"];
        $data = array("merchant_id" => $this->config['merchant-id'], "authority" => $Authority, "amount" => $gatewayResponse["amount"]);
        $jsonData = json_encode($data);
        $ch = curl_init('https://api.zarinpal.com/pg/v4/payment/verify.json');
        curl_setopt($ch, CURLOPT_USERAGENT, 'ZarinPal Rest Api v4');
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/json',
            'Content-Length: ' . strlen($jsonData)
        ));

        $result = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        $result = json_decode($result, true);
        if ($err) {
            return [
                'status' => 'error',
                'message' => "cURL Error #:" . $err
            ];
        } else {
            if (isset($result['data']['code']) and $result['data']['code'] == 100) {
                return [
                    'status' => 'success',
                    'ref_id' => $result['data']['ref_id'],
                    'message' => 'پرداخت با موفقیت انجام شد'
                ];
            } elseif (isset($result['data']['code']) and $result['data']['code'] == 101) {
                return [
                    'status' => 'error',
                    'message' => $this->getErrorMessage($result['data']['code'])
                ];
            } else {
                return [
                    'status' => 'error',
                    'message' => $this->getErrorMessage($result['errors']['code'])
                ];
            }
        }
    }

    private function getErrorMessage($code): string
    {
        $code = (string)($code);
        return match ($code) {
            "-9" => "خطای اعتبار سنجی",
            "-10" => "ای پی و يا مرچنت كد پذيرنده صحيح نيست",
            "-11" => "مرچنت کد فعال نیست لطفا با تیم پشتیبانی ما تماس بگیرید",
            "-12" => "تلاش بیش از حد در یک بازه زمانی کوتاه.",
            "-15" => "ترمینال شما به حالت تعلیق در آمده با تیم پشتیبانی تماس بگیرید",
            "-16" => "سطح تاييد پذيرنده پايين تر از سطح نقره اي است.",
            "-30" => "اجازه دسترسی به تسویه اشتراکی شناور ندارید",
            "-31" => "حساب بانکی تسویه را به پنل اضافه کنید مقادیر وارد شده واسه تسهیم درست نیست",
            "-32" => "",
            "-33" => "درصد های وارد شده درست نیست",
            "-34" => "مبلغ از کل تراکنش بیشتر است",
            "-35" => "تعداد افراد دریافت کننده تسهیم بیش از حد مجاز است",
            "-50" => "مبلغ پرداخت شده با مقدار مبلغ در وریفای متفاوت است",
            "-51" => "پرداخت ناموفق",
            "-52" => "خطای غیر منتظره با پشتیبانی تماس بگیرید",
            "-53" => "اتوریتی برای این مرچنت کد نیست",
            "-54" => "اتوریتی نامعتبر است",
            "101" => "تراکنش وریفای شده",
            default => "",
        };
    }
}
