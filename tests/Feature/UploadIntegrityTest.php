<?php

use App\Models\Categoria;
use App\Models\Material;
use App\Models\Sinal;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    $this->actor = User::factory()->create();
    $this->actor->assignRole('Administrador');
    $this->actingAs($this->actor);
    $this->withoutVite();
    Storage::fake('public');
    Storage::fake('sinais');
});

function signalPayload(array $extra = []): array
{
    return array_merge([
        'palavra_portugues' => 'Teste', 'definicao' => 'Teste', 'config_mao' => 'Teste',
        'ponto_articulacao' => 'Teste', 'orientacao_palma_mao' => 'Teste', 'movimento' => 'Teste',
        'expressao_nao_manual' => 'Teste', 'contexto_utilizacao' => 'Teste', 'status' => 'em_validacao',
        'categorias' => [Categoria::firstOrCreate(['nome' => 'Teste'], ['slug' => 'teste'])->id],
    ], $extra);
}

test('materials with repeated titles retain independent files', function () {
    foreach (['First document', 'Second document'] as $content) {
        $this->post(route('materiais.store'), [
            'titulo' => 'Manual', 'arquivo' => UploadedFile::fake()->createWithContent('manual.txt', $content),
        ])->assertSessionHasNoErrors()->assertRedirect();
    }
    [$first, $second] = Material::all()->all();
    expect($first->arquivo_path)->not->toBe($second->arquivo_path);
    expect(Storage::disk('public')->get($first->arquivo_path))->toBe('First document');
    $this->delete(route('materiais.force-delete', $second->id))->assertRedirect();
    Storage::disk('public')->assertExists($first->arquivo_path);
    Storage::disk('public')->assertMissing($second->arquivo_path);
});

test('deleting legacy materials sharing a path preserves the remaining document', function () {
    $first = Material::create(['titulo' => 'First', 'arquivo_path' => 'materiais/shared.txt']);
    $second = Material::create(['titulo' => 'Second', 'arquivo_path' => $first->arquivo_path]);
    Storage::disk('public')->put($first->arquivo_path, 'shared');
    $this->delete(route('materiais.force-delete', $second->id))->assertRedirect();
    Storage::disk('public')->assertExists($first->arquivo_path);
});

test('signal rename collisions are rejected before either video is touched', function () {
    $first = Sinal::create(['palavra_portugues' => 'Primeiro', 'slug' => 'primeiro']);
    $second = Sinal::create(['palavra_portugues' => 'Segundo', 'slug' => 'segundo']);
    foreach ([$first, $second] as $sinal) {
        $sinal->video()->create(['url_video' => 'videos/'.$sinal->slug.'.mp4']);
        Storage::disk('sinais')->put('videos/'.$sinal->slug.'.mp4', $sinal->slug);
    }
    $this->put(route('sinais.update', $second), signalPayload([
        'palavra_portugues' => 'Primeiro', 'video' => UploadedFile::fake()->create('new.mp4', 1, 'video/mp4'),
    ]))->assertSessionHasErrors('palavra_portugues');
    expect(Storage::disk('sinais')->get('videos/primeiro.mp4'))->toBe('primeiro');
    expect(Storage::disk('sinais')->get('videos/segundo.mp4'))->toBe('segundo');
    expect($second->fresh()->video->url_video)->toBe('videos/segundo.mp4');
});

test('accepted video formats save successfully and replace the old file', function ($extension, $mime) {
    $sinal = Sinal::create(['palavra_portugues' => 'Teste', 'slug' => 'teste']);
    $sinal->video()->create(['url_video' => 'videos/old.mp4']);
    Storage::disk('sinais')->put('videos/old.mp4', 'old');
    $this->put(route('sinais.update', $sinal), signalPayload([
        'video' => UploadedFile::fake()->create('video.'.$extension, 1, $mime),
    ]))->assertSessionHasNoErrors()->assertRedirect();
    $path = $sinal->fresh()->video->url_video;
    expect($path)->toEndWith('.'.$extension)->not->toBe('videos/old.mp4');
    Storage::disk('sinais')->assertExists($path);
    Storage::disk('sinais')->assertMissing('videos/old.mp4');
})->with([['mp4', 'video/mp4'], ['wmv', 'video/x-ms-wmv'], ['mov', 'video/quicktime'], ['avi', 'video/x-msvideo']]);

test('database failure rolls back a replacement and removes newly staged files', function () {
    $sinal = Sinal::create(['palavra_portugues' => 'Teste', 'slug' => 'teste']);
    $sinal->video()->create(['url_video' => 'videos/old.mp4']);
    Storage::disk('sinais')->put('videos/old.mp4', 'original');
    Event::listen('eloquent.creating: App\Models\Imagem', fn () => throw new RuntimeException('Simulated database failure'));
    $this->withoutExceptionHandling();
    expect(fn () => $this->put(route('sinais.update', $sinal), signalPayload([
        'video' => UploadedFile::fake()->create('video.mp4', 1, 'video/mp4'),
        'imagens' => [UploadedFile::fake()->image('image.png')],
    ])))->toThrow(RuntimeException::class);
    expect($sinal->fresh()->video->url_video)->toBe('videos/old.mp4');
    expect(Storage::disk('sinais')->get('videos/old.mp4'))->toBe('original');
    expect(Storage::disk('sinais')->allFiles())->toBe(['videos/old.mp4']);
});

test('storage failure preserves the original video and returns a validation error', function () {
    $sinal = Sinal::create(['palavra_portugues' => 'Teste', 'slug' => 'teste']);
    $sinal->video()->create(['url_video' => 'videos/old.mp4']);
    $disk = Storage::disk('sinais');
    $disk->put('videos/old.mp4', 'original');
    $mock = Mockery::mock($disk);
    $mock->shouldReceive('putFileAs')->once()->andThrow(new RuntimeException('Disk full'));
    Storage::set('sinais', $mock);
    $this->put(route('sinais.update', $sinal), signalPayload([
        'video' => UploadedFile::fake()->create('video.mp4', 1, 'video/mp4'),
    ]))->assertSessionHasErrors('video');
    expect($sinal->fresh()->video->url_video)->toBe('videos/old.mp4');
    expect($disk->get('videos/old.mp4'))->toBe('original');
});

test('image count and per-file limits are enforced before saving', function () {
    $sinal = Sinal::create(['palavra_portugues' => 'Teste', 'slug' => 'teste']);
    $images = array_map(fn ($i) => UploadedFile::fake()->image('image'.$i.'.png'), range(1, 20));
    $this->put(route('sinais.update', $sinal), signalPayload(['imagens' => $images]))
        ->assertSessionHasErrors('imagens');
    expect($sinal->fresh()->imagens)->toHaveCount(0);
    $this->get(route('sinais.edit', $sinal))->assertOk()->assertSee('Tamanho máximo: 5MB', false);
});

test('material database failure leaves the original document intact', function () {
    $material = Material::create(['titulo' => 'Old', 'arquivo_path' => 'materiais/old.txt']);
    Storage::disk('public')->put($material->arquivo_path, 'original');
    Event::listen('eloquent.updating: App\Models\Material', fn () => throw new RuntimeException('Simulated database failure'));
    $this->withoutExceptionHandling();
    expect(fn () => $this->put(route('materiais.update', $material), [
        'titulo' => 'New', 'arquivo' => UploadedFile::fake()->createWithContent('new.txt', 'new'),
    ]))->toThrow(RuntimeException::class);
    expect($material->fresh()->arquivo_path)->toBe('materiais/old.txt');
    expect(Storage::disk('public')->allFiles())->toBe(['materiais/old.txt']);
    expect(Storage::disk('public')->get($material->arquivo_path))->toBe('original');
});

test('SVG and oversized images are rejected while five MiB images are accepted', function () {
    $sinal = Sinal::create(['palavra_portugues' => 'Teste', 'slug' => 'teste']);
    $this->put(route('sinais.update', $sinal), signalPayload([
        'imagens' => [UploadedFile::fake()->createWithContent('image.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
    ]))->assertSessionHasErrors('imagens.0');
    $this->put(route('sinais.update', $sinal), signalPayload([
        'imagens' => [UploadedFile::fake()->create('large.png', 5121, 'image/png')],
    ]))->assertSessionHasErrors('imagens.0');
    $this->put(route('sinais.update', $sinal), signalPayload([
        'imagens' => [UploadedFile::fake()->create('valid.png', 5120, 'image/png')],
    ]))->assertSessionHasNoErrors()->assertRedirect();
    expect($sinal->fresh()->imagens)->toHaveCount(1);
});
