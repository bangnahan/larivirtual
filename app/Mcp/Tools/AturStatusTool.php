<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('atur-status')]
#[Title('Tayangkan atau tutup event')]
#[Description('Menayangkan event (published), menutup pendaftaran (registration_closed), menandai selesai (completed), atau mengembalikan ke draf (draft). Panggil HANYA bila pengguna jelas memintanya untuk event ini. Sebelum menayangkan, tunjukkan ringkasan dan hasil periksa-kesiapan.')]
#[IsDestructive(true)]
class AturStatusTool extends EventTool
{
    public function handle(Request $request): ResponseFactory
    {
        $event = $this->findEvent($request);

        $data = $request->validate([
            'status' => ['required', 'string', 'in:draft,published,registration_closed,completed'],
            'diminta_pengguna' => ['required', 'accepted'],
            'is_featured' => ['sometimes', 'boolean'],
        ], [
            'diminta_pengguna.accepted' => 'Status hanya diubah bila pengguna jelas memintanya. Tanyakan dulu ke pengguna.',
        ]);

        $this->ensureAllowed($event, $data);

        $event->update([
            'status' => $data['status'],
            'is_featured' => $data['status'] === 'draft' ? false : ($data['is_featured'] ?? $event->is_featured),
        ]);

        return Response::structured($this->result("Status event sekarang {$event->status}. {$event->registrationStatusLabel()}.", $event));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function ensureAllowed(Event $event, array $data): void
    {
        if ($data['status'] === 'published' && $event->status !== 'published') {
            $problems = $this->readiness->check($event)['wajib'];

            if ($problems !== []) {
                $this->fail('status', 'Event belum bisa ditayangkan: '.implode(' ', $problems));
            }
        }

        if ($data['status'] === 'draft' && $event->orders()->exists()) {
            $this->fail('status', 'Event ini sudah punya pesanan, jadi tidak bisa dikembalikan ke draf. Pakai registration_closed untuk menutup pendaftaran.');
        }

        if (($data['is_featured'] ?? false) && $data['status'] !== 'published') {
            $this->fail('is_featured', 'Hanya event yang tayang yang bisa disorot di beranda.');
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event_id' => $schema->integer()->description('Id event.')->required(),
            'status' => $schema->string()->enum(['draft', 'published', 'registration_closed', 'completed'])->required(),
            'diminta_pengguna' => $schema->boolean()->description('Isi true hanya bila pengguna jelas meminta perubahan status ini.')->required(),
            'is_featured' => $schema->boolean()->description('Sorot di beranda. Hanya satu event yang bisa disorot; sorotan event lain dilepas.'),
        ];
    }
}
