<?php

use App\Models\Categoria;
use App\Models\Contato;
use App\Models\Sinal;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->withoutVite();
});

test('catalog accepts a text query and returns published matching signals', function () {
    Sinal::create(['palavra_portugues' => 'Teste', 'slug' => 'teste', 'status' => 'publicado']);
    Sinal::create(['palavra_portugues' => 'Teste interno', 'slug' => 'teste-interno', 'status' => 'catalogado']);
    $this->get(route('public.catalogo', ['query' => 'Teste']))->assertOk()
        ->assertViewHas('sinais', fn ($sinais) => $sinais->count() === 1 && $sinais->first()->slug === 'teste');
});

test('public contact limits frequency and message length', function () {
    $data = ['nome' => 'Test', 'email' => 'test@example.com', 'assunto' => 'Test', 'mensagem' => 'Message'];
    $this->post(route('public.contato'), array_merge($data, ['mensagem' => str_repeat('x', 10001)]))
        ->assertSessionHasErrors('mensagem');
    for ($i = 0; $i < 4; $i++) {
        $this->post(route('public.contato'), $data)->assertSessionHasNoErrors()->assertRedirect();
    }
    $this->post(route('public.contato'), $data)->assertTooManyRequests();
    expect(Contato::count())->toBe(4);
});

test('category slug collisions are validation errors on creation and update', function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    $user = User::factory()->create();
    $user->assignRole('Administrador');
    $this->actingAs($user);
    $this->post(route('categorias.store'), ['nome' => 'A-B'])->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('categorias.store'), ['nome' => 'A B'])->assertSessionHasErrors('nome');
    $other = Categoria::create(['nome' => 'Other', 'slug' => 'other']);
    $this->put(route('categorias.update', $other), ['nome' => 'A B'])->assertSessionHasErrors('nome');
    expect($other->fresh()->nome)->toBe('Other');
});

test('category deletion accounts for signals in the trash', function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    $user = User::factory()->create();
    $user->assignRole('Administrador');
    $this->actingAs($user);
    $sinal = Sinal::create(['palavra_portugues' => 'Teste', 'slug' => 'teste']);
    $category = Categoria::create(['nome' => 'Teste', 'slug' => 'teste']);
    $sinal->categorias()->attach($category);
    $this->delete(route('sinais.destroy', $sinal))->assertRedirect();
    $this->delete(route('categorias.destroy', $category))->assertRedirect()->assertSessionHas('error');
    expect($category->fresh()->trashed())->toBeFalse();
    // A category already trashed by the old version must also be protected.
    $category->delete();
    $this->delete(route('categorias.force-delete', $category->id))->assertRedirect()->assertSessionHas('error');
    expect(Categoria::withTrashed()->find($category->id))->not->toBeNull();
    $sinal->categorias()->detach();
    $this->delete(route('categorias.force-delete', $category->id))->assertRedirect()->assertSessionHas('success');
    expect(Categoria::withTrashed()->find($category->id))->toBeNull();
});
