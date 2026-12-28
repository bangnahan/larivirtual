<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('periksa-kesiapan')]
#[Title('Periksa kesiapan event')]
#[Description('Memeriksa event sebelum ditayangkan, misalnya jadwal terbalik, harga kosong, atau banner belum ada. Daftar "wajib" menghalangi penayangan, daftar "saran" perlu ditunjukkan ke pengguna.')]
#[IsReadOnly]
class PeriksaKesiapanTool extends EventTool
{
    public function handle(Request $request): ResponseFactory
    {
        $event = $this->findEvent($request);
        $result = $this->readiness->check($event);

        return Response::structured([
            'event_id' => $event->id,
            'title' => $event->title,
            'status' => $event->status,
            'siap_tayang' => $result['wajib'] === [],
            ...$result,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['event_id' => $schema->integer()->description('Id event dari daftar-event.')->required()];
    }
}
