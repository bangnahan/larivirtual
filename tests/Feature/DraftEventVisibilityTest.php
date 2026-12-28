<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organizer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DraftEventVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitors_cannot_open_a_draft_event(): void
    {
        $event = $this->createDraft();

        $this->get(route('public.event.show', $event->slug))->assertNotFound();
        $this->get(route('public.register.show', $event->slug))->assertNotFound();
        $this->get(route('public.register.participants', $event->slug))->assertNotFound();
        $this->post(route('public.register.checkout', $event->slug))->assertNotFound();
        $this->get(route('public.leaderboard.show', $event->slug))->assertNotFound();
        $this->get(route('home'))->assertOk()->assertDontSee($event->title);
        $this->get(route('landing.bhinneka'))->assertOk();
    }

    public function test_draft_event_can_be_previewed_by_admins_and_its_own_organizer(): void
    {
        $event = $this->createDraft();
        $other = $this->createOrganizer('eo-lain');

        foreach ([['superadmin', null, 200], ['admin', null, 200], ['organizer_owner', $event->organizer_id, 200], ['organizer_owner', $other->id, 404]] as [$role, $organizerId, $status]) {
            $user = User::factory()->create(['role' => $role, 'organizer_id' => $organizerId, 'is_active' => true]);

            $this->actingAs($user)->get(route('public.event.show', $event->slug))->assertStatus($status);
        }
    }

    public function test_closed_event_stays_open_to_visitors(): void
    {
        $event = $this->createDraft();
        $event->update(['status' => 'registration_closed']);

        $this->get(route('public.event.show', $event->slug))->assertOk();
    }

    private function createOrganizer(string $slug): Organizer
    {
        return Organizer::create(['name' => $slug, 'slug' => $slug, 'email' => "{$slug}@example.test", 'phone' => '08123456789']);
    }

    private function createDraft(): Event
    {
        return Event::create([
            'organizer_id' => $this->createOrganizer('eo-draf')->id,
            'title' => 'Bhinneka Draf Rahasia',
            'slug' => 'bhinneka',
            'race_location_name' => 'Di Mana Saja',
            'registration_open_date' => now()->subDay(),
            'registration_close_date' => now()->addDays(10),
            'event_start_date' => now()->addDays(11),
            'status' => 'draft',
            'is_featured' => true,
        ]);
    }
}
