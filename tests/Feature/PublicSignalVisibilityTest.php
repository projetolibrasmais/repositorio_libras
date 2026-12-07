<?php

use App\Models\Sinal;

beforeEach(function () {
    $this->withoutVite();
});

test('public signal details reject unpublished statuses', function (string $status) {
    $sinal = Sinal::create(['palavra_portugues' => 'Restrito', 'slug' => 'restrito', 'status' => $status]);

    $this->get(route('public.sinal.show', $sinal->slug))->assertNotFound();
})->with(['catalogado', 'em_validacao']);

test('public signal details show published signals and return 404 for unknown slugs', function () {
    $sinal = Sinal::create(['palavra_portugues' => 'Publicado', 'slug' => 'publicado', 'status' => 'publicado']);

    $this->get(route('public.sinal.show', $sinal->slug))->assertOk()->assertViewHas('sinal', fn ($value) => $value->is($sinal));
    $this->get(route('public.sinal.show', 'inexistente'))->assertNotFound();
});

test('public listings and autocomplete only include published signals', function () {
    foreach (['publicado', 'catalogado', 'em_validacao'] as $status) {
        Sinal::create(['palavra_portugues' => 'Teste '.$status, 'slug' => 'teste-'.$status, 'status' => $status]);
    }

    foreach (['public.sinais', 'public.catalogo'] as $route) {
        $this->get(route($route))->assertOk()->assertViewHas('sinais', fn ($sinais) => $sinais->count() === 1 && $sinais->first()->status === 'publicado');
    }

    $this->getJson(route('search.autocomplete', ['query' => 'Teste']))
        ->assertOk()->assertJsonCount(1, 'results')->assertJsonPath('results.0.title', 'Teste publicado');
});
