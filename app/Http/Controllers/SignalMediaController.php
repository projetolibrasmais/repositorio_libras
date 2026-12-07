<?php

namespace App\Http\Controllers;

use App\Models\Imagem;
use App\Models\Sinal;
use Illuminate\Support\Facades\Storage;

class SignalMediaController extends Controller
{
    public function video(Sinal $sinal)
    {
        $this->authorizeSignal($sinal);
        abort_unless($sinal->video, 404);

        return $this->file($sinal->video->url_video);
    }

    public function image(Sinal $sinal, Imagem $imagem)
    {
        $this->authorizeSignal($sinal);
        abort_unless($imagem->sinal_id === $sinal->id, 404);

        return $this->file($imagem->url_imagem);
    }

    private function authorizeSignal(Sinal $sinal): void
    {
        abort_unless($sinal->status === 'publicado' || request()->user()?->can('view_sinais'), 404);
    }

    private function file(string $path)
    {
        $disk = Storage::disk('sinais');
        abort_unless($disk->exists($path), 404);

        // No shared caching: publication status and permissions may change.
        // Sandbox also protects old SVG files moved from the public disk.
        return response()->file($disk->path($path), [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }
}
