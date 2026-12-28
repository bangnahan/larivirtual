<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('daftar-event')]
#[Title('Daftar event')]
#[Description('Menampilkan event beserta status, tanggal, dan sisa kuota. Termasuk event draf.')]
#[IsReadOnly]
class DaftarEventTool extends EventTool
{
    public function handle(Request $request): ResponseFactory
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:draft,published,registration_closed,completed'],
            'cari' => ['nullable', 'string', 'max:100'],
        ]);

        $events = Event::query()
            ->with('categories')
            ->when($filters['status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->when($filters['cari'] ?? null, fn (Builder $query, string $search): Builder => $query->whereLike('title', "%{$search}%"))
            ->latest('event_start_date')
            ->limit(50)
            ->get();

        return Response::structured([
            'jumlah' => $events->count(),
            'event' => $events->map($this->presenter->summary(...))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['draft', 'published', 'registration_closed', 'completed'])->description('Saring menurut status.'),
            'cari' => $schema->string()->description('Potongan nama event.'),
        ];
    }
}
