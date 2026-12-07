<?php

use App\Http\Controllers\MaterialController;
use App\Http\Controllers\SinalController;
use App\Models\Imagem;
use App\Models\Material;
use App\Models\Role;
use App\Models\Sinal;
use App\Models\User;
use App\Notifications\UserInvitation;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class, UserSeeder::class]);
    $this->actor = User::factory()->create();
    $this->actor->assignRole('Administrador');
    $this->actingAs($this->actor);
    $this->withoutVite();
    Notification::fake();
});

test('administrator cannot grant Super-Admin on create or update', function () {
    $data = ['name' => 'New user', 'email' => 'new@example.com', 'roles' => ['Super-Admin']];
    $this->post(route('users.store'), $data)->assertForbidden();
    $this->assertDatabaseMissing('users', ['email' => $data['email']]);
    $data['email'] = $this->actor->email;
    $this->put(route('users.update', $this->actor), $data)->assertForbidden();
    expect($this->actor->fresh()->hasRole('Super-Admin'))->toBeFalse();
});

test('administrator cannot acquire extra permissions through a new or existing role', function () {
    $data = ['name' => 'Escalated', 'guard_name' => 'web', 'permissions' => ['view_permissions']];
    $this->post(route('roles.store'), $data)->assertForbidden();
    $role = Role::findByName('Interprete');
    $this->put(route('roles.update', $role), $data)->assertForbidden();
    expect($role->fresh()->hasPermissionTo('view_permissions'))->toBeFalse();
    $this->assertDatabaseMissing('roles', ['name' => 'Escalated']);
});

test('privileged accounts and roles cannot be changed by a less privileged operator', function () {
    $target = User::factory()->create();
    $target->assignRole('Super-Admin');
    $this->put(route('users.update', $target), [
        'name' => 'Changed', 'email' => 'changed@example.com', 'roles' => ['Interprete'],
    ])->assertForbidden();
    $this->delete(route('users.destroy', $target))->assertForbidden();
    $this->post(route('users.invitation', $target))->assertForbidden();
    $role = Role::create(['name' => 'Privileged', 'guard_name' => 'web']);
    $role->givePermissionTo('view_permissions');
    $this->get(route('roles.edit', $role))->assertForbidden();
    $this->delete(route('roles.destroy', $role))->assertForbidden();
});

test('forms only offer assignable roles and permissions', function () {
    $this->get(route('users.create'))->assertOk()->assertViewHas('roles', fn ($roles) => ! $roles->contains('name', 'Super-Admin') && $roles->contains('name', 'Interprete'));
    $this->get(route('roles.create'))->assertOk()->assertViewHas('permissions', fn ($permissions) => ! $permissions->contains('name', 'view_permissions') && $permissions->contains('name', 'view_sinais'));
});

test('allowed user creation and Super-Admin delegation remain possible', function () {
    $this->post(route('users.store'), [
        'name' => 'Interpreter', 'email' => 'interpreter@example.com', 'roles' => ['Interprete'],
    ])->assertSessionHasNoErrors()->assertRedirect();
    Notification::assertSentTo(User::where('email', 'interpreter@example.com')->firstOrFail(), UserInvitation::class);
    $this->actor->syncRoles(['Super-Admin']);
    $this->post(route('users.store'), [
        'name' => 'Super', 'email' => 'super@example.com', 'roles' => ['Super-Admin'],
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect(User::where('email', 'super@example.com')->firstOrFail()->hasRole('Super-Admin'))->toBeTrue();
});

test('failed invitation reports saved account and can be retried', function () {
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('SMTP unavailable'));
    $this->post(route('users.store'), [
        'name' => 'Invite', 'email' => 'invite@example.com', 'roles' => ['Interprete'],
    ])->assertRedirect()->assertSessionHas('error');
    $user = User::where('email', 'invite@example.com')->firstOrFail();
    expect($user->hasRole('Interprete'))->toBeTrue();
    Notification::fake();
    $this->post(route('users.invitation', $user))->assertRedirect()->assertSessionHas('success');
    Notification::assertSentTo($user, UserInvitation::class);
    expect(User::where('email', $user->email)->count())->toBe(1);
});

test('image deletion checks permission and signal ownership before touching files', function () {
    Storage::fake('sinais');
    $sinal = Sinal::create(['palavra_portugues' => 'Teste', 'slug' => 'teste']);
    $other = Sinal::create(['palavra_portugues' => 'Outro', 'slug' => 'outro']);
    $image = $sinal->imagens()->create(['url_imagem' => 'imagens/test.png']);
    Storage::disk('sinais')->put($image->url_imagem, 'image');
    $this->actor->syncRoles([]);
    $this->delete(route('sinais.imagens.destroy', [$sinal, $image]))->assertForbidden();
    Storage::disk('sinais')->assertExists($image->url_imagem);
    $this->actor->assignRole('Interprete');
    $this->delete(route('sinais.imagens.destroy', [$other, $image]))->assertNotFound();
    $this->delete(route('sinais.imagens.destroy', [$sinal, $image]))->assertRedirect();
    expect(Imagem::withTrashed()->find($image->id))->toBeNull();
    Storage::disk('sinais')->assertMissing($image->url_imagem);
});

test('sensitive methods enforce permission even without route middleware', function () {
    $this->actor->syncRoles([]);
    expect(fn () => app(MaterialController::class)->download(new Material))
        ->toThrow(AuthorizationException::class);
    expect(fn () => app(SinalController::class)->destroyImage(new Sinal, new Imagem))
        ->toThrow(AuthorizationException::class);
});

test('material downloads require permission and support titles containing slashes', function () {
    Storage::fake('public');
    $material = Material::create(['titulo' => 'Manual / teste', 'arquivo_path' => 'materiais/test.txt', 'tipo' => 'txt']);
    Storage::disk('public')->put($material->arquivo_path, 'document');
    $this->actor->syncRoles(['Interprete']);
    $this->get(route('materiais.download', $material))->assertForbidden();
    $this->actor->syncRoles(['Pesquisador']);
    $this->get(route('materiais.download', $material))->assertOk()->assertDownload('manual-teste.txt');
});

test('user role filter returns matching users and obsolete restoration endpoints are absent', function () {
    $this->get(route('users.index', ['role' => 'Administrador']))->assertOk()
        ->assertViewHas('users', fn ($users) => $users->total() === 1 && $users->first()->is($this->actor));
    $this->post('/admin/users/restore/'.$this->actor->id)->assertNotFound();
    $this->delete('/admin/users/force-delete/'.$this->actor->id)->assertNotFound();
});
