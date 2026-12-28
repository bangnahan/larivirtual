<?php

namespace Tests\Feature;

use App\Mcp\Servers\LarivirtualServer;
use App\Mcp\Tools\AturBarPengumumanTool;
use App\Mcp\Tools\AturStatusTool;
use App\Mcp\Tools\DaftarEventTool;
use App\Mcp\Tools\LihatEventTool;
use App\Mcp\Tools\MintaTautanUnggahTool;
use App\Mcp\Tools\PeriksaKesiapanTool;
use App\Mcp\Tools\SalinEventTool;
use App\Mcp\Tools\SimpanAddonTool;
use App\Mcp\Tools\SimpanEventTool;
use App\Mcp\Tools\SimpanKategoriTool;
use App\Mcp\Tools\SimpanUkuranJerseyTool;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\Order;
use App\Models\Organizer;
use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClaudeConnectorToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Organizer::create(['name' => 'Konektor EO', 'slug' => 'konektor-eo', 'email' => 'eo@example.test', 'phone' => '08123456789']);
    }

    public function test_new_event_is_saved_as_draft_with_default_sizes(): void
    {
        LarivirtualServer::tool(SimpanEventTool::class, $this->eventInput())->assertOk()->assertSee('draf');

        $event = Event::sole();
        $this->assertSame('draft', $event->status);
        $this->assertSame('lari-senja-2027', $event->slug);
        $this->assertSame('2027-03-01 06:00', $event->event_start_date->format('Y-m-d H:i'));
        $this->assertNotEmpty($event->waiver_content);
        $this->assertCount(9, $event->jerseySizes);
    }

    public function test_event_status_cannot_be_set_while_saving(): void
    {
        LarivirtualServer::tool(SimpanEventTool::class, [...$this->eventInput(), 'status' => 'published'])
            ->assertHasErrors(['Pakai atur-status']);

        $this->assertDatabaseCount('events', 0);
    }

    public function test_event_with_an_existing_address_is_not_duplicated(): void
    {
        $this->createEvent(['slug' => 'lari-senja-2027']);

        LarivirtualServer::tool(SimpanEventTool::class, $this->eventInput())->assertHasErrors(['sudah dipakai']);

        $this->assertDatabaseCount('events', 1);
    }

    public function test_updating_an_event_changes_only_the_given_fields(): void
    {
        $event = $this->createEvent(['race_start_date' => '2027-03-01 06:00', 'short_description' => 'Tetap']);

        LarivirtualServer::tool(SimpanEventTool::class, ['event_id' => $event->id, 'event_start_date' => '2027-03-05 07:30'])->assertOk();

        $event->refresh();
        $this->assertSame('2027-03-05 07:30', $event->event_start_date->format('Y-m-d H:i'));
        $this->assertSame('2027-03-05 07:30', $event->race_start_date->format('Y-m-d H:i'));
        $this->assertSame('Tetap', $event->short_description);
    }

    public function test_change_that_breaks_a_published_event_is_rolled_back(): void
    {
        $event = $this->createEvent(['status' => 'published']);

        LarivirtualServer::tool(SimpanEventTool::class, ['event_id' => $event->id, 'registration_close_date' => '2026-01-01 00:00'])
            ->assertHasErrors(['perubahan dibatalkan']);

        $this->assertSame('2027-02-20', $event->refresh()->registration_close_date->format('Y-m-d'));
    }

    public function test_categories_are_added_and_updated(): void
    {
        $event = $this->createEvent();
        $category = $event->categories()->sole();

        LarivirtualServer::tool(SimpanKategoriTool::class, ['event_id' => $event->id, 'kategori' => [
            ['id' => $category->id, 'normal_price' => 175000],
            ['name' => '5K Medali Only', 'distance_km' => 5, 'normal_price' => 99000, 'quota' => 50, 'includes_jersey' => false],
        ]])->assertOk();

        $this->assertDatabaseHas('event_categories', ['id' => $category->id, 'name' => $category->name, 'normal_price' => 175000]);
        $this->assertDatabaseHas('event_categories', ['event_id' => $event->id, 'name' => '5K Medali Only', 'quota' => 50, 'includes_jersey' => false]);
    }

    public function test_quota_and_stock_cannot_drop_below_what_is_taken(): void
    {
        $event = $this->createEvent();
        $category = $event->categories()->sole();
        $category->update(['slots_taken' => 30]);
        $event->jerseySizes()->where('size_name', 'M')->update(['is_unlimited' => false, 'stock' => 50, 'allocated_stock' => 20]);
        $addon = $event->addons()->create(['name' => 'Pin', 'price' => 25000, 'is_unlimited' => false, 'stock' => 40, 'allocated_stock' => 10]);

        LarivirtualServer::tool(SimpanKategoriTool::class, ['event_id' => $event->id, 'kategori' => [['id' => $category->id, 'quota' => 29]]])->assertHasErrors(['30 tiket']);
        LarivirtualServer::tool(SimpanUkuranJerseyTool::class, ['event_id' => $event->id, 'ukuran' => [['size_name' => 'M', 'stock' => 19]]])->assertHasErrors(['20 yang sudah terpakai']);
        LarivirtualServer::tool(SimpanAddonTool::class, ['event_id' => $event->id, 'addon' => [['id' => $addon->id, 'stock' => 9]]])->assertHasErrors(['10 yang sudah terpakai']);
    }

    public function test_items_of_another_event_cannot_be_changed(): void
    {
        $event = $this->createEvent();
        $other = $this->createEvent(['slug' => 'event-lain']);
        $category = $other->categories()->sole();
        $addon = $other->addons()->create(['name' => 'Pin', 'price' => 25000]);

        LarivirtualServer::tool(SimpanKategoriTool::class, ['event_id' => $event->id, 'kategori' => [['id' => $category->id, 'normal_price' => 1]]])->assertHasErrors(['tidak ada di event ini']);
        LarivirtualServer::tool(SimpanAddonTool::class, ['event_id' => $event->id, 'addon' => [['id' => $addon->id, 'price' => 1]]])->assertHasErrors(['tidak ada di event ini']);
        LarivirtualServer::tool(MintaTautanUnggahTool::class, ['event_id' => $event->id, 'jenis' => 'foto-addon', 'addon_id' => $addon->id])->assertHasErrors(['tidak ada di event ini']);
    }

    public function test_jersey_sizes_take_stock_and_surcharge_and_can_be_removed_from_a_draft(): void
    {
        $event = $this->createEvent();

        LarivirtualServer::tool(SimpanUkuranJerseyTool::class, ['event_id' => $event->id, 'ukuran' => [
            ['size_name' => '5XL', 'surcharge' => 10000, 'stock' => 15],
            ['size_name' => 'XS', 'hapus' => true],
        ]])->assertOk();

        $this->assertDatabaseHas('jersey_sizes', ['event_id' => $event->id, 'size_name' => '5XL', 'surcharge' => 10000, 'stock' => 15, 'is_unlimited' => false]);
        $this->assertDatabaseMissing('jersey_sizes', ['event_id' => $event->id, 'size_name' => 'XS']);

        LarivirtualServer::tool(SimpanUkuranJerseyTool::class, ['event_id' => $event->id, 'ukuran' => [['size_name' => '5XL', 'stock' => null]]])->assertOk();

        $this->assertDatabaseHas('jersey_sizes', ['event_id' => $event->id, 'size_name' => '5XL', 'stock' => null, 'is_unlimited' => true]);
    }

    public function test_jersey_size_of_a_published_event_cannot_be_removed(): void
    {
        $event = $this->createEvent(['status' => 'published']);

        LarivirtualServer::tool(SimpanUkuranJerseyTool::class, ['event_id' => $event->id, 'ukuran' => [['size_name' => 'XS', 'hapus' => true]]])
            ->assertHasErrors(['event draf']);

        $this->assertCount(9, $event->jerseySizes()->get());
    }

    public function test_copied_event_starts_as_an_empty_draft(): void
    {
        $source = $this->createEvent(['status' => 'published', 'is_featured' => true, 'banner_path' => 'events/banners/lama.jpg', 'meta_capi_access_token' => 'rahasia-meta', 'race_start_date' => '2026-01-01']);
        $source->categories()->update(['slots_taken' => 80]);
        $source->jerseySizes()->where('size_name', '!=', 'L')->delete();
        $source->jerseySizes()->update(['allocated_stock' => 12, 'surcharge' => 5000]);
        $source->addons()->create(['name' => 'Pin', 'price' => 25000, 'allocated_stock' => 7]);

        LarivirtualServer::tool(SalinEventTool::class, [...$this->eventInput(), 'event_id' => $source->id])->assertOk();

        $copy = Event::where('slug', 'lari-senja-2027')->sole();
        $this->assertSame('draft', $copy->status);
        $this->assertFalse((bool) $copy->fresh()->is_featured);
        $this->assertNull($copy->banner_path);
        $this->assertNull($copy->meta_capi_access_token);
        $this->assertNull($copy->race_start_date);
        $this->assertSame(0, $copy->categories()->sole()->slots_taken);
        $this->assertSame(['L', 0, '5000.00'], array_values($copy->jerseySizes()->sole()->only(['size_name', 'allocated_stock', 'surcharge'])));
        $this->assertSame(0, $copy->addons()->sole()->allocated_stock);
        $this->assertSame(80, $source->categories()->sole()->slots_taken);
    }

    public static function blockingProblems(): array
    {
        return [
            'race pack terbalik' => [['racepack_delivery_start_date' => '2026-12-11', 'racepack_delivery_end_date' => '2026-11-18'], [], 'race pack lebih awal'],
            'race pack kosong' => [['racepack_delivery_start_date' => null], [], 'race pack belum diisi'],
            'lomba terbalik' => [['event_end_date' => '2027-02-01'], [], 'selesai lomba lebih awal'],
            'pendaftaran terbalik' => [['registration_close_date' => '2026-01-01'], [], 'Pendaftaran ditutup sebelum'],
            'harga kosong' => [[], ['normal_price' => 0], 'belum diisi'],
            'kuota nol' => [[], ['quota' => 0], 'masih nol'],
            'kategori mati' => [[], ['is_active' => false], 'Belum ada kategori tiket'],
        ];
    }

    #[DataProvider('blockingProblems')]
    public function test_event_with_blocking_problem_cannot_be_published(array $eventData, array $categoryData, string $problem): void
    {
        $event = $this->createEvent($eventData);
        $event->categories()->sole()->update($categoryData);

        LarivirtualServer::tool(PeriksaKesiapanTool::class, ['event_id' => $event->id])->assertOk()->assertSee($problem);
        LarivirtualServer::tool(AturStatusTool::class, ['event_id' => $event->id, 'status' => 'published', 'diminta_pengguna' => true])->assertHasErrors([$problem]);

        $this->assertSame('draft', $event->refresh()->status);
    }

    public function test_ready_event_is_published_only_when_the_user_asked(): void
    {
        $event = $this->createEvent();

        LarivirtualServer::tool(AturStatusTool::class, ['event_id' => $event->id, 'status' => 'published', 'diminta_pengguna' => false])->assertHasErrors(['Tanyakan dulu']);
        $this->assertSame('draft', $event->refresh()->status);

        LarivirtualServer::tool(AturStatusTool::class, ['event_id' => $event->id, 'status' => 'published', 'diminta_pengguna' => true])->assertOk();
        $this->assertSame('published', $event->refresh()->status);
    }

    public function test_missing_banner_is_reported_as_a_suggestion(): void
    {
        $event = $this->createEvent();

        LarivirtualServer::tool(PeriksaKesiapanTool::class, ['event_id' => $event->id])
            ->assertOk()
            ->assertStructuredContentPath('siap_tayang', true)
            ->assertSee('Banner belum diunggah.');
    }

    public function test_event_with_orders_cannot_return_to_draft(): void
    {
        $event = $this->createEvent(['status' => 'published']);
        $this->createOrder($event);

        LarivirtualServer::tool(AturStatusTool::class, ['event_id' => $event->id, 'status' => 'draft', 'diminta_pengguna' => true])->assertHasErrors(['sudah punya pesanan']);

        $this->assertSame('published', $event->refresh()->status);
    }

    public function test_event_data_never_contains_meta_keys_or_buyer_details(): void
    {
        $event = $this->createEvent(['status' => 'published', 'meta_pixel_id' => 'piksel-meta', 'meta_capi_access_token' => 'rahasia-meta']);
        $this->createOrder($event);

        foreach ([[DaftarEventTool::class, []], [LihatEventTool::class, ['event_id' => $event->id]]] as [$tool, $input]) {
            LarivirtualServer::tool($tool, $input)
                ->assertOk()
                ->assertSee($event->title)
                ->assertDontSee(['piksel-meta', 'rahasia-meta', 'pembeli@example.test', '08999888777', 'Pembeli Rahasia']);
        }
    }

    public function test_event_list_can_be_filtered(): void
    {
        $this->createEvent(['title' => 'Lari Pagi', 'slug' => 'lari-pagi']);
        $this->createEvent(['title' => 'Lari Malam', 'slug' => 'lari-malam', 'status' => 'published']);

        LarivirtualServer::tool(DaftarEventTool::class, ['status' => 'draft', 'cari' => 'lari'])
            ->assertStructuredContentPath('jumlah', 1)
            ->assertSee('Lari Pagi')
            ->assertDontSee('Lari Malam');
    }

    public function test_announcement_bar_is_updated_and_shown_on_the_homepage(): void
    {
        LarivirtualServer::tool(AturBarPengumumanTool::class, ['pesan' => 'Kujang Virtual Run segera hadir', 'tautan_tombol' => '/cek-tiket'])->assertOk();

        $this->get('/')->assertOk()->assertSee('Kujang Virtual Run segera hadir');
    }

    #[DataProvider('unsafeAnnouncements')]
    public function test_announcement_bar_rejects_unsafe_content(array $input): void
    {
        $before = SiteSetting::pluck('value', 'key')->all();

        LarivirtualServer::tool(AturBarPengumumanTool::class, $input)->assertHasErrors();

        $this->assertSame($before, SiteSetting::pluck('value', 'key')->all());
    }

    public static function unsafeAnnouncements(): array
    {
        return [
            'kode HTML' => [['pesan' => '<span onclick="x()">Klik</span>']],
            'javascript' => [['tautan_tombol' => 'javascript:alert(1)']],
            'alamat tanpa protokol' => [['tautan_tombol' => '//situs-lain.test']],
        ];
    }

    public function test_image_is_installed_through_the_upload_link(): void
    {
        Storage::fake('public');
        $event = $this->createEvent();
        LarivirtualServer::tool(MintaTautanUnggahTool::class, ['event_id' => $event->id, 'jenis' => 'banner'])->assertOk()->assertSee('unggah-gambar');
        $link = URL::temporarySignedRoute('mcp.upload.show', now()->addMinutes(30), ['event' => $event->id, 'jenis' => 'banner']);

        $this->get($link)->assertOk()->assertSee('Unggah Banner event');
        $this->post($link, ['gambar' => UploadedFile::fake()->image('banner.jpg', 1200, 675)])->assertRedirect($link);

        $path = $event->refresh()->banner_path;
        $this->assertStringStartsWith('events/banners/', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_addon_photo_is_installed_on_the_right_addon(): void
    {
        Storage::fake('public');
        $event = $this->createEvent();
        $addon = $event->addons()->create(['name' => 'Pin', 'price' => 25000]);
        $link = URL::temporarySignedRoute('mcp.upload.show', now()->addMinutes(30), ['event' => $event->id, 'jenis' => 'foto-addon', 'addon' => $addon->id]);

        $this->postJson($link, ['gambar' => UploadedFile::fake()->image('pin.png')])->assertOk();

        $this->assertStringStartsWith('events/addons/', $addon->refresh()->image_path);
        $this->assertNull($event->refresh()->banner_path);
    }

    public function test_upload_link_rejects_files_that_are_not_allowed_images(): void
    {
        Storage::fake('public');
        $event = $this->createEvent();
        $link = URL::temporarySignedRoute('mcp.upload.show', now()->addMinutes(30), ['event' => $event->id, 'jenis' => 'latar-ebib']);

        $this->postJson($link, ['gambar' => UploadedFile::fake()->create('skrip.php', 10, 'application/x-php')])->assertJsonValidationErrors('gambar');
        $this->postJson($link, ['gambar' => UploadedFile::fake()->image('besar.jpg')->size(4000)])->assertJsonValidationErrors('gambar');
        $this->postJson($link, ['gambar' => UploadedFile::fake()->image('latar.webp')])->assertJsonValidationErrors('gambar');

        $this->assertNull($event->refresh()->ebib_background_path);
    }

    public function test_upload_link_stops_working_if_expired_or_altered(): void
    {
        $event = $this->createEvent();
        $other = $this->createEvent(['slug' => 'event-lain']);
        $link = URL::temporarySignedRoute('mcp.upload.show', now()->addMinutes(30), ['event' => $event->id, 'jenis' => 'banner']);

        $this->get(str_replace("/{$event->id}/", "/{$other->id}/", $link))->assertForbidden();
        $this->travel(31)->minutes();
        $this->get($link)->assertForbidden();
        $this->post($link)->assertForbidden();
    }

    /**
     * @return array<string, string>
     */
    private function eventInput(): array
    {
        return [
            'title' => 'Lari Senja 2027',
            'event_start_date' => '2027-03-01 06:00',
            'event_end_date' => '2027-03-31 23:59',
            'registration_open_date' => '2027-01-01 00:00',
            'registration_close_date' => '2027-02-20 23:59',
            'race_location_name' => 'Di Mana Saja',
            'racepack_delivery_start_date' => '2027-04-05',
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createEvent(array $attributes = []): Event
    {
        $event = Event::create([
            ...$this->eventInput(),
            'title' => 'Lari Fajar',
            'slug' => 'lari-fajar',
            'status' => 'draft',
            ...$attributes,
        ]);
        EventCategory::create(['event_id' => $event->id, 'name' => 'Paket Lengkap 10K', 'distance_km' => 10, 'normal_price' => 150000, 'quota' => 100]);

        return $event;
    }

    private function createOrder(Event $event): Order
    {
        return Order::create([
            'order_code' => 'KONEKTOR-1',
            'event_id' => $event->id,
            'customer_name' => 'Pembeli Rahasia',
            'customer_email' => 'pembeli@example.test',
            'customer_phone' => '08999888777',
            'subtotal' => 150000,
            'grand_total' => 150000,
            'status' => 'paid',
        ]);
    }
}
