<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventCategory;

class EventReadinessService
{
    /**
     * Periksa kelengkapan event sebelum ditayangkan.
     *
     * `wajib` menghalangi penayangan, `saran` hanya perlu dilihat ulang.
     *
     * @return array{wajib: list<string>, saran: list<string>}
     */
    public function check(Event $event): array
    {
        $event = $event->fresh(['categories', 'jerseySizes', 'addons']) ?? $event;

        return [
            'wajib' => [...$this->scheduleProblems($event), ...$this->categoryProblems($event)],
            'saran' => $this->suggestions($event),
        ];
    }

    /**
     * @return list<string>
     */
    private function scheduleProblems(Event $event): array
    {
        $problems = [];

        if ($event->event_end_date?->lessThan($event->event_start_date)) {
            $problems[] = 'Tanggal selesai lomba lebih awal daripada tanggal mulai.';
        }

        if ($event->registration_close_date->lessThanOrEqualTo($event->registration_open_date)) {
            $problems[] = 'Pendaftaran ditutup sebelum atau tepat saat dibuka.';
        }

        if ($event->racepack_delivery_start_date === null) {
            $problems[] = 'Tanggal mulai pengiriman race pack belum diisi.';
        } elseif ($event->racepack_delivery_end_date?->lessThan($event->racepack_delivery_start_date)) {
            $problems[] = 'Tanggal selesai pengiriman race pack lebih awal daripada tanggal mulainya.';
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function categoryProblems(Event $event): array
    {
        $categories = $event->categories->where('is_active', true);

        if ($categories->isEmpty()) {
            return ['Belum ada kategori tiket yang aktif.'];
        }

        $problems = [];

        foreach ($categories as $category) {
            if ((float) $category->normal_price <= 0) {
                $problems[] = "Harga kategori \"{$category->name}\" belum diisi.";
            }

            if ((float) $category->distance_km <= 0) {
                $problems[] = "Jarak kategori \"{$category->name}\" belum diisi.";
            }

            if ($category->quota <= 0) {
                $problems[] = "Kuota kategori \"{$category->name}\" masih nol.";
            }
        }

        if ($event->jerseySizes->isEmpty() && $categories->contains(fn (EventCategory $category): bool => $this->includesAnyJersey($category))) {
            $problems[] = 'Ada paket berisi jersey, tetapi belum ada pilihan ukuran jersey.';
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function suggestions(Event $event): array
    {
        $suggestions = [];

        $emptyFields = [
            'banner_path' => 'Banner belum diunggah.',
            'short_description' => 'Ringkasan event masih kosong.',
            'event_end_date' => 'Tanggal selesai lomba belum diisi.',
            'waiver_content' => 'Pernyataan pelepasan tanggung jawab (waiver) masih kosong.',
        ];

        foreach ($emptyFields as $field => $message) {
            if (blank($event->{$field})) {
                $suggestions[] = $message;
            }
        }

        if ($event->registration_close_date->isPast()) {
            $suggestions[] = 'Tanggal penutupan pendaftaran sudah lewat, jadi peserta tidak akan bisa mendaftar.';
        }

        if ($event->event_end_date?->lessThan($event->registration_close_date)) {
            $suggestions[] = 'Pendaftaran masih dibuka setelah lomba selesai.';
        }

        if ($event->racepack_delivery_start_date?->lessThan($event->registration_close_date->copy()->startOfDay())) {
            $suggestions[] = 'Pengiriman race pack dimulai sebelum pendaftaran ditutup.';
        }

        foreach ($event->categories->where('is_active', true) as $category) {
            // Isi paket juga ditebak sistem dari nama kategori, dan tebakan itu mengalahkan pengaturannya
            if ($category->includesMedal() !== (bool) $category->includes_medal) {
                $suggestions[] = "Nama kategori \"{$category->name}\" terbaca ".($category->includesMedal() ? 'mendapat' : 'tidak mendapat').' medali, berbeda dari pengaturannya.';
            }

            if ($this->includesAnyJersey($category) !== (bool) $category->includes_jersey) {
                $suggestions[] = "Nama kategori \"{$category->name}\" terbaca ".($this->includesAnyJersey($category) ? 'mendapat' : 'tidak mendapat').' jersey, berbeda dari pengaturannya.';
            }
        }

        foreach ($event->addons->where('is_active', true) as $addon) {
            if ((float) $addon->price <= 0) {
                $suggestions[] = "Harga add-on \"{$addon->name}\" masih nol.";
            }

            if (blank($addon->image_path)) {
                $suggestions[] = "Add-on \"{$addon->name}\" belum punya foto.";
            }
        }

        return $suggestions;
    }

    private function includesAnyJersey(EventCategory $category): bool
    {
        return $category->includesEventJersey() || $category->includesFinisherJersey();
    }
}
