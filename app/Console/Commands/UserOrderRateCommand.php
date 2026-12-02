<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRate;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class UserOrderRateCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'command:userOrderRate';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'classify users using their amount of orders';

    /**
     * Execute the console command.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function handle()
    {
        try {
            $getUserIds = Order::query()
                ->where('verified', 1)
                ->where('total_price', '>', 0)
                ->groupBy('user_id')
                ->pluck('user_id');
            $rates = OrderRate::query()
                ->orderBy('order_count')
                ->get();
            $chunkUserIds = $getUserIds->chunk(100);
            foreach ($chunkUserIds as $userIds) {
                $userRateIds = [];
                foreach ($userIds as $userId) {
                    $totalScore = OrderItem::query()
                        ->where('user_id', $userId)
                        ->where('verified', 1)
                    //    ->where('price', '>', 0)
                        ->get()
                        ->sum(fn($orderItem) => $orderItem->post->score ?? 0);
                    $this->info($userId .'-'.$totalScore);

                    $rateId = null;
                    foreach($rates as $rate) {
                        if ($totalScore == $rate->order_count) {
                            $rateId = $rate->id;
                            break;
                        } else if ($totalScore < $rate->order_count) {
                            break;
                        }
                        $rateId = $rate->id;
                    }
                    $userRateIds[] =
                        [
                            'user_id' => $userId,
                            'order_rate_id' => $rateId,
                        ];
                }
                $this->storeUserRateIds($userRateIds);
            }
        }catch (Exception $exception){
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getFile());
            return response()->json(data: ['status' => 'error', 'message' => 'بروز خطا در طبقه بندی مشتری'], status: 422);
        }
      //  return Command::SUCCESS;
    }

    public function storeUserRateIds($userRateIds)
    {
        $response = Http::acceptJson()
            ->baseUrl(config('services.UserContainer.domainV2'))
            ->post('/rate/edit/users' ,['userRateIds' => $userRateIds]);
        if(!$response->successful())
            return false;
        return $response->json();
    }
}
