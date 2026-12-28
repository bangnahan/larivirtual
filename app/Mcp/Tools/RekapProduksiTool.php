<?php

namespace App\Mcp\Tools;

use App\Models\Participant;
use App\Services\ProductionPoExportService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('rekap-produksi')]
#[Title('Rekap produksi')]
#[Description('Menghitung kebutuhan produksi satu event dari pesanan lunas: medali per kategori, jersey per ukuran dan model lengan, serta add-on. Angkanya sama dengan Export PO Pabrik di panel admin.')]
#[IsReadOnly]
class RekapProduksiTool extends EventTool
{
    private const SIZE_ORDER = ['XS', 'S', 'M', 'L', 'XL', 'XXL', '2XL', '3XL', '4XL', '5XL', '6XL', '7XL'];

    public function handle(Request $request, ProductionPoExportService $production): ResponseFactory
    {
        $event = $this->findEvent($request);
        $participants = $production->paidParticipants($event);
        $counts = $production->countProduction($participants);
        $addons = $production->countAddons($event);

        $pending = Participant::whereHas('order', fn (Builder $query): Builder => $query->where('event_id', $event->id)->where('status', 'pending'))->count();

        return Response::structured([
            'event_id' => $event->id,
            'title' => $event->title,
            'pendaftaran' => $event->registrationStatusLabel(),
            'peserta_lunas' => $participants->count(),
            'peserta_menunggu_bayar' => $pending,
            'medali' => [
                'total' => array_sum($counts['medals']),
                'per_kategori' => $this->rows($counts['medals'], 'kategori'),
            ],
            'jersey_event' => $this->jerseys($counts['event_jerseys']),
            'jersey_finisher' => $this->jerseys($counts['finisher_jerseys']),
            'addon' => array_map(fn (array $addon): array => ['nama' => $addon['name'], 'jumlah' => $addon['paid_qty']], $addons),
            'catatan' => array_values(array_filter([
                'Hanya pesanan lunas yang dihitung.',
                $pending > 0 ? "Ada {$pending} peserta yang belum membayar dan belum dihitung." : null,
                $event->isRegistrationOpen() ? 'Pendaftaran masih dibuka, jadi jumlahnya masih bisa bertambah.' : null,
                isset($counts['event_jerseys']['no_size']) || isset($counts['finisher_jerseys']['no_size']) ? 'Ada peserta yang berhak mendapat jersey tetapi belum punya ukuran.' : null,
            ])),
        ]);
    }

    /**
     * @param  array<string, array<string, int>>  $matrix
     * @return array{total: int, per_ukuran: list<array<string, int|string>>}
     */
    private function jerseys(array $matrix): array
    {
        uksort($matrix, fn (string|int $a, string|int $b): int => $this->sizeRank($a) <=> $this->sizeRank($b));

        $rows = [];

        foreach ($matrix as $size => $types) {
            $rows[] = [
                'ukuran' => $size === 'no_size' ? 'Belum memilih ukuran' : (string) $size,
                'lengan_pendek' => $types['short'] ?? 0,
                'lengan_panjang' => $types['long'] ?? 0,
                'singlet' => $types['singlet'] ?? 0,
                'jumlah' => array_sum($types),
            ];
        }

        return ['total' => array_sum(array_column($rows, 'jumlah')), 'per_ukuran' => $rows];
    }

    private function sizeRank(string|int $size): int
    {
        $rank = array_search((string) $size, self::SIZE_ORDER, true);

        return $rank === false ? count(self::SIZE_ORDER) : $rank;
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array<string, int|string>>
     */
    private function rows(array $counts, string $label): array
    {
        return array_map(fn (string|int $name, int $count): array => [$label => (string) $name, 'jumlah' => $count], array_keys($counts), $counts);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['event_id' => $schema->integer()->description('Id event dari daftar-event.')->required()];
    }
}
