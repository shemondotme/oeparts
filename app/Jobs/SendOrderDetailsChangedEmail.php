<?php

namespace App\Jobs;

use App\Mail\OrderDetailsChanged;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendOrderDetailsChangedEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 180, 600];

    public function __construct(public readonly Order $order)
    {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $to = $this->order->recipientEmail();

        if (empty($to)) {
            Log::warning('Skipped order-details-changed email: no recipient address', ['order_id' => $this->order->id]);

            return;
        }

        Mail::to($to)->send(new OrderDetailsChanged($this->order, $this->order->mailLocale()));
    }
}
