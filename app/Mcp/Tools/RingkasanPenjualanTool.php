<?php

namespace App\Mcp\Tools;

use App\Models\Order;
use App\Models\OrderAddon;
use App\Models\OrderItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('ringkasan-penjualan')]
#[Title('Ringkasan penjualan')]
#[Description('Menampilkan penjualan dari pesanan lunas: jumlah pesanan, uang masuk dan rinciannya, tiket per kategori, add-on, dan penjualan per hari. Bisa untuk satu event atau semua event, dan bisa dibatasi menurut tanggal bayar.')]
#[IsReadOnly]
class RingkasanPenjualanTool extends EventTool
{
    private const DAILY_LIMIT = 31;

    public function handle(Request $request): ResponseFactory
    {
        $event = $request->get('event_id') === null ? null : $this->findEvent($request);

        $period = $request->validate([
            'dari' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'sampai' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);
        $from = isset($period['dari']) ? Carbon::parse($period['dari'])->startOfDay() : null;
        $until = isset($period['sampai']) ? Carbon::parse($period['sampai'])->endOfDay() : null;

        if ($from !== null && $until?->lessThan($from)) {
            $this->fail('sampai', 'Tanggal "sampai" lebih awal daripada "dari".');
        }

        $orders = Order::query()->when($event, fn (Builder $query): Builder => $query->where('event_id', $event->id));
        $paid = $this->within($orders->clone()->where('status', 'paid'), 'paid_at', $from, $until);

        return Response::structured([
            'event' => $event?->title ?? 'Semua event',
            'periode' => ['dari' => $from?->format('Y-m-d'), 'sampai' => $until?->format('Y-m-d')],
            'lunas' => $this->totals($paid),
            'pesanan_dibuat_per_status' => $this->within($orders->clone(), 'created_at', $from, $until)
                ->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')
                ->map(fn (mixed $total): int => (int) $total)->all(),
            'tiket_per_kategori' => $this->tickets($paid),
            'addon' => $this->addons($paid),
            'per_event' => $event === null ? $this->perEvent($paid) : null,
            'per_hari' => $this->perDay($paid),
            'catatan' => [
                'Uang masuk dihitung dari pesanan lunas menurut tanggal bayar, termasuk ongkir, dan belum dikurangi potongan Tripay.',
                'pesanan_dibuat_per_status dihitung menurut tanggal pesanan dibuat dan status sekarang.',
                'per_hari paling banyak memuat '.self::DAILY_LIMIT.' hari terakhir yang ada penjualannya.',
            ],
        ]);
    }

    /**
     * @param  Builder<Order>  $orders
     * @return Builder<Order>
     */
    private function within(Builder $orders, string $column, ?Carbon $from, ?Carbon $until): Builder
    {
        return $orders
            ->when($from, fn (Builder $query): Builder => $query->where($column, '>=', $from))
            ->when($until, fn (Builder $query): Builder => $query->where($column, '<=', $until));
    }

    /**
     * @param  Builder<Order>  $paid
     * @return array<string, int|float>
     */
    private function totals(Builder $paid): array
    {
        $row = $paid->clone()->toBase()->selectRaw('count(*) as orders, sum(grand_total) as total, sum(addons_total) as addons, sum(jersey_surcharges_total) as surcharges, sum(shipping_cost) as shipping, sum(discount_amount) as discounts')->first();

        return [
            'jumlah_pesanan' => (int) $row->orders,
            'uang_masuk' => (float) $row->total,
            'dari_tiket' => (float) $this->paidItems($paid)->sum('total_price'),
            'dari_addon' => (float) $row->addons,
            'dari_biaya_tambahan_jersey' => (float) $row->surcharges,
            'ongkir' => (float) $row->shipping,
            'diskon' => (float) $row->discounts,
        ];
    }

    /**
     * @param  Builder<Order>  $paid
     * @return Builder<OrderItem>
     */
    private function paidItems(Builder $paid): Builder
    {
        return OrderItem::query()->whereIn('order_id', $paid->clone()->select('id'));
    }

    /**
     * @param  Builder<Order>  $paid
     * @return list<array<string, int|float|string|null>>
     */
    private function tickets(Builder $paid): array
    {
        return $this->paidItems($paid)
            ->with('category.event')
            ->selectRaw('event_category_id, sum(quantity) as tickets, sum(total_price) as revenue')
            ->groupBy('event_category_id')
            ->orderByDesc('tickets')
            ->get()
            ->map(fn (OrderItem $item): array => [
                'event' => $item->category?->event?->title,
                'kategori' => $item->category?->name,
                'tiket' => (int) $item->tickets,
                'nilai' => (float) $item->revenue,
            ])->all();
    }

    /**
     * @param  Builder<Order>  $paid
     * @return list<array<string, int|float|string>>
     */
    private function addons(Builder $paid): array
    {
        return OrderAddon::query()
            ->whereIn('order_id', $paid->clone()->select('id'))
            ->selectRaw('addon_name, sum(quantity) as sold, sum(total_price) as revenue')
            ->groupBy('addon_name')
            ->orderByDesc('sold')
            ->get()
            ->map(fn (OrderAddon $addon): array => [
                'nama' => $addon->addon_name,
                'jumlah' => (int) $addon->sold,
                'nilai' => (float) $addon->revenue,
            ])->all();
    }

    /**
     * @param  Builder<Order>  $paid
     * @return list<array<string, int|float|string|null>>
     */
    private function perEvent(Builder $paid): array
    {
        return $paid->clone()
            ->with('event')
            ->selectRaw('event_id, count(*) as orders, sum(grand_total) as total')
            ->groupBy('event_id')
            ->orderByDesc('total')
            ->get()
            ->map(fn (Order $order): array => [
                'event_id' => $order->event_id,
                'event' => $order->event?->title,
                'jumlah_pesanan' => (int) $order->orders,
                'uang_masuk' => (float) $order->total,
            ])->all();
    }

    /**
     * @param  Builder<Order>  $paid
     * @return list<array<string, int|float|string>>
     */
    private function perDay(Builder $paid): array
    {
        return $paid->clone()
            ->toBase()
            ->whereNotNull('paid_at')
            ->selectRaw('date(paid_at) as day, count(*) as orders, sum(grand_total) as total')
            ->groupByRaw('date(paid_at)')
            ->orderByDesc('day')
            ->limit(self::DAILY_LIMIT)
            ->get()
            ->reverse()
            ->map(fn (object $row): array => [
                'tanggal' => $row->day,
                'jumlah_pesanan' => (int) $row->orders,
                'uang_masuk' => (float) $row->total,
            ])->values()->all();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event_id' => $schema->integer()->description('Id event. Kosongkan untuk semua event.'),
            'dari' => $schema->string()->description('Tanggal bayar paling awal, format YYYY-MM-DD WIB.'),
            'sampai' => $schema->string()->description('Tanggal bayar paling akhir, format YYYY-MM-DD WIB, ikut dihitung.'),
        ];
    }
}
