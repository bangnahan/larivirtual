<?php

namespace App\Http\Controllers;

use App\Mcp\Support\EventImage;
use App\Models\Event;
use App\Models\EventAddon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Halaman unggah gambar dari tautan bertanda tangan yang dibuat konektor Claude.
 */
class EventImageUploadController extends Controller
{
    public function show(Request $request, Event $event, EventImage $jenis): View
    {
        $target = $this->target($request, $event, $jenis);

        return view('mcp.upload', [
            'image' => $jenis,
            'title' => $target instanceof EventAddon ? $target->name : $event->title,
            'currentUrl' => filled($target->{$jenis->column()}) ? Storage::disk('public')->url($target->{$jenis->column()}) : null,
        ]);
    }

    public function store(Request $request, Event $event, EventImage $jenis): JsonResponse|RedirectResponse
    {
        $target = $this->target($request, $event, $jenis);

        $request->validate([
            'gambar' => ['required', 'file', 'image', 'mimes:'.implode(',', $jenis->extensions()), 'max:'.$jenis->maxKilobytes(), 'dimensions:max_width=8000,max_height=8000'],
        ], [
            'gambar.required' => 'Pilih gambarnya dulu.',
            'gambar.image' => 'Berkas ini bukan gambar.',
            'gambar.mimes' => 'Format harus '.strtoupper(implode(', ', $jenis->extensions())).'.',
            'gambar.max' => 'Ukuran gambar paling besar '.($jenis->maxKilobytes() / 1024).' MB.',
            'gambar.dimensions' => 'Gambar paling besar 8000 x 8000 piksel.',
            'gambar.uploaded' => 'Gambar gagal terkirim. Ukurannya mungkin terlalu besar.',
        ]);

        // Berkas lama dibiarkan karena bisa dipakai bersama oleh event hasil salinan
        $path = $request->file('gambar')->store($jenis->directory(), 'public');
        $target->update([$jenis->column() => $path]);

        if ($request->expectsJson()) {
            return response()->json(['pesan' => $jenis->label().' terpasang.', 'url' => Storage::disk('public')->url($path)]);
        }

        return redirect()->to($request->fullUrl())->with('uploaded', true);
    }

    private function target(Request $request, Event $event, EventImage $image): Event|EventAddon
    {
        return $image === EventImage::Addon
            ? $event->addons()->findOrFail($request->integer('addon'))
            : $event;
    }
}
