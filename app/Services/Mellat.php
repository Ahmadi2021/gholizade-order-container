<?php

namespace App\Services;

use App\Models\Bank;
use App\Models\Transaction;
use App\Traits\ProductTrait;
use DateTime;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class Mellat
{
    use ProductTrait;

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
            $this->factorId = rand(10000000, 99999999);
    }

    public function setPrice($price)
    {
        $this->price = $price;
    }

    public function getFactorId()
    {
        return $this->factorId;
    }

    /**
     * @throws \SoapFault
     */
    public function getRefId()
    {
        $dateTime = new DateTime();
        $fields = array(
            'terminalId' => $this->config['terminalId'],
            'userName' => $this->config['username'],
            'userPassword' => $this->config['password'],
            'orderId' => $this->factorId,
            'amount' => $this->price,
            'localDate' => $dateTime->format('Ymd'),
            'localTime' => $dateTime->format('His'),
            'additionalData' => '',
            'callBackUrl' => $this->getRedirectUrl(type: $this->type),
            'payerId' => 0,
        );
        try {
            $soap = new \SoapClient("https://bpm.shaparak.ir/pgwchannel/services/pgw?wsdl");
            $response = $soap->bpPayRequest($fields);
        } catch (\SoapFault $e) {
            Log::error('SoapFault:' . $e->getMessage());
            throw $e;
        }
        $response = explode(',', $response->return);

        if ($response[0] != '0') {

            Log::error($response[0] . ":" . $this->getErrorMessage($response[0]));
            return ['status' => $response[0], "errorDesc" => $this->getErrorMessage($response[0])];
        }
        return ['status' => $response[0], 'token' => $response[1]];
    }


    public function sendRequest(): array
    {
        $getTokenRequest = $this->getRefId();
        if ($getTokenRequest['status'] != "0") {
            return [
                'status' => 'error',
                'message' => $getTokenRequest['errorDesc']
            ];
        }
        return ['address' => env('APP_URL') . '/goToMellat?token=' . $getTokenRequest['token'], 'status' => 'success'];
    }

    public function verifyPayment(array $gatewayResponse)
    {
        Log::info("message:", $gatewayResponse);
        $fields = array(
            'terminalId' => $this->config['terminalId'],
            'userName' => $this->config['username'],
            'userPassword' => $this->config['password'],
            'orderId' => $gatewayResponse['orderId'],
            'saleOrderId' => $gatewayResponse['orderId'],
            'saleReferenceId' => $gatewayResponse['SaleReferenceId']
        );
        Log::info('fields:', $fields);
        try {
            $soap = new \SoapClient("https://bpm.shaparak.ir/pgwchannel/services/pgw?wsdl");
            $response = $soap->bpVerifyRequest($fields);

        } catch (\SoapFault $e) {
            Log::error('SoapFault:' . $e->getMessage());
            return [
                'status' => 'error',
                'message' => "خطا!"
            ];
        }

        if ($response->return != '0') {
            Log::error($response->return . $this->getErrorMessage($response->return));
            return [
                'status' => 'error',
                'message' => $this->getErrorMessage($response->return)
            ];
        }
        return [
            'status' => 'success',
            'ref_id' => $gatewayResponse["refId"],
            'message' => 'پرداخت با موفقیت انجام شد'
        ];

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
        $bankObject = Bank::query()->where('name', 'MELLAT')->first();
        $this->config = (array)json_decode($bankObject->config);
    }


    public function getErrorMessage($code): string
    {
        return match ($code) {
            "11" => 'شماره کارت نامعتبر است',
            "12" => 'موجودی کافی نیست',
            "13" => 'رمز نادرست است',
            "14" => 'تعداد دفعات وارد کردن رمز بیش از حد مجاز است',
            "15" => 'کارت نامعتبر است',
            "16" => 'دفعات برداشت وجه بیش از حد مجاز است',
            "17" => 'کاربر از انجام تراکنش منصرف شده است',
            "18" => 'تاریخ انقضای کارت گذشته است',
            "19" => 'مبلغ برداشت وجه بیش از حد مجاز است',
            "111" => 'صادر کننده کارت نامعتبر است',
            "112" => 'خطای سوییچ صادر کننده کارت',
            "113" => 'پاسخی از صادر کننده کارت دریافت نشد',
            "114" => 'دارنده این کارت مجاز به انجام این تراکنش نیست',
            "21" => 'پذیرنده نامعتبر است',
            "23" => 'خطای امنیتی رخ داده است',
            "24" => 'اطلاعات کاربری پذیرنده نامعتبر است',
            "25" => 'مبلغ نامعتبر است',
            "31" => 'پاسخ نامعتبر است',
            "32" => 'فرمت اطلاعات وارد شده صحیح نمی‌باشد',
            "33" => 'حساب نامعتبر است',
            "34" => 'خطای سیستمی',
            "35" => 'تاریخ نامعتبر است',
            "41" => 'شماره درخواست تکراری است',
            "42" => 'تراکنش Sale یافت نشد',
            "43" => 'قبلا درخواست Verfiy داده شده است',
            "44" => 'درخواست Verfiy یافت نشد',
            "45" => 'تراکنش Settle شده است',
            "46" => 'تراکنش Settle نشده است',
            "47" => 'تراکنش Settle یافت نشد',
            "48" => 'تراکنش Reverse شده است',
            "49" => 'تراکنش Refund یافت نشد.',
            "412" => 'شناسه قبض نادرست است',
            "413" => 'شناسه پرداخت نادرست است',
            "414" => 'سازمان صادر کننده قبض نامعتبر است',
            "415" => 'زمان جلسه کاری به پایان رسیده است',
            "416" => 'خطا در ثبت اطلاعات',
            "417" => 'شناسه پرداخت کننده نامعتبر است',
            "418" => 'اشکال در تعریف اطلاعات مشتری',
            "419" => 'تعداد دفعات ورود اطلاعات از حد مجاز گذشته است',
            "421" => 'IP نامعتبر است',
            "51" => 'تراکنش تکراری است',
            "54" => 'تراکنش مرجع موجود نیست',
            "55" => 'تراکنش نامعتبر است',
            "61" => 'خطا در واریز'
        };
    }

}
