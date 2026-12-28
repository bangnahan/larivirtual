<x-filament-panels::page>
    <x-filament::section heading="Alamat konektor">
        <p class="text-sm text-gray-600 dark:text-gray-400">
            Di claude.ai, buka Settings, pilih Connectors, lalu tambahkan konektor khusus dengan alamat ini. Hanya superadmin yang bisa menyetujui sambungan.
        </p>
        <code class="mt-3 block break-all rounded-lg bg-gray-100 p-3 text-sm dark:bg-gray-800">{{ url('/mcp') }}</code>
    </x-filament::section>

    <x-filament::section heading="Sambungan aktif">
        @forelse ($this->getConnections() as $connection)
            <div class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="connection-{{ $connection['id'] }}">
                <div>
                    <p class="font-medium">{{ $connection['name'] }}</p>
                    <p class="text-sm text-gray-600 dark:text-gray-400">{{ $connection['user'] }}, terakhir diperbarui {{ $connection['last_used'] }}</p>
                </div>
                {{ ($this->revokeAction)(['client' => $connection['id']]) }}
            </div>
        @empty
            <p class="text-sm text-gray-600 dark:text-gray-400">Belum ada sambungan.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
