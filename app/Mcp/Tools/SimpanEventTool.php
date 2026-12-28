<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('simpan-event')]
#[Title('Buat atau ubah event')]
#[Description('Membuat event baru sebagai draf (tanpa event_id), atau mengubah event yang ada (dengan event_id; kirim hanya kolom yang berubah). Tidak bisa mengubah status; pakai atur-status. Event baru otomatis mendapat ukuran jersey XS sampai 5XL.')]
#[IsDestructive(false)]
class SimpanEventTool extends EventTool
{
    private const DEFAULT_WAIVER = 'Dengan ini saya menyatakan bahwa saya dalam kondisi fisik yang sehat dan siap mengikuti lomba lari ini. Saya membebaskan panitia penyelenggara dan platform tiket dari segala tuntutan atas cedera atau gangguan kesehatan selama perlombaan.';

    public function handle(Request $request): ResponseFactory
    {
        $event = $request->get('event_id') === null ? null : $this->findEvent($request);
        $required = $event === null ? 'required' : 'sometimes';

        $data = $request->validate([
            'title' => [$required, 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('events', 'slug')->ignore($event)],
            'organizer_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'short_description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'submission_mode' => ['sometimes', 'string', 'in:CUMULATIVE,SINGLE'],
            'event_start_date' => [$required, 'date_format:Y-m-d H:i,Y-m-d\\TH:i'],
            'event_end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d H:i,Y-m-d\\TH:i'],
            'registration_open_date' => [$required, 'date_format:Y-m-d H:i,Y-m-d\\TH:i'],
            'registration_close_date' => [$required, 'date_format:Y-m-d H:i,Y-m-d\\TH:i'],
            'race_location_name' => [$required, 'string', 'max:255'],
            'race_location_address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'race_location_map_url' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'racepack_delivery_start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'racepack_delivery_end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'racepack_delivery_schedule' => ['sometimes', 'nullable', 'string', 'max:255'],
            'racepack_delivery_notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'auto_assign_bib' => ['sometimes', 'boolean'],
            'waiver_content' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'status' => ['prohibited'],
        ], [
            'status.prohibited' => 'Status tidak bisa diubah di sini. Pakai atur-status setelah pengguna jelas meminta.',
            'slug.regex' => 'Slug hanya boleh berisi huruf kecil, angka, dan tanda hubung.',
            'slug.unique' => 'Slug ini sudah dipakai event lain.',
        ]);

        if ($event === null) {
            return Response::structured($this->result('Event baru tersimpan sebagai draf.', $this->create($data)));
        }

        $notes = isset($data['slug']) && $data['slug'] !== $event->slug
            ? ['Alamat halaman event berubah. Tautan lama tidak lagi berfungsi.']
            : [];

        $this->change($event, function (Event $event) use ($data): void {
            // Halaman publik mendahulukan race_*_date bila terisi, jadi jaga agar tetap sama
            foreach (['start', 'end'] as $edge) {
                if (array_key_exists("event_{$edge}_date", $data) && $event->{"race_{$edge}_date"} !== null) {
                    $data["race_{$edge}_date"] = $data["event_{$edge}_date"];
                }
            }

            $event->update($data);
        });

        return Response::structured($this->result('Perubahan event tersimpan.', $event, $notes));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function create(array $data): Event
    {
        $data['slug'] ??= Str::slug($data['title']);

        if ($data['slug'] === '' || Event::where('slug', $data['slug'])->exists()) {
            $this->fail('slug', "Alamat \"{$data['slug']}\" sudah dipakai atau kosong. Periksa daftar-event agar tidak membuat event ganda, atau kirim slug lain.");
        }

        return Event::create([
            'waiver_content' => self::DEFAULT_WAIVER,
            'auto_assign_bib' => true,
            ...$data,
            'status' => 'draft',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event_id' => $schema->integer()->description('Isi untuk mengubah event yang ada. Kosongkan untuk membuat event baru.'),
            'title' => $schema->string()->description('Nama event. Wajib untuk event baru.'),
            'slug' => $schema->string()->description('Alamat halaman, misalnya "flores-virtual-run". Dibuat dari nama bila kosong.'),
            'organizer_name' => $schema->string()->description('Nama penyelenggara yang tampil ke publik.'),
            'short_description' => $schema->string()->description('Ringkasan untuk kartu beranda dan halaman pendaftaran.'),
            'submission_mode' => $schema->string()->enum(['CUMULATIVE', 'SINGLE'])->description('CUMULATIVE: jarak boleh dicicil. SINGLE: sekali lari.'),
            'event_start_date' => $schema->string()->description('Mulai lomba, format YYYY-MM-DD HH:MM waktu WIB. Wajib untuk event baru.'),
            'event_end_date' => $schema->string()->description('Selesai lomba, format YYYY-MM-DD HH:MM WIB.'),
            'registration_open_date' => $schema->string()->description('Pendaftaran dibuka, format YYYY-MM-DD HH:MM WIB. Wajib untuk event baru.'),
            'registration_close_date' => $schema->string()->description('Pendaftaran ditutup, format YYYY-MM-DD HH:MM WIB. Wajib untuk event baru.'),
            'race_location_name' => $schema->string()->description('Nama lokasi lomba atau garis start. Wajib untuk event baru.'),
            'race_location_address' => $schema->string()->description('Alamat lengkap lokasi.'),
            'race_location_map_url' => $schema->string()->description('Tautan Google Maps.'),
            'racepack_delivery_start_date' => $schema->string()->description('Mulai pengiriman race pack, format YYYY-MM-DD. Wajib sebelum tayang.'),
            'racepack_delivery_end_date' => $schema->string()->description('Selesai pengiriman race pack, format YYYY-MM-DD.'),
            'racepack_delivery_schedule' => $schema->string()->description('Teks jadwal khusus. Bila diisi, teks ini menggantikan tanggal pengiriman di tiket.'),
            'racepack_delivery_notes' => $schema->string()->description('Catatan pengiriman.'),
            'auto_assign_bib' => $schema->boolean()->description('Terbitkan nomor BIB otomatis saat lunas. Bawaan: ya.'),
            'waiver_content' => $schema->string()->description('Pernyataan pelepasan tanggung jawab. Ada teks bawaan bila kosong.'),
        ];
    }
}
