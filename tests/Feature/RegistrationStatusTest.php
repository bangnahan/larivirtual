<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventCategory;
use App\Models\Organizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationStatusTest extends TestCase
{
    use RefreshDatabase;

    public static function unavailableRegistrations(): array
    {
        return [
            'tanggal tutup sudah lewat' => ['published', -10, -1, 'Pendaftaran Ditutup'],
            'tanggal buka belum tiba' => ['published', 1, 10, 'Pendaftaran Segera Dibuka'],
            'ditutup manual oleh admin' => ['registration_closed', -10, 10, 'Pendaftaran Ditutup'],
        ];
    }

    #[DataProvider('unavailableRegistrations')]
    public function test_pages_show_status_and_hide_ordering_if_registration_is_unavailable(string $status, int $opensInDays, int $closesInDays, string $label): void
    {
        $event = $this->createEvent($status, $opensInDays, $closesInDays);

        $registerPage = $this->get(route('public.register.show', $event->slug));
        $homePage = $this->get(route('home'));

        $registerPage->assertSee($label)->assertDontSee('Pendaftaran Dibuka')->assertDontSee('Isi Data Peserta');
        $homePage->assertSee($label)->assertDontSee('Daftar Event Ini Sekarang');
    }

    public function test_pages_offer_ordering_if_registration_is_open(): void
    {
        $event = $this->createEvent('published', -1, 10);

        $registerPage = $this->get(route('public.register.show', $event->slug));
        $homePage = $this->get(route('home'));

        $registerPage->assertSee('Pendaftaran Dibuka')->assertSee('Isi Data Peserta');
        $homePage->assertSee('Pendaftaran Dibuka')->assertSee('Daftar Event Ini Sekarang');
    }

    public function test_ticket_page_counts_down_until_registration_opens_then_shows_the_ticket_selection(): void
    {
        $this->travelTo('2026-12-31 20:00:00');
        $event = $this->createEvent('published', 1, 10);
        $event->update(['registration_open_date' => '2027-01-01 00:01:00']);
        $url = route('public.register.show', $event->slug);

        $this->get($url)
            ->assertSee('id="registration-countdown"', false)
            ->assertSee('Jumat, 1 Januari 2027 pukul 00.01 WIB')
            ->assertDontSee('Isi Data Peserta');

        $this->travelTo('2027-01-01 00:01:00');

        $this->get($url)
            ->assertDontSee('registration-countdown')
            ->assertSee('Isi Data Peserta');
    }

    public function test_closed_registration_has_no_countdown(): void
    {
        $event = $this->createEvent('published', -10, -1);

        $this->get(route('public.register.show', $event->slug))->assertDontSee('registration-countdown');
    }

    private function createEvent(string $status, int $opensInDays, int $closesInDays): Event
    {
        $organizer = Organizer::create([
            'name' => 'Status EO',
            'slug' => 'status-eo',
            'email' => 'eo@example.test',
            'phone' => '08123456789',
        ]);
        $event = Event::create([
            'organizer_id' => $organizer->id,
            'title' => 'Status Virtual Run',
            'slug' => 'status-virtual-run',
            'event_code' => 'SVR',
            'race_location_name' => 'Di Mana Saja',
            'registration_open_date' => now()->addDays($opensInDays),
            'registration_close_date' => now()->addDays($closesInDays),
            'event_start_date' => now()->addDays(11),
            'event_end_date' => now()->addDays(20),
            'status' => $status,
            'is_featured' => true,
        ]);
        EventCategory::create([
            'event_id' => $event->id,
            'name' => '10K',
            'distance_km' => 10,
            'normal_price' => 150000,
            'quota' => 100,
            'is_active' => true,
        ]);

        return $event;
    }
}
