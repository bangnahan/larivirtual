<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use App\Models\JerseySize;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('simpan-ukuran-jersey')]
#[Title('Atur ukuran jersey')]
#[Description('Menambah atau mengubah ukuran jersey sebuah event: stok, ukuran dalam cm, dan biaya tambahan ukuran besar. Ukuran dikenali dari size_name dan gender_type. Ukuran hanya bisa dihapus pada event draf yang belum punya peserta.')]
#[IsDestructive(true)]
class SimpanUkuranJerseyTool extends EventTool
{
    private const SIZES = ['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL', '5XL'];

    public function handle(Request $request): ResponseFactory
    {
        $event = $this->findEvent($request);

        $items = $request->validate([
            'ukuran' => ['required', 'array', 'min:1', 'max:30'],
            'ukuran.*.size_name' => ['required', 'string', 'in:'.implode(',', self::SIZES)],
            'ukuran.*.gender_type' => ['sometimes', 'string', 'in:unisex,male,female'],
            'ukuran.*.chest_width_cm' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:200'],
            'ukuran.*.body_length_cm' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:200'],
            'ukuran.*.surcharge' => ['sometimes', 'numeric', 'min:0', 'max:10000000'],
            'ukuran.*.stock' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'ukuran.*.hapus' => ['sometimes', 'boolean'],
        ])['ukuran'];

        $this->change($event, function (Event $event) use ($items): void {
            foreach ($items as $index => $item) {
                $this->saveSize($event, $item, "ukuran.{$index}");
            }
        });

        return Response::structured($this->result('Ukuran jersey tersimpan.', $event));
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function saveSize(Event $event, array $item, string $key): void
    {
        $delete = $item['hapus'] ?? false;
        unset($item['hapus']);

        $identity = ['size_name' => $item['size_name'], 'gender_type' => $item['gender_type'] ?? 'unisex'];
        $size = $event->jerseySizes()->where($identity)->lockForUpdate()->first();

        if ($delete) {
            $this->deleteSize($event, $size, $key);

            return;
        }

        if (array_key_exists('stock', $item)) {
            $item['is_unlimited'] = $item['stock'] === null;

            if ($size !== null && $item['stock'] !== null && $item['stock'] < $size->allocated_stock) {
                $this->fail($key, "Stok {$size->size_name} tidak boleh kurang dari {$size->allocated_stock} yang sudah terpakai.");
            }
        }

        $size === null
            ? $event->jerseySizes()->create([...$item, ...$identity])
            : $size->update($item);
    }

    private function deleteSize(Event $event, ?JerseySize $size, string $key): void
    {
        if ($size === null) {
            $this->fail($key, 'Ukuran yang ingin dihapus tidak ada di event ini.');
        }

        if ($event->status !== 'draft' || $size->participants()->exists()) {
            $this->fail($key, 'Ukuran hanya bisa dihapus pada event draf yang belum punya peserta. Batasi stoknya, atau hapus lewat panel admin.');
        }

        $size->delete();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event_id' => $schema->integer()->description('Id event.')->required(),
            'ukuran' => $schema->array()->description('Ukuran yang ditambah, diubah, atau dihapus. Yang tidak disebut tetap seperti semula.')->items($schema->object([
                'size_name' => $schema->string()->enum(self::SIZES)->required(),
                'gender_type' => $schema->string()->enum(['unisex', 'male', 'female'])->description('Bawaan unisex.'),
                'chest_width_cm' => $schema->integer()->description('Lebar dada dalam cm.'),
                'body_length_cm' => $schema->integer()->description('Panjang baju dalam cm.'),
                'surcharge' => $schema->number()->description('Biaya tambahan dalam rupiah, misalnya 10000 untuk 4XL.'),
                'stock' => $schema->integer()->nullable()->description('Batas stok. Kirim null untuk tanpa batas.'),
                'hapus' => $schema->boolean()->description('Hapus ukuran ini dari event draf.'),
            ]))->required(),
        ];
    }
}
