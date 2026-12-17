<?php

use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

function linkingAdmin(): User
{
    $admin = User::factory()->create(['status' => 'active']);
    $admin->assignRole('Super Admin');

    return $admin;
}

function editTesterLink(User $tester, ?int $linkedId)
{
    Filament::setCurrentPanel('admin');
    test()->actingAs(linkingAdmin());

    return Livewire::test(EditUser::class, ['record' => $tester->getRouteKey()])
        ->set('data.linked_id', $linkedId)
        ->call('save');
}

test('tester accounts can no longer be created through the api', function () {
    $this->postJson('/api/user', ['linked_id' => 555])->assertMethodNotAllowed();
});

test('an admin can link a tester to a kadi account', function () {
    $tester = User::factory()->create(['status' => 'active']);
    $tester->assignRole('Tester');

    editTesterLink($tester, 777)->assertHasNoFormErrors();

    expect($tester->fresh()->linked_id)->toBe(777);
});

test('a kadi account already linked to another user cannot be linked again', function () {
    User::factory()->create()->forceFill(['linked_id' => 777])->save();
    $tester = User::factory()->create(['status' => 'active']);
    $tester->assignRole('Tester');

    editTesterLink($tester, 777)
        ->assertHasFormErrors(['linked_id' => 'unique']);

    expect($tester->fresh()->linked_id)->toBeNull();
});
