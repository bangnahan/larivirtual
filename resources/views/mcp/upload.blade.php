<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Unggah {{ $image->label() }} - Larivirtual</title>
    @include('mcp.partials.style')
</head>
<body>
<main class="card">
    <h1>Unggah {{ $image->label() }}</h1>
    <p>{{ $title }}</p>

    @if (session('uploaded'))
        <p class="notice success" role="status">Gambar terpasang. Anda bisa kembali ke Claude.</p>
    @endif

    @error('gambar')
        <p class="notice error" role="alert">{{ $message }}</p>
    @enderror

    @if ($currentUrl)
        <img src="{{ $currentUrl }}" alt="{{ $image->label() }} yang terpasang sekarang">
    @endif

    <form method="POST" action="{{ request()->fullUrl() }}" enctype="multipart/form-data">
        <label for="gambar">{{ $currentUrl ? 'Pilih gambar pengganti' : 'Pilih gambar' }}</label>
        <input id="gambar" type="file" name="gambar" accept=".{{ implode(',.', $image->extensions()) }}" required>
        <p class="muted">{{ strtoupper(implode(', ', $image->extensions())) }}, paling besar {{ $image->maxKilobytes() / 1024 }} MB. {{ $image->recommendation() }}</p>
        <button type="submit">Unggah gambar</button>
    </form>
</main>
</body>
</html>
