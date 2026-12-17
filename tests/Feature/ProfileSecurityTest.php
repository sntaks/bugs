<?php

use App\Filament\Pages\EditProfilePage;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

function profileTester(?string $phone): User
{
    $tester = User::factory()->create(['status' => 'active', 'phone' => $phone]);
    $tester->forceFill(['linked_id' => 4242])->save();
    $tester->assignRole('Tester');

    return $tester;
}

function saveProfile(User $user, array $changes): void
{
    Filament::setCurrentPanel('admin');
    test()->actingAs($user);

    $page = Livewire::test(EditProfilePage::class);

    foreach ($changes as $key => $value) {
        $page->set("data.{$key}", $value);
    }

    $page->call('save');
}

test('a tester cannot change the kadi player or account number their profile is linked to', function () {
    $tester = profileTester('0711111111');

    saveProfile($tester, ['linked_id' => 999, 'account_no' => 'ACC-HIJACK']);

    $tester->refresh();
    expect($tester->linked_id)->toBe(4242)
        ->and($tester->account_no)->not->toBe('ACC-HIJACK');
});

test('a tester cannot change the phone withdrawals are paid to', function () {
    $tester = profileTester('0711111111');

    saveProfile($tester, ['phone' => '0722222222']);

    expect($tester->fresh()->phone)->toBe('254711111111');
});

test('a tester without a phone can set one', function () {
    $tester = profileTester(null);

    saveProfile($tester, ['phone' => '0722222222']);

    expect($tester->fresh()->phone)->toBe('254722222222');
});

test('an admin can change their own phone', function () {
    $admin = User::factory()->create(['status' => 'active', 'phone' => '0711111111']);
    $admin->assignRole('Admin');

    saveProfile($admin, ['phone' => '0733333333']);

    expect($admin->fresh()->phone)->toBe('254733333333');
});
