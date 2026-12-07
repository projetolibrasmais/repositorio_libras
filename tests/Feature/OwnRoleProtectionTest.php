<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    $this->actor = User::factory()->create();
    $this->actor->assignRole('Administrador');
    $this->actingAs($this->actor);
    $this->withoutVite();
});

test('role holders cannot open or submit edits to any of their own roles', function (string $name) {
    $this->actor->assignRole($name);
    $role = Role::findByName($name);
    $permissions = $role->permissions->pluck('name')->sort()->values()->all();

    $this->get(route('roles.edit', $role))->assertForbidden();
    $this->put(route('roles.update', $role), [
        'name' => 'Renamed role',
        'permissions' => ['view_permissions'],
    ])->assertForbidden();

    expect($role->fresh()->name)->toBe($name);
    expect($role->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe($permissions);
})->with(['Administrador', 'Interprete', 'Super-Admin']);

test('users with edit permission can still edit a role they do not hold', function () {
    $role = Role::findByName('Interprete');

    $this->get(route('roles.edit', $role))->assertOk();
    $this->put(route('roles.update', $role), [
        'name' => 'Interprete',
        'permissions' => ['view_sinais'],
    ])->assertRedirect(route('roles.show', $role));

    expect($role->fresh()->permissions->pluck('name')->all())->toBe(['view_sinais']);
});
