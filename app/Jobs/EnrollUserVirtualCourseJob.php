<?php

namespace App\Jobs;

use App\Models\OrderItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class EnrollUserVirtualCourseJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private int $userID;
    private int $itemID;
    private int|null $operator;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(int $itemID, int $userID, private OrderItem $orderItem, ?int $operator = null)
    {
        $this->itemID = $itemID;
        $this->userID = $userID;
        $this->operator = $operator;
    }
    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        //
    }
}
