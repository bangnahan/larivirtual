<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('salin-event')]
#[Title('Salin event lama')]
#[Description('Membuat event draf baru dari event lama. Kategori, ukuran jersey, add-on, deskripsi, lokasi, dan waiver ikut tersalin dengan jumlah terisi kembali nol. Banner, latar E-BIB, latar sertifikat, dan pengaturan Meta tidak ikut.')]
#[IsDestructive(false)]
class SalinEventTool extends EventTool
{
    /** Kolom selain ini sengaja tidak disalin, termasuk status, sorotan, gambar, dan kunci Meta. */
    private const COPIED_COLUMNS = [
        'organizer_id', 'organizer_name', 'activity_type', 'submission_mode', 'short_description', 'full_description',
        'race_location_name', 'race_location_address', 'race_location_map_url', 'racepack_delivery_notes',
        'terms_and_conditions', 'waiver_content', 'auto_assign_bib', 'ebib_layout_config',
    ];

    public function handle(Request $request): ResponseFactory
    {
        $source = $this->findEvent($request);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
            'event_start_date' => ['required', 'date_format:Y-m-d H:i,Y-m-d\\TH:i'],
            'event_end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d H:i,Y-m-d\\TH:i'],
            'registration_open_date' => ['required', 'date_format:Y-m-d H:i,Y-m-d\\TH:i'],
            'registration_close_date' => ['required', 'date_format:Y-m-d H:i,Y-m-d\\TH:i'],
            'racepack_delivery_start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'racepack_delivery_end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        $data['slug'] ??= Str::slug($data['title']);

        if ($data['slug'] === '' || Event::where('slug', $data['slug'])->exists()) {
            $this->fail('slug', "Alamat \"{$data['slug']}\" sudah dipakai atau kosong. Pakai nama atau slug lain.");
        }

        $copy = DB::transaction(fn (): Event => $this->copy($source, $data));

        return Response::structured($this->result("Salinan \"{$source->title}\" tersimpan sebagai draf.", $copy, [
            'Periksa deskripsi, catatan, dan nama kategori: teksnya masih dari event lama dan bisa menyebut nama atau tanggal lama.',
            'Unggah banner, latar E-BIB, dan latar sertifikat yang baru.',
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function copy(Event $source, array $data): Event
    {
        $copy = Event::create([
            ...$source->only(self::COPIED_COLUMNS),
            ...$data,
            'status' => 'draft',
        ]);

        // Event baru otomatis diberi ukuran standar; ganti dengan ukuran event asal
        $copy->jerseySizes()->delete();

        foreach ($source->jerseySizes as $size) {
            $copy->jerseySizes()->save($size->replicate()->fill(['allocated_stock' => 0]));
        }

        foreach ($source->addons as $addon) {
            $copy->addons()->save($addon->replicate()->fill(['allocated_stock' => 0]));
        }

        $categoryIds = [];

        foreach ($source->categories as $category) {
            $newCategory = $category->replicate()->fill([
                'slots_taken' => 0,
                'early_bird_price' => null,
                'early_bird_end_date' => null,
            ]);
            $copy->categories()->save($newCategory);
            $categoryIds[$category->id] = $newCategory->id;
        }

        foreach ($source->customFields as $field) {
            $copy->customFields()->save($field->replicate()->fill([
                'event_category_id' => $categoryIds[$field->event_category_id] ?? null,
            ]));
        }

        return $copy;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event_id' => $schema->integer()->description('Id event lama yang disalin.')->required(),
            'title' => $schema->string()->description('Nama event baru.')->required(),
            'slug' => $schema->string()->description('Alamat halaman baru. Dibuat dari nama bila kosong.'),
            'event_start_date' => $schema->string()->description('Mulai lomba, format YYYY-MM-DD HH:MM WIB.')->required(),
            'event_end_date' => $schema->string()->description('Selesai lomba, format YYYY-MM-DD HH:MM WIB.'),
            'registration_open_date' => $schema->string()->description('Pendaftaran dibuka, format YYYY-MM-DD HH:MM WIB.')->required(),
            'registration_close_date' => $schema->string()->description('Pendaftaran ditutup, format YYYY-MM-DD HH:MM WIB.')->required(),
            'racepack_delivery_start_date' => $schema->string()->description('Mulai pengiriman race pack, format YYYY-MM-DD. Wajib sebelum tayang.'),
            'racepack_delivery_end_date' => $schema->string()->description('Selesai pengiriman race pack, format YYYY-MM-DD.'),
        ];
    }
}
