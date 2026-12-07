<?php

use App\Models\Sinal;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('sinais');
    Storage::fake('public');
    $this->sinal = Sinal::create(['palavra_portugues' => 'Teste', 'slug' => 'teste', 'status' => 'publicado']);
    $this->sinal->video()->create(['url_video' => 'videos/test.mp4']);
    $this->image = $this->sinal->imagens()->create(['url_imagem' => 'imagens/test.png']);
    Storage::disk('sinais')->put('videos/test.mp4', 'video content');
    Storage::disk('sinais')->put('imagens/test.png', 'image content');
});

test('published media is accessible without authentication and cannot be cached publicly', function () {
    foreach ([route('sinais.video', $this->sinal), route('sinais.image', [$this->sinal, $this->image])] as $url) {
        $response = $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
        expect($response->headers->get('Content-Security-Policy'))->toContain('sandbox');
    }
});

test('unpublishing immediately prevents access through previously known media URLs', function (string $status) {
    $this->get(route('sinais.video', $this->sinal))->assertOk();
    $this->sinal->update(['status' => $status]);
    $this->get(route('sinais.video', $this->sinal))->assertNotFound();
    $this->get(route('sinais.image', [$this->sinal, $this->image]))->assertNotFound();
    Storage::disk('public')->assertMissing('videos/test.mp4');
})->with(['catalogado', 'em_validacao']);

test('private media requires view permission even for an authenticated user', function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    $user = User::factory()->create();
    $this->sinal->update(['status' => 'em_validacao']);
    $this->actingAs($user)->get(route('sinais.video', $this->sinal))->assertNotFound();
    $user->assignRole('Interprete');
    $this->get(route('sinais.video', $this->sinal))->assertOk();
    $this->get(route('sinais.image', [$this->sinal, $this->image]))->assertOk();
});

test('deleted signals and mismatched image ownership cannot expose media', function () {
    $other = Sinal::create(['palavra_portugues' => 'Other', 'slug' => 'other', 'status' => 'publicado']);
    $this->get(route('sinais.image', [$other, $this->image]))->assertNotFound();
    $this->sinal->delete();
    $this->get(route('sinais.video', $this->sinal))->assertNotFound();
    $this->get(route('sinais.image', [$this->sinal, $this->image]))->assertNotFound();
});

test('old SVG files are delivered with a restrictive sandbox', function () {
    $image = $this->sinal->imagens()->create(['url_imagem' => 'imagens/old.svg']);
    Storage::disk('sinais')->put($image->url_imagem, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $this->get(route('sinais.image', [$this->sinal, $image]))->assertOk()
        ->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'; style-src 'unsafe-inline'");
});

