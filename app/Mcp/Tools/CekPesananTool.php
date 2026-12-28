<?php

namespace App\Mcp\Tools;

use App\Models\Order;
use App\Models\OrderAddon;
use App\Models\OrderItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('cek-pesanan')]
#[Title('Cek status pesanan')]
#[Description('Menampilkan status pembayaran, isi, dan pengiriman satu pesanan dari kode pesanannya, misalnya JLTX-20261228-AB12C. Tidak menampilkan nama, kontak, alamat, atau nomor BIB peserta.')]
#[IsReadOnly]
class CekPesananTool extends EventTool
{
    public function handle(Request $request): ResponseFactory
    {
        $code = $request->validate(['kode' => ['required', 'string', 'max:50']])['kode'];

        $order = Order::query()
            ->with(['event', 'items.category', 'addons', 'shippingAddress'])
            ->withCount(['participants', 'participants as participants_with_bib_count' => fn ($query) => $query->whereNotNull('bib_number')->where('bib_number', '!=', '')])
            ->where('order_code', strtoupper(trim($code)))
            ->first() ?? $this->fail('kode', 'Pesanan dengan kode itu tidak ditemukan. Periksa lagi kodenya.');

        return Response::structured([
            'kode' => $order->order_code,
            'event' => $order->event?->title,
            'status' => $order->status,
            'keterangan' => $order->isPending() && $order->isExpired() ? 'Batas waktu bayar sudah lewat' : $order->status_label,
            'dibuat' => $order->created_at?->format('Y-m-d H:i'),
            'batas_bayar' => $order->isPending() ? $order->expired_at?->format('Y-m-d H:i') : null,
            'dibayar' => $order->paid_at?->format('Y-m-d H:i'),
            'metode_bayar' => $order->tripay_payment_method,
            'total' => (float) $order->grand_total,
            'ongkir' => (float) $order->shipping_cost,
            'tiket' => $order->items->map(fn (OrderItem $item): array => ['kategori' => $item->category?->name, 'jumlah' => $item->quantity])->all(),
            'addon' => $order->addons->map(fn (OrderAddon $addon): array => ['nama' => $addon->addon_name, 'jumlah' => $addon->quantity])->all(),
            'jumlah_peserta' => $order->participants_count,
            'bib_terbit' => $order->participants_with_bib_count,
            'pengiriman' => $order->shippingAddress === null ? null : [
                'kurir' => $order->shippingAddress->courier_name,
                'status' => $order->shippingAddress->shipping_status,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['kode' => $schema->string()->description('Kode pesanan lengkap.')->required()];
    }
}
