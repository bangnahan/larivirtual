<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Hubungkan Claude - Larivirtual</title>
    @include('mcp.partials.style')
</head>
<body>
<main class="card">
    <h1>Hubungkan {{ $client->name }}</h1>
    <p>Aplikasi ini meminta akses untuk mengelola event di larivirtual.com atas nama Anda.</p>

    <dl>
        <dt>Masuk sebagai</dt>
        <dd>{{ $user->email }}</dd>
        <dt>Setelah disetujui, Anda dikirim ke</dt>
        <dd>{{ parse_url($request->query('redirect_uri', ''), PHP_URL_HOST) ?: '-' }}</dd>
    </dl>

    <ul>
        <li>Bisa membuat, mengubah, dan menayangkan event.</li>
        <li>Bisa mengubah bar pengumuman beranda.</li>
        <li>Bisa melihat ringkasan penjualan, rekap produksi, dan status pesanan.</li>
        <li>Tidak bisa melihat data pribadi peserta, mengubah pembayaran, atau menghapus event.</li>
    </ul>
    <p class="muted">Setujui hanya jika Anda sendiri yang baru saja memulai sambungan ini. Akses bisa dicabut di panel admin, menu Koneksi Claude.</p>

    <div class="actions">
        <form method="POST" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="state" value="{{ $request->query('state') }}">
            <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="secondary">Batal</button>
        </form>
        <form method="POST" action="{{ route('passport.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="state" value="{{ $request->query('state') }}">
            <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit">Setujui</button>
        </form>
    </div>
</main>
</body>
</html>
