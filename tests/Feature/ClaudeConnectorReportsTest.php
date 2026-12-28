<?php

namespace Tests\Feature;

use App\Mcp\Servers\LarivirtualServer;
use App\Mcp\Tools\CekPesananTool;
use App\Mcp\Tools\RekapProduksiTool;
use App\Mcp\Tools\RingkasanPenjualanTool;
use App\Models\Event;
use App\Models\EventAddon;
use App\Models\EventCategory;
use App\Models\JerseySize;
use App\Models\Order;
use App\Models\Organizer;
use App\Services\ProductionPoExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\TestCase;

class ClaudeConnectorReportsTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private EventCategory $fullPackage;

    private EventCategory $medalOnly;

    private JerseySize $sizeM;

    private EventAddon $flask;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-02-10 12:00:00');

        $this->event = $this->createEvent('lari-senja');
        $this->fullPackage = $this->createCategory($this->event, 'Paket Lengkap 5K', 200000);
        $this->medalOnly = $this->createCategory($this->event, 'Medali Only 5K', 100000);
        $this->sizeM = $this->createSize('M');
        $this->flask = EventAddon::create(['event_id' => $this->event->id, 'name' => 'Soft Flask', 'price' => 50000, 'weight_grams' => 100, 'is_unlimited' => true, 'is_active' => true]);
    }

    public function test_sales_summary_counts_only_paid_orders_and_its_parts_add_up(): void
    {
        $order = $this->createOrder('JLTX-A', 'paid', '2027-02-01 23:30', [[$this->fullPackage, $this->sizeM], [$this->medalOnly, null]], flasks: 2);
        $this->createOrder('JLTX-B', 'paid', '2027-02-02 08:00', [[$this->medalOnly, null]]);
        $this->createOrder('JLTX-C', 'pending', null, [[$this->fullPackage, $this->sizeM]], flasks: 5);
        $this->createOrder('JLTX-D', 'refunded', '2027-02-02 09:00', [[$this->fullPackage, $this->sizeM]]);

        $this->assertEquals(420000, $order->grand_total);

        LarivirtualServer::tool(RingkasanPenjualanTool::class, ['event_id' => $this->event->id])
            ->assertOk()
            ->assertStructuredContent(fn (AssertableJson $json) => $json
                ->where('lunas', fn ($totals): bool => collect($totals)->all() == [
                    'jumlah_pesanan' => 2, 'uang_masuk' => 540000, 'dari_tiket' => 400000, 'dari_addon' => 100000,
                    'dari_biaya_tambahan_jersey' => 0, 'ongkir' => 40000, 'diskon' => 0,
                ])
                ->where('pesanan_dibuat_per_status', fn ($statuses): bool => collect($statuses)->all() == ['paid' => 2, 'pending' => 1, 'refunded' => 1])
                ->where('tiket_per_kategori.0.kategori', 'Medali Only 5K')
                ->where('tiket_per_kategori.0.tiket', 2)
                ->where('tiket_per_kategori.1.tiket', 1)
                ->where('addon.0.jumlah', 2)
                ->where('per_hari.0.tanggal', '2027-02-01')
                ->where('per_hari.1.tanggal', '2027-02-02')
                ->etc());
    }

    public function test_sales_summary_period_includes_both_end_dates(): void
    {
        $this->createOrder('JLTX-A', 'paid', '2027-01-31 23:59:59', [[$this->medalOnly, null]]);
        $this->createOrder('JLTX-B', 'paid', '2027-02-01 00:00:00', [[$this->medalOnly, null]]);
        $this->createOrder('JLTX-C', 'paid', '2027-02-02 23:59:59', [[$this->medalOnly, null]]);
        $this->createOrder('JLTX-D', 'paid', '2027-02-03 00:00:00', [[$this->medalOnly, null]]);

        LarivirtualServer::tool(RingkasanPenjualanTool::class, ['dari' => '2027-02-01', 'sampai' => '2027-02-02'])
            ->assertOk()
            ->assertStructuredContent(fn (AssertableJson $json) => $json->where('lunas.jumlah_pesanan', 2)->etc());

        LarivirtualServer::tool(RingkasanPenjualanTool::class, ['dari' => '2027-02-02', 'sampai' => '2027-02-01'])
            ->assertHasErrors(['lebih awal']);
    }

    public function test_sales_summary_separates_events(): void
    {
        $other = $this->createEvent('lari-pagi');
        $category = $this->createCategory($other, 'Medali Only 10K', 300000);
        $this->createOrder('JLTX-A', 'paid', '2027-02-01 10:00', [[$this->medalOnly, null]]);
        $this->createOrder('JLTX-B', 'paid', '2027-02-01 10:00', [[$category, null]], event: $other);

        LarivirtualServer::tool(RingkasanPenjualanTool::class)
            ->assertOk()
            ->assertStructuredContent(fn (AssertableJson $json) => $json
                ->where('lunas.jumlah_pesanan', 2)
                ->where('per_event.0.event_id', $other->id)
                ->where('per_event.1.event_id', $this->event->id)
                ->etc());

        LarivirtualServer::tool(RingkasanPenjualanTool::class, ['event_id' => $this->event->id])
            ->assertStructuredContent(fn (AssertableJson $json) => $json->where('lunas.jumlah_pesanan', 1)->where('per_event', null)->etc());
    }

    public function test_production_recap_matches_the_vendor_po(): void
    {
        $duplicateM = $this->createSize(' m ');
        $sizeS = $this->createSize('S');
        $this->createOrder('JLTX-A', 'paid', '2027-02-01 10:00', [
            [$this->fullPackage, $this->sizeM, 'long'], [$this->fullPackage, $duplicateM], [$this->fullPackage, $sizeS], [$this->fullPackage, null], [$this->medalOnly, null],
        ], flasks: 3);
        $this->createOrder('JLTX-B', 'pending', null, [[$this->fullPackage, $this->sizeM]], flasks: 4);

        $sizes = [
            ['ukuran' => 'S', 'lengan_pendek' => 1, 'lengan_panjang' => 0, 'singlet' => 0, 'jumlah' => 1],
            ['ukuran' => 'M', 'lengan_pendek' => 1, 'lengan_panjang' => 1, 'singlet' => 0, 'jumlah' => 2],
            ['ukuran' => 'Belum memilih ukuran', 'lengan_pendek' => 1, 'lengan_panjang' => 0, 'singlet' => 0, 'jumlah' => 1],
        ];

        LarivirtualServer::tool(RekapProduksiTool::class, ['event_id' => $this->event->id])
            ->assertOk()
            ->assertSee('belum punya ukuran')
            ->assertStructuredContent(fn (AssertableJson $json) => $json
                ->where('peserta_lunas', 5)
                ->where('peserta_menunggu_bayar', 1)
                ->where('medali.total', 5)
                ->where('jersey_event', ['total' => 4, 'per_ukuran' => $sizes])
                ->where('jersey_finisher', ['total' => 4, 'per_ukuran' => $sizes])
                ->where('addon', [['nama' => 'Soft Flask', 'jumlah' => 3]])
                ->etc());

        ob_start();
        app(ProductionPoExportService::class)->exportVendorPo($this->event)->sendContent();
        $rows = array_map(fn (string $line): array => str_getcsv($line), explode("\n", ob_get_clean()));

        $this->assertContains(['Keping Medali Finisher Logam', '5', 'Pabrik Medali (Logam / Zinc Alloy)'], $rows);
        $this->assertContains(['M', 'Unisex', '-', '-', '1', '1', '0', '2'], $rows);
        $this->assertContains(['TOTAL JERSEY EVENT KESELURUHAN', '', '', '', '3', '1', '0', '4'], $rows);
        $this->assertContains(['TOTAL JERSEY FINISHER KESELURUHAN', '', '', '', '3', '1', '0', '4'], $rows);
        $this->assertContains(['TOTAL SELURUH ITEM ADD-ON', '', '3'], $rows);
    }

    public function test_order_lookup_shows_status_without_personal_data(): void
    {
        $order = $this->createOrder('JLTX-20270201-AB12C', 'paid', '2027-02-01 10:00', [[$this->fullPackage, $this->sizeM]], flasks: 1);
        $order->participants()->update(['bib_number' => 'BIB-7788']);
        $order->shippingAddress()->create([
            'recipient_name' => 'Rahasia Penerima', 'recipient_phone' => '0899000111', 'destination_city' => 'Kota Rahasia',
            'destination_district' => 'Kecamatan Rahasia', 'address_detail' => 'Jalan Rahasia 1', 'shipping_status' => 'shipped', 'tracking_number' => 'RESI-RAHASIA',
        ]);

        LarivirtualServer::tool(CekPesananTool::class, ['kode' => ' jltx-20270201-ab12c '])
            ->assertOk()
            ->assertStructuredContent(fn (AssertableJson $json) => $json
                ->where('status', 'paid')
                ->where('dibayar', '2027-02-01 10:00')
                ->where('tiket', [['kategori' => 'Paket Lengkap 5K', 'jumlah' => 1]])
                ->where('bib_terbit', 1)
                ->where('pengiriman.status', 'shipped')
                ->etc())
            ->assertDontSee(['Rahasia', 'RAHASIA', 'pembeli@example.test', '0811000222', '0899000111', 'BIB-7788']);
    }

    public function test_order_lookup_explains_overdue_and_unknown_orders(): void
    {
        $this->createOrder('JLTX-LEWAT', 'pending', null, [[$this->medalOnly, null]])->update(['expired_at' => now()->subHour()]);

        LarivirtualServer::tool(CekPesananTool::class, ['kode' => 'JLTX-LEWAT'])->assertOk()->assertSee('Batas waktu bayar sudah lewat');
        LarivirtualServer::tool(CekPesananTool::class, ['kode' => 'JLTX'])->assertHasErrors(['tidak ditemukan']);
    }

    private function createEvent(string $slug): Event
    {
        $organizer = Organizer::firstOrCreate(['slug' => 'laporan-eo'], ['name' => 'Laporan EO', 'email' => 'eo@example.test', 'phone' => '08123456789']);

        return Event::create([
            'organizer_id' => $organizer->id, 'title' => $slug, 'slug' => $slug, 'event_code' => strtoupper($slug),
            'activity_type' => 'RUN', 'submission_mode' => 'SINGLE', 'race_location_name' => 'Virtual',
            'registration_open_date' => '2027-01-01', 'registration_close_date' => '2027-02-20',
            'event_start_date' => '2027-03-01', 'event_end_date' => '2027-03-10',
            'race_start_date' => '2027-03-01', 'race_end_date' => '2027-03-10', 'status' => 'published',
        ]);
    }

    private function createCategory(Event $event, string $name, int $price): EventCategory
    {
        return EventCategory::create(['event_id' => $event->id, 'name' => $name, 'distance_km' => 5, 'normal_price' => $price, 'quota' => 100, 'is_active' => true]);
    }

    private function createSize(string $name): JerseySize
    {
        return JerseySize::create(['event_id' => $this->event->id, 'size_name' => $name, 'gender_type' => 'unisex', 'is_unlimited' => true]);
    }

    /**
     * @param  list<array{0: EventCategory, 1: ?JerseySize, 2?: string}>  $runners
     */
    private function createOrder(string $code, string $status, ?string $paidAt, array $runners, int $flasks = 0, ?Event $event = null): Order
    {
        $tickets = array_sum(array_map(fn (array $runner): float => (float) $runner[0]->normal_price, $runners));
        $addons = $flasks * 50000;

        $order = Order::create([
            'event_id' => ($event ?? $this->event)->id, 'order_code' => $code, 'customer_name' => 'Rahasia Pembeli',
            'customer_email' => 'pembeli@example.test', 'customer_phone' => '0811000222', 'subtotal' => $tickets + $addons,
            'addons_total' => $addons, 'shipping_cost' => 20000, 'grand_total' => $tickets + $addons + 20000,
            'status' => $status, 'paid_at' => $paidAt, 'expired_at' => now()->addHour(),
        ]);

        foreach ($runners as $runner) {
            $order->items()->create(['event_category_id' => $runner[0]->id, 'quantity' => 1, 'unit_price' => $runner[0]->normal_price, 'total_price' => $runner[0]->normal_price]);
            $order->participants()->create([
                'event_category_id' => $runner[0]->id, 'jersey_size_id' => $runner[1]?->id, 'jersey_type' => $runner[2] ?? 'short',
                'full_name' => 'Rahasia Pelari', 'bib_name' => 'RAHASIA', 'gender' => 'male', 'phone' => '0811000222', 'email' => 'pembeli@example.test',
            ]);
        }

        if ($flasks > 0) {
            $order->addons()->create(['event_addon_id' => $this->flask->id, 'addon_name' => 'Soft Flask', 'quantity' => $flasks, 'unit_price' => 50000, 'total_price' => $addons]);
        }

        return $order;
    }
}
