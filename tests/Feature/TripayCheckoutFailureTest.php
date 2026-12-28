<?php

namespace Tests\Feature;

use App\Jobs\SendPaymentPendingEmailJob;
use App\Models\Event;
use App\Models\EventAddon;
use App\Models\EventCategory;
use App\Models\JerseySize;
use App\Models\Order;
use App\Models\Organizer;
use App\Services\TripayService;
use Closure;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TripayCheckoutFailureTest extends TestCase
{
    use RefreshDatabase;

    public static function failedTripayResponses(): array
    {
        return [
            'koneksi gagal' => [fn () => Http::failedConnection()],
            'http 400' => [fn () => Http::response(['success' => false, 'message' => 'Unauthorized IP'], 400)],
            'http 500' => [fn () => Http::response('Server Error', 500)],
            'http 200 tapi ditolak' => [fn () => Http::response(['success' => false, 'message' => 'Invalid channel'])],
        ];
    }

    #[DataProvider('failedTripayResponses')]
    public function test_failed_tripay_request_throws_and_never_stores_a_payment_code(Closure $response): void
    {
        $order = $this->createOrder();
        $this->useTripay(environment: 'production', apiKey: 'live-key');
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['tripay.co.id/api/transaction/create' => $response()]);

        try {
            (new TripayService)->createTransaction($order, 'BCAVA');
            $this->fail('Transaksi seharusnya gagal.');
        } catch (Exception) {
            $order->refresh();
        }

        $this->assertNull($order->tripay_pay_code);
        $this->assertNull($order->tripay_reference);
    }

    public function test_production_without_api_key_does_not_create_a_mock_transaction(): void
    {
        $order = $this->createOrder();
        $this->useTripay(environment: 'production', apiKey: '');
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['tripay.co.id/api/transaction/create' => Http::response(['success' => false], 401)]);

        $this->expectException(Exception::class);

        (new TripayService)->createTransaction($order, 'BCAVA');
    }

    public function test_local_development_without_api_key_uses_a_mock_transaction(): void
    {
        $order = $this->createOrder();
        $this->useTripay(environment: 'local', apiKey: '');
        Http::preventStrayRequests();

        $transaction = (new TripayService)->createTransaction($order, 'BCAVA');

        $this->assertStringStartsWith('TP-SB-', $transaction['reference']);
    }

    public function test_checkout_cancels_order_and_restores_stock_if_tripay_fails(): void
    {
        $event = $this->createEvent();
        $category = EventCategory::create([
            'event_id' => $event->id,
            'name' => '10K Jersey',
            'distance_km' => 10,
            'normal_price' => 150000,
            'quota' => 100,
            'slots_taken' => 5,
            'includes_jersey' => true,
            'is_active' => true,
        ]);
        $jersey = JerseySize::create([
            'event_id' => $event->id,
            'size_name' => 'L',
            'gender_type' => 'unisex',
            'stock' => 50,
            'allocated_stock' => 5,
        ]);
        $addon = EventAddon::create([
            'event_id' => $event->id,
            'name' => 'Pin Enamel',
            'price' => 25000,
            'weight_grams' => 50,
            'stock' => 10,
            'allocated_stock' => 1,
            'is_unlimited' => false,
            'is_active' => true,
        ]);
        Bus::fake([SendPaymentPendingEmailJob::class]);
        $this->mock(TripayService::class)
            ->shouldReceive('createTransaction')
            ->once()
            ->andThrow(new Exception('Tripay Gateway: Unauthorized IP (10.0.0.1)'));

        $response = $this->post(route('public.register.checkout', $event->slug), [
            'buyer_name' => 'Budi Runner',
            'buyer_email' => 'budi@example.test',
            'buyer_phone' => '08123456789',
            'payment_method' => 'BCAVA',
            'waiver_accepted' => '1',
            'addons' => [$addon->id => 2],
            'participants' => [[
                'category_id' => $category->id,
                'jersey_size_id' => $jersey->id,
                'jersey_type' => 'short',
                'bib_name' => 'BUDI',
                'gender' => 'male',
            ]],
        ]);

        $response->assertRedirect(route('public.register.participants', $event->slug));
        $response->assertSessionHasErrors([
            'error' => 'Mohon maaf, pembayaran belum dapat diproses dan pesanan Anda dibatalkan. Silakan coba lagi beberapa saat atau pilih metode pembayaran lain.',
        ]);
        $this->assertSame('failed', Order::sole()->status);
        $this->assertSame(5, (int) $category->fresh()->slots_taken);
        $this->assertSame(5, (int) $jersey->fresh()->allocated_stock);
        $this->assertSame(1, (int) $addon->fresh()->allocated_stock);
        Bus::assertNotDispatchedAfterResponse(SendPaymentPendingEmailJob::class);
    }

    private function useTripay(string $environment, string $apiKey): void
    {
        config(['tripay.api_key' => $apiKey, 'tripay.mode' => 'production']);
        $this->app['env'] = $environment;
    }

    private function createOrder(): Order
    {
        return Order::create([
            'event_id' => $this->createEvent()->id,
            'order_code' => 'JLTX-TRIPAY-FAIL',
            'customer_name' => 'Budi Runner',
            'customer_email' => 'budi@example.test',
            'customer_phone' => '08123456789',
            'subtotal' => 150000,
            'grand_total' => 150000,
            'status' => 'pending',
        ]);
    }

    private function createEvent(): Event
    {
        $organizer = Organizer::create([
            'name' => 'Tripay EO',
            'slug' => 'tripay-eo',
            'email' => 'eo@example.test',
            'phone' => '08123456789',
        ]);

        return Event::create([
            'organizer_id' => $organizer->id,
            'title' => 'Tripay Failure Run',
            'slug' => 'tripay-failure-run',
            'event_code' => 'TFR',
            'race_location_name' => 'Di Mana Saja',
            'registration_open_date' => now()->subDay(),
            'registration_close_date' => now()->addDay(),
            'event_start_date' => now()->addDays(2),
            'event_end_date' => now()->addDays(10),
            'status' => 'published',
        ]);
    }
}
