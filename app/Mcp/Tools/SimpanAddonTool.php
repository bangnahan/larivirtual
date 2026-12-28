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

#[Name('simpan-addon')]
#[Title('Atur add-on')]
#[Description('Menambah atau mengubah add-on/merchandise sebuah event. Sertakan id untuk mengubah dan kirim hanya kolom yang berubah. Add-on tidak bisa dihapus dari sini; matikan dengan is_active false. Foto diunggah lewat minta-tautan-unggah.')]
#[IsDestructive(false)]
class SimpanAddonTool extends EventTool
{
    public function handle(Request $request): ResponseFactory
    {
        $event = $this->findEvent($request);

        $items = $request->validate([
            'addon' => ['required', 'array', 'min:1', 'max:30'],
            'addon.*.id' => ['sometimes', 'integer'],
            'addon.*.name' => ['required_without:addon.*.id', 'string', 'max:255'],
            'addon.*.price' => ['required_without:addon.*.id', 'numeric', 'min:0', 'max:100000000'],
            'addon.*.weight_grams' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'addon.*.description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'addon.*.stock' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'addon.*.is_active' => ['sometimes', 'boolean'],
        ])['addon'];

        $this->change($event, function (Event $event) use ($items): void {
            foreach ($items as $index => $item) {
                $this->saveAddon($event, $item, "addon.{$index}");
            }
        });

        return Response::structured($this->result('Add-on tersimpan.', $event));
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function saveAddon(Event $event, array $item, string $key): void
    {
        $id = $item['id'] ?? null;
        unset($item['id']);

        if (array_key_exists('stock', $item)) {
            $item['is_unlimited'] = $item['stock'] === null;
        }

        if ($id === null) {
            if ($event->addons()->where('name', $item['name'])->exists()) {
                $this->fail($key, "Add-on \"{$item['name']}\" sudah ada. Sertakan id-nya untuk mengubah.");
            }

            $event->addons()->create($item);

            return;
        }

        $addon = $event->addons()->lockForUpdate()->find($id)
            ?? $this->fail($key, "Add-on dengan id {$id} tidak ada di event ini.");

        if (isset($item['stock']) && $item['stock'] < $addon->allocated_stock) {
            $this->fail($key, "Stok \"{$addon->name}\" tidak boleh kurang dari {$addon->allocated_stock} yang sudah terpakai.");
        }

        $addon->update($item);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event_id' => $schema->integer()->description('Id event.')->required(),
            'addon' => $schema->array()->description('Add-on yang ditambah atau diubah. Yang tidak disebut tetap seperti semula.')->items($schema->object([
                'id' => $schema->integer()->description('Isi untuk mengubah add-on yang ada.'),
                'name' => $schema->string()->description('Nama produk.'),
                'price' => $schema->number()->description('Harga dalam rupiah, tanpa titik.'),
                'weight_grams' => $schema->integer()->description('Berat dalam gram untuk ongkir. Bawaan 150.'),
                'description' => $schema->string()->description('Keterangan produk.'),
                'stock' => $schema->integer()->nullable()->description('Batas stok. Kirim null untuk tanpa batas (bawaan).'),
                'is_active' => $schema->boolean()->description('Add-on dijual. Bawaan ya.'),
            ]))->required(),
        ];
    }
}
