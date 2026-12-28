<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderManagementService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReleaseExpiredOrdersCommand extends Command
{
    protected $signature = 'jelatix:release-expired-orders';

    protected $description = 'Batalkan order tertunda yang melebihi batas waktu (hold kuota) dan pulihkan kuota tiket, ukuran jersey, serta add-on';

    public function handle(OrderManagementService $orderManagementService): int
    {
        $expiredOrders = Order::where('status', 'pending')
            ->whereNotNull('expired_at')
            ->where('expired_at', '<', now())
            ->get();

        if ($expiredOrders->isEmpty()) {
            $this->info('Tidak ada order kadaluarsa.');

            return Command::SUCCESS;
        }

        $releasedCount = 0;

        foreach ($expiredOrders as $order) {
            DB::transaction(function () use ($order, $orderManagementService, &$releasedCount) {
                $order = Order::where('id', $order->id)->lockForUpdate()->first();

                if ($order->status !== 'pending') {
                    return;
                }

                $order->update(['status' => 'expired']);

                // Kembalikan kuota kategori, stok ukuran jersey, dan stok add-on ke publik
                $orderManagementService->releaseSlotsAndStock($order);

                $releasedCount++;
            });
        }

        $this->info("Berhasil merilis {$releasedCount} order kadaluarsa.");
        Log::info("Jelatix Cron: Released {$releasedCount} expired orders.");

        return Command::SUCCESS;
    }
}
