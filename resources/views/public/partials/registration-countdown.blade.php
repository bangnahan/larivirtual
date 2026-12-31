<!-- Hitung mundur pembukaan pendaftaran; halaman dimuat ulang sendiri saat waktunya tiba -->
<section id="registration-countdown" class="mb-10 rounded-2xl sm:rounded-3xl bg-slate-900 text-white p-6 sm:p-8 text-center shadow-xl">
    <h2 class="text-base sm:text-lg font-extrabold">Pendaftaran dibuka dalam</h2>
    <div class="mt-5 grid grid-cols-4 gap-2 sm:gap-4 max-w-md mx-auto" role="timer">
        @foreach(['days' => 'Hari', 'hours' => 'Jam', 'minutes' => 'Menit', 'seconds' => 'Detik'] as $unit => $label)
            <div class="rounded-xl bg-white/10 border border-white/10 py-3 sm:py-4">
                <div data-unit="{{ $unit }}" class="text-2xl sm:text-4xl font-black tabular-nums text-orange-400">--</div>
                <div class="mt-1 text-[11px] sm:text-xs text-slate-300">{{ $label }}</div>
            </div>
        @endforeach
    </div>
    <p id="registration-countdown-note" class="mt-5 text-xs sm:text-sm text-slate-300">
        {{ $event->registration_open_date->locale('id')->translatedFormat('l, j F Y') }} pukul {{ $event->registration_open_date->format('H.i') }} WIB. Tiket langsung bisa dipilih di halaman ini.
    </p>
</section>
<script>
    (() => {
        const opensAt = {{ $event->registration_open_date->getTimestampMs() }};
        // Pakai jam server karena jam perangkat bisa meleset. Saat kembali lewat tombol Back,
        // HTML bisa berasal dari cache sehingga jam server di dalamnya sudah basi.
        const fromHistory = performance.getEntriesByType('navigation')[0]?.type === 'back_forward';
        const offset = fromHistory ? 0 : {{ now()->getTimestampMs() }} - Date.now();
        const box = document.getElementById('registration-countdown');
        const set = (unit, value) => { box.querySelector(`[data-unit="${unit}"]`).textContent = String(value).padStart(2, '0'); };
        let timer;

        const tick = () => {
            const left = Math.max(0, Math.ceil((opensAt - Date.now() - offset) / 1000));
            set('days', Math.floor(left / 86400));
            set('hours', Math.floor(left / 3600) % 24);
            set('minutes', Math.floor(left / 60) % 60);
            set('seconds', left % 60);

            if (left === 0) {
                clearInterval(timer);
                document.getElementById('registration-countdown-note').textContent = 'Membuka pendaftaran…';
                // Jeda acak supaya semua pengunjung tidak memuat ulang di detik yang sama.
                setTimeout(() => location.reload(), 300 + Math.random() * 1700);
            }
        };

        timer = setInterval(tick, 1000);
        tick();
    })();
</script>
