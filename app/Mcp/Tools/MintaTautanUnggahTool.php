<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\EventImage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('minta-tautan-unggah')]
#[Title('Minta tautan unggah gambar')]
#[Description('Membuat tautan unggah untuk satu gambar event, berlaku 30 menit. Berikan tautannya ke pengguna untuk dibuka di browser atau ponsel. Gambar langsung terpasang dan menggantikan gambar lama. Berkas di komputer bisa dikirim sendiri: curl -H "Accept: application/json" -F "gambar=@berkas.jpg" "TAUTAN".')]
#[IsDestructive(false)]
class MintaTautanUnggahTool extends EventTool
{
    private const VALID_MINUTES = 30;

    public function handle(Request $request): ResponseFactory
    {
        $event = $this->findEvent($request);

        $data = $request->validate([
            'jenis' => ['required', Rule::enum(EventImage::class)],
            'addon_id' => ['required_if:jenis,'.EventImage::Addon->value, 'nullable', 'integer'],
        ]);

        $image = EventImage::from($data['jenis']);
        $parameters = ['event' => $event->id, 'jenis' => $image->value];

        if ($image === EventImage::Addon) {
            $addon = $event->addons()->find($data['addon_id'])
                ?? $this->fail('addon_id', 'Add-on itu tidak ada di event ini.');
            $parameters['addon'] = $addon->id;
        }

        $expiresAt = now()->addMinutes(self::VALID_MINUTES);

        return Response::structured([
            'tautan' => URL::temporarySignedRoute('mcp.upload.show', $expiresAt, $parameters),
            'untuk' => $image->label().' - '.($addon->name ?? $event->title),
            'berlaku_sampai' => $expiresAt->format('Y-m-d H:i').' WIB',
            'ketentuan' => strtoupper(implode(', ', $image->extensions())).', paling besar '.($image->maxKilobytes() / 1024).' MB. '.$image->recommendation(),
            'catatan' => $event->status === 'draft' ? [] : ['Event ini tidak berstatus draf, jadi gambar baru langsung terlihat pengunjung.'],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event_id' => $schema->integer()->description('Id event.')->required(),
            'jenis' => $schema->string()->enum(array_column(EventImage::cases(), 'value'))->description('Gambar yang akan diunggah.')->required(),
            'addon_id' => $schema->integer()->description('Wajib untuk foto-addon.'),
        ];
    }
}
