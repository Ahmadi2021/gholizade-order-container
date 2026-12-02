<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Transaction;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Command\Command as SymfonyCommand;

class UpdateUserIdCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user-id:update';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update user-id in order, order-item and transactions';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        try {
            $orderItems = OrderItem::all();
            $bar = $this->output->createProgressBar($orderItems->count());
            $bar->start();
            DB::beginTransaction();
            if ($orderItems->isNotEmpty()) {
                foreach ($orderItems as $orderItem) {
                    $bar->advance();
                    $bar->display();
                    $oldUserId = $orderItem->user_id;
                    $response = Http::acceptJson()->baseUrl(config('services.UserContainer.domainV2'))->post('/getSimilarUsers', ['id' => $orderItem->user_id]);
                    if (!$response->successful()) {
                        Log::error('get-similar-users:', $response->json());
                        continue;
                    }
                    $newUserId = $response->json()['data']['id'];
                    $orderItem->user_id = $newUserId;
                    $orderItem->save();
                    $orders = Order::query()->where("user_id", $oldUserId)->get();
                    $orders->each(function ($order) use ($newUserId) {
                        $order->user_id = $newUserId;
                        $order->save();
                    });
                    $transactions = Transaction::query()->where("user_id", $oldUserId)->get();
                    $transactions->each(function ($transaction) use ($newUserId) {
                        $transaction->user_id = $newUserId;
                        $transaction->save();
                    });

                }
            }
            DB::commit();
            $bar->finish();
            $this->output->success("done");
            return SymfonyCommand::SUCCESS;
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("delete-user-command" . PHP_EOL . "Line:" . $e->getLine() . PHP_EOL . "Message:" . $e->getMessage() . PHP_EOL . "Code:" . $e->getCode() . PHP_EOL . "File:" . $e->getFile());
            return SymfonyCommand::FAILURE;
        }
    }
}
