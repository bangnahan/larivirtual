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

#[Name('simpan-kategori')]
#[Title('Atur kategori tiket')]
#[Description('Menambah atau mengubah kategori/paket tiket sebuah event. Sertakan id untuk mengubah dan kirim hanya kolom yang berubah. Kategori tidak bisa dihapus dari sini; matikan dengan is_active false.')]
#[IsDestructive(false)]
class SimpanKategoriTool extends EventTool
{
    public function handle(Request $request): ResponseFactory
    {
        $event = $this->findEvent($request);

        $items = $request->validate([
            'kategori' => ['required', 'array', 'min:1', 'max:30'],
            'kategori.*.id' => ['sometimes', 'integer'],
            'kategori.*.name' => ['required_without:kategori.*.id', 'string', 'max:255'],
            'kategori.*.distance_km' => ['required_without:kategori.*.id', 'numeric', 'gt:0', 'max:9999'],
            'kategori.*.normal_price' => ['required_without:kategori.*.id', 'numeric', 'min:0', 'max:100000000'],
            'kategori.*.quota' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'kategori.*.bib_prefix' => ['sometimes', 'nullable', 'string', 'max:10'],
            'kategori.*.bib_start_number' => ['sometimes', 'integer', 'min:1', 'max:99999999'],
            'kategori.*.includes_jersey' => ['sometimes', 'boolean'],
            'kategori.*.includes_medal' => ['sometimes', 'boolean'],
            'kategori.*.is_active' => ['sometimes', 'boolean'],
        ])['kategori'];

        $this->change($event, function (Event $event) use ($items): void {
            foreach ($items as $index => $item) {
                $this->saveCategory($event, $item, "kategori.{$index}");
            }
        });

        return Response::structured($this->result('Kategori tiket tersimpan.', $event));
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function saveCategory(Event $event, array $item, string $key): void
    {
        $id = $item['id'] ?? null;
        unset($item['id']);

        if ($id === null) {
            if ($event->categories()->where('name', $item['name'])->exists()) {
                $this->fail($key, "Kategori \"{$item['name']}\" sudah ada. Sertakan id-nya untuk mengubah.");
            }

            $event->categories()->create($item);

            return;
        }

        $category = $event->categories()->lockForUpdate()->find($id)
            ?? $this->fail($key, "Kategori dengan id {$id} tidak ada di event ini.");

        if (isset($item['quota']) && $item['quota'] < $category->slots_taken) {
            $this->fail($key, "Kuota \"{$category->name}\" tidak boleh kurang dari {$category->slots_taken} tiket yang sudah terisi.");
        }

        $category->update($item);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event_id' => $schema->integer()->description('Id event.')->required(),
            'kategori' => $schema->array()->description('Kategori yang ditambah atau diubah. Yang tidak disebut tetap seperti semula.')->items($schema->object([
                'id' => $schema->integer()->description('Isi untuk mengubah kategori yang ada.'),
                'name' => $schema->string()->description('Nama paket. Kata seperti "lengkap", "medali only", atau "jersey finisher only" ikut menentukan isi paket di laporan produksi.'),
                'distance_km' => $schema->number()->description('Jarak dalam kilometer.'),
                'normal_price' => $schema->number()->description('Harga dalam rupiah, tanpa titik.'),
                'quota' => $schema->integer()->description('Jumlah tiket. Bawaan 500.'),
                'bib_prefix' => $schema->string()->description('Awalan nomor BIB, paling banyak 10 huruf. Kosongkan untuk angka saja.'),
                'bib_start_number' => $schema->integer()->description('Nomor BIB pertama. Bawaan 1001.'),
                'includes_jersey' => $schema->boolean()->description('Paket mendapat jersey. Bawaan ya.'),
                'includes_medal' => $schema->boolean()->description('Paket mendapat medali. Bawaan ya.'),
                'is_active' => $schema->boolean()->description('Kategori dijual. Bawaan ya.'),
            ]))->required(),
        ];
    }
}
