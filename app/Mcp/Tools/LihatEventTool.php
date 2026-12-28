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

#[Name('lihat-event')]
#[Title('Lihat event')]
#[Description('Menampilkan isi lengkap satu event: jadwal, lokasi, kategori, ukuran jersey, add-on, gambar, dan kesiapannya.')]
#[IsReadOnly]
class LihatEventTool extends EventTool
{
    public function handle(Request $request): ResponseFactory
    {
        return Response::structured($this->presenter->detail($this->findEvent($request)));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['event_id' => $schema->integer()->description('Id event dari daftar-event.')->required()];
    }
}
