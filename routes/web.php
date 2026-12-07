<?php

use App\Http\Controllers\ApplicationLogController;
use App\Http\Controllers\CategoriaController;
use App\Http\Controllers\ContatoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SignalMediaController;
use App\Http\Controllers\SinalController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Locale switcher
Route::get('/locale/{locale}', function ($locale) {
    if (in_array($locale, ['pt_BR', 'en', 'es'])) {
        session(['locale' => $locale]);
    }

    return redirect()->back();
})->name('locale.switch');

// Public Routes
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/sobre', [HomeController::class, 'about'])->name('public.about');

Route::get('/sinais', [HomeController::class, 'sinais'])->name('public.sinais');
Route::get('/sinal/{slug}', [HomeController::class, 'sinalDetail'])->name('public.sinal.show');
Route::get('/sinal-media/{sinal}/video', [SignalMediaController::class, 'video'])->name('sinais.video');
Route::get('/sinal-media/{sinal}/imagens/{imagem}', [SignalMediaController::class, 'image'])->name('sinais.image');

Route::get('/catalogo', [HomeController::class, 'catalog'])->name('public.catalogo');

Route::get('/categorias', [HomeController::class, 'categorias'])->name('public.categorias');

Route::get('/faq', [HomeController::class, 'faq'])->name('public.faq');

Route::post('/contato', [ContatoController::class, 'store'])->name('public.contato')->middleware('throttle:5,1');

// Search Routes
Route::get('/buscar', [GlobalSearchController::class, 'results'])->name('search.results');
Route::get('/api/buscar/autocomplete', [GlobalSearchController::class, 'autocomplete'])->name('search.autocomplete');
Route::get('/api/buscar/categorias', [GlobalSearchController::class, 'categories'])->name('search.categories');

Route::middleware('auth')->prefix('/admin')->group(function () {
    Route::get('/contatos', [ContatoController::class, 'index'])->name('contatos.index');
    Route::get('/contatos/{contato}', [ContatoController::class, 'show'])->name('contatos.show');
    Route::patch('/contatos/{contato}/lido', [ContatoController::class, 'markRead'])->name('contatos.read');
    Route::patch('/contatos/{contato}/respondido', [ContatoController::class, 'markAnswered'])->name('contatos.answered');
    Route::post('/contatos/{contato}/responder', [ContatoController::class, 'answer'])->name('contatos.answer');
    Route::delete('/contatos/{contato}', [ContatoController::class, 'destroy'])->name('contatos.destroy');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::resource('permissions', PermissionController::class)->only(['index', 'show']);

    Route::resource('roles', RoleController::class);

    Route::post('/categorias/restore/{id}', [CategoriaController::class, 'restore'])->name('categorias.restore');
    Route::delete('/categorias/force-delete/{id}', [CategoriaController::class, 'forceDelete'])->name('categorias.force-delete');
    Route::resource('categorias', CategoriaController::class);

    Route::post('/sinais/restore/{id}', [SinalController::class, 'restore'])->name('sinais.restore');
    Route::delete('/sinais/force-delete/{id}', [SinalController::class, 'forceDelete'])->name('sinais.force-delete');
    Route::delete('/sinais/{sinal}/imagens/{imagem}', [SinalController::class, 'destroyImage'])->name('sinais.imagens.destroy');
    Route::resource('sinais', SinalController::class)->parameters(['sinais' => 'sinal']);

    Route::post('/materiais/restore/{id}', [MaterialController::class, 'restore'])->name('materiais.restore');
    Route::delete('/materiais/force-delete/{id}', [MaterialController::class, 'forceDelete'])->name('materiais.force-delete');
    Route::get('/materiais/{material}/download', [MaterialController::class, 'download'])->name('materiais.download');
    Route::resource('materiais', MaterialController::class)->parameters(['materiais' => 'material']);

    Route::resource('logs', LogController::class)->only(['index', 'show']);
    Route::resource('application-logs', ApplicationLogController::class)->only(['index', 'show']);

    Route::post('/users/{user}/invitation', [UserController::class, 'resendInvitation'])->middleware('throttle:3,1')->name('users.invitation');
    Route::resource('users', UserController::class);

    Route::get('/ajuda', function () {
        return view('ajuda.index');
    })->middleware('auth')->name('ajuda.index');
});

require __DIR__.'/auth.php';
