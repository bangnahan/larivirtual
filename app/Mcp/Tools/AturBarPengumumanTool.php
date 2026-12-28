<?php

namespace App\Mcp\Tools;

use App\Models\SiteSetting;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('atur-bar-pengumuman')]
#[Title('Atur bar pengumuman beranda')]
#[Description('Mengubah bar pengumuman di atas beranda. Perubahan LANGSUNG tayang, jadi pastikan pengguna setuju dengan teksnya. Panggil tanpa isian untuk melihat isinya sekarang.')]
#[IsDestructive(false)]
class AturBarPengumumanTool extends Tool
{
    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'aktif' => ['sometimes', 'boolean'],
            'label' => ['sometimes', 'string', 'max:20', 'not_regex:/[<>]/'],
            'pesan' => ['sometimes', 'string', 'max:300', 'not_regex:/[<>]/'],
            'teks_tombol' => ['sometimes', 'nullable', 'string', 'max:50', 'not_regex:/[<>]/'],
            'tautan_tombol' => ['sometimes', 'nullable', 'string', 'max:255', 'regex:~^(/(?!/)|https://)\S*$~'],
        ], [
            'not_regex' => 'Tulis teks biasa tanpa kode HTML.',
            'tautan_tombol.regex' => 'Tautan harus diawali "/" (halaman di situs ini) atau "https://".',
        ]);

        $before = $this->current();
        $keys = ['aktif' => 'top_bar_enabled', 'label' => 'top_bar_badge', 'pesan' => 'top_bar_message', 'teks_tombol' => 'top_bar_button_text', 'tautan_tombol' => 'top_bar_button_url'];

        foreach ($data as $field => $value) {
            SiteSetting::set($keys[$field], $field === 'aktif' ? ($value ? '1' : '0') : (string) $value);
        }

        return Response::structured($data === []
            ? ['pesan' => 'Isi bar pengumuman sekarang.', 'sekarang' => $before]
            : ['pesan' => 'Bar pengumuman diperbarui dan sudah tayang.', 'sebelumnya' => $before, 'sekarang' => $this->current()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function current(): array
    {
        return [
            'aktif' => (bool) SiteSetting::get('top_bar_enabled', true),
            'label' => SiteSetting::get('top_bar_badge'),
            'pesan' => SiteSetting::get('top_bar_message'),
            'teks_tombol' => SiteSetting::get('top_bar_button_text'),
            'tautan_tombol' => SiteSetting::get('top_bar_button_url'),
        ];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'aktif' => $schema->boolean()->description('Tampilkan bar.'),
            'label' => $schema->string()->description('Label kecil berkedip, misalnya "INFO". Paling banyak 20 huruf.'),
            'pesan' => $schema->string()->description('Teks pengumuman. Paling banyak 300 huruf.'),
            'teks_tombol' => $schema->string()->description('Teks tombol di kanan.'),
            'tautan_tombol' => $schema->string()->description('Tautan tombol, misalnya "/events/flores/register".'),
        ];
    }
}
