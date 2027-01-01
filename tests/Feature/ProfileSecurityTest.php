<?php

use App\Filament\Pages\EditProfilePage;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function profileTester(?string $phone): User
{
    $tester = User::factory()->create(['status' => 'active', 'phone' => $phone]);
    $tester->forceFill(['linked_id' => 4242])->save();
    $tester->assignRole('Tester');

    return $tester;
}

function saveProfile(User $user, array $changes): Testable
{
    Filament::setCurrentPanel('admin');
    test()->actingAs($user);

    $page = Livewire::test(EditProfilePage::class);

    foreach ($changes as $key => $value) {
        $page->set("data.{$key}", $value);
    }

    return $page->call('save');
}

test('a tester cannot change the kadi player or account number their profile is linked to', function () {
    $tester = profileTester('0711111111');

    saveProfile($tester, ['linked_id' => 999, 'account_no' => 'ACC-HIJACK'])->assertHasNoErrors();

    $tester->refresh();
    expect($tester->linked_id)->toBe(4242)
        ->and($tester->account_no)->not->toBe('ACC-HIJACK');
});

test('a tester cannot change the phone withdrawals are paid to', function () {
    $tester = profileTester('0711111111');

    saveProfile($tester, ['phone' => '0722222222'])->assertHasNoErrors();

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

test('a password change is refused', function (array $changes, string $field) {
    Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->symbols());
    $tester = profileTester('0711111111');

    saveProfile($tester, $changes)->assertHasErrors("data.{$field}");

    expect(Hash::check('password', $tester->fresh()->password))->toBeTrue();
})->with([
    'without the current password' => [['password' => 'New-Password-123', 'password_confirmation' => 'New-Password-123'], 'current_password'],
    'with a wrong current password' => [['current_password' => 'wrong', 'password' => 'New-Password-123', 'password_confirmation' => 'New-Password-123'], 'current_password'],
    'when it is not confirmed' => [['current_password' => 'password', 'password' => 'New-Password-123', 'password_confirmation' => 'Other-Password-123'], 'password'],
    'when it is too weak' => [['current_password' => 'password', 'password' => 'Short-1', 'password_confirmation' => 'Short-1'], 'password'],
]);

test('a password change keeps this session and ends the others', function () {
    $tester = profileTester('0711111111');
    $oldHash = $tester->password;

    saveProfile($tester, [
        'current_password' => 'password',
        'password' => 'New-Password-123',
        'password_confirmation' => 'New-Password-123',
    ])->assertHasNoErrors()->assertSet('data.password', null)->assertSet('data.current_password', null);

    $tester->refresh();
    expect(Hash::check('New-Password-123', $tester->password))->toBeTrue()
        ->and(session('password_hash_web'))->toBe($tester->password);

    $this->actingAs($tester)->get('/console/edit-profile-page')->assertOk();
    $this->actingAs($tester)->withSession(['password_hash_web' => $oldHash])->get('/console/edit-profile-page')->assertRedirect();
});

test('guessing the current password is stopped after five wrong tries', function () {
    $tester = profileTester('0711111111');
    $oldEmail = $tester->email;

    foreach (range(1, 5) as $attempt) {
        saveProfile($tester, ['email' => 'new@example.com', 'current_password' => 'wrong']);
    }

    saveProfile($tester, ['email' => 'new@example.com', 'current_password' => 'password'])->assertHasErrors('data.current_password');
    expect($tester->fresh()->email)->toBe($oldEmail);

    $this->travel(61)->seconds();
    saveProfile($tester, ['email' => 'new@example.com', 'current_password' => 'password'])->assertHasNoErrors();
});

test('changing the email needs the current password but not a new one', function () {
    $tester = profileTester('0711111111');
    $oldEmail = $tester->email;

    saveProfile($tester, ['email' => 'new@example.com'])->assertHasErrors('data.current_password');
    expect($tester->fresh()->email)->toBe($oldEmail);

    saveProfile($tester, ['email' => 'new@example.com', 'current_password' => 'password'])->assertHasNoErrors();
    expect($tester->fresh()->email)->toBe('new@example.com');
});

test('name and notification changes need no password and keep settings the form does not show', function () {
    $tester = profileTester('0711111111');
    $preferences = $tester->getDefaultPreferences();
    $preferences['daily_target_reached']['email'] = false;
    $tester->update(['notification_preferences' => $preferences]);

    saveProfile($tester, ['name' => 'New Name', 'notification_preferences.bug_comment.email' => false])->assertHasNoErrors();

    $tester->refresh();
    expect($tester->name)->toBe('New Name')
        ->and($tester->prefersNotification('bug_comment'))->toBeFalse()
        ->and($tester->prefersNotification('daily_target_reached'))->toBeFalse()
        ->and(Hash::check('password', $tester->password))->toBeTrue();
});

test('an avatar can be uploaded and survives a later save', function () {
    Storage::fake('public');
    $tester = profileTester('0711111111');

    saveProfile($tester, ['profile_photo' => [UploadedFile::fake()->image('me.png', 200, 200)]])->assertHasNoErrors();
    expect($tester->fresh()->getMedia('avatars'))->toHaveCount(1);

    saveProfile($tester->fresh(), ['name' => 'New Name'])->assertHasNoErrors();
    expect($tester->fresh()->getMedia('avatars'))->toHaveCount(1);
});
