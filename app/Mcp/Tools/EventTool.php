<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\EventPresenter;
use App\Models\Event;
use App\Services\EventReadinessService;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;

abstract class EventTool extends Tool
{
    public function __construct(
        protected EventPresenter $presenter,
        protected EventReadinessService $readiness,
    ) {}

    protected function findEvent(Request $request, string $key = 'event_id'): Event
    {
        $id = $request->validate([$key => ['required', 'integer']])[$key];

        return Event::find($id) ?? $this->fail($key, "Event dengan id {$id} tidak ditemukan. Lihat id yang benar lewat daftar-event.");
    }

    /**
     * Jalankan perubahan dalam satu transaksi. Pada event yang sudah tayang, perubahan
     * yang menimbulkan masalah wajib baru dibatalkan.
     */
    protected function change(Event $event, Closure $callback): Event
    {
        DB::transaction(function () use ($event, $callback): void {
            $before = $event->status === 'published' ? $this->readiness->check($event)['wajib'] : null;

            $callback($event);

            if ($before === null) {
                return;
            }

            $newProblems = array_diff($this->readiness->check($event)['wajib'], $before);

            if ($newProblems !== []) {
                $this->fail('event_id', 'Event ini sedang tayang, jadi perubahan dibatalkan: '.implode(' ', $newProblems));
            }
        });

        return $event;
    }

    /**
     * @param  list<string>  $notes
     * @return array<string, mixed>
     */
    protected function result(string $message, Event $event, array $notes = []): array
    {
        if ($event->status !== 'draft') {
            $notes[] = 'Event ini tidak berstatus draf, jadi perubahan langsung terlihat pengunjung.';
        }

        return ['pesan' => $message, 'catatan' => $notes, 'event' => $this->presenter->detail($event)];
    }

    protected function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
