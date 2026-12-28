<?php

namespace App\Console\Commands;

use App\Services\PaymentService;
use Illuminate\Console\Command;

class ExpireUnpaidOrders extends Command
{
    protected $signature = 'orders:expire-unpaid';

    protected $description = 'Cancel online orders that were not paid in time and put their stock back';

    public function handle(PaymentService $payments): int
    {
        $this->info("Expired: {$payments->expireUnpaid()}");

        return self::SUCCESS;
    }
}
