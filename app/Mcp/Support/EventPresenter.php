<?php

namespace App\Mcp\Support;

use App\Models\Event;
use App\Models\EventAddon;
use App\Models\EventCategory;
use App\Models\JerseySize;
use App\Services\EventReadinessService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Menyusun data event untuk Claude. Kolom ditulis satu per satu agar kunci Meta
 * dan data pribadi peserta tidak pernah ikut terkirim.
 */
class EventPresenter
{
    public function __construct(private EventReadinessService $readiness) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(Event $event): array
    {
        $activeCategories = $event->categories->where('is_active', true);

        return [
            'id' => $event->id,
            'title' => $event->title,
            'slug' => $event->slug,
            'status' => $event->status,
            'pendaftaran' => $event->registrationStatusLabel(),
            'is_featured' => $event->is_featured,
            'event_start_date' => $this->date($event->event_start_date),
            'event_end_date' => $this->date($event->event_end_date),
            'registration_open_date' => $this->date($event->registration_open_date),
            'registration_close_date' => $this->date($event->registration_close_date),
            'kuota' => $activeCategories->sum('quota'),
            'sisa_kuota' => $activeCategories->sum('available_slots'),
            'url' => route('public.event.show', $event->slug),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Event $event): array
    {
        $event = $event->fresh(['categories', 'jerseySizes', 'addons']) ?? $event;

        return [
            ...$this->summary($event),
            'organizer_name' => $event->organizer_name,
            'short_description' => $event->short_description,
            'submission_mode' => $event->submission_mode,
            'race_location_name' => $event->race_location_name,
            'race_location_address' => $event->race_location_address,
            'race_location_map_url' => $event->race_location_map_url,
            'racepack_delivery_start_date' => $event->racepack_delivery_start_date?->format('Y-m-d'),
            'racepack_delivery_end_date' => $event->racepack_delivery_end_date?->format('Y-m-d'),
            'racepack_delivery_schedule' => $event->racepack_delivery_schedule,
            'racepack_delivery_notes' => $event->racepack_delivery_notes,
            'auto_assign_bib' => $event->auto_assign_bib,
            'waiver_content' => $event->waiver_content,
            'gambar' => [
                'banner' => $this->image($event->banner_path),
                'latar_ebib' => $this->image($event->ebib_background_path),
                'latar_sertifikat' => $this->image($event->certificate_background_path),
            ],
            'kategori' => $event->categories->map(fn (EventCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'distance_km' => (float) $category->distance_km,
                'normal_price' => (float) $category->normal_price,
                'quota' => $category->quota,
                'terisi' => $category->slots_taken,
                'bib_prefix' => $category->bib_prefix,
                'bib_start_number' => $category->bib_start_number,
                'includes_jersey' => $category->includes_jersey,
                'includes_medal' => $category->includes_medal,
                'is_active' => $category->is_active,
            ])->values()->all(),
            'ukuran_jersey' => $event->jerseySizes->map(fn (JerseySize $size): array => [
                'id' => $size->id,
                'size_name' => $size->size_name,
                'gender_type' => $size->gender_type,
                'chest_width_cm' => $size->chest_width_cm,
                'body_length_cm' => $size->body_length_cm,
                'surcharge' => (float) $size->surcharge,
                'stock' => $size->isUnlimited() ? null : $size->stock,
                'terpakai' => $size->allocated_stock,
            ])->values()->all(),
            'addon' => $event->addons->map(fn (EventAddon $addon): array => [
                'id' => $addon->id,
                'name' => $addon->name,
                'description' => $addon->description,
                'price' => (float) $addon->price,
                'weight_grams' => $addon->weight_grams,
                'stock' => $addon->isUnlimited() ? null : $addon->stock,
                'terpakai' => $addon->allocated_stock,
                'is_active' => $addon->is_active,
                'gambar' => $this->image($addon->image_path),
            ])->values()->all(),
            'kesiapan' => $this->readiness->check($event),
            'url_admin' => route('filament.admin.resources.events.edit', $event),
        ];
    }

    private function date(?Carbon $date): ?string
    {
        return $date?->format('Y-m-d H:i');
    }

    private function image(?string $path): ?string
    {
        return filled($path) ? Storage::disk('public')->url($path) : null;
    }
}
