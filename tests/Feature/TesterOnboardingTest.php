<?php

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\User;
use App\Services\BrevoEmailService;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

function onboardingAdmin(): User
{
    $admin = User::factory()->create(['status' => 'active']);
    $admin->assignRole('Super Admin');
    Filament::setCurrentPanel('admin');
    test()->actingAs($admin);

    return $admin;
}

function newTesterForm(array $overrides = []): array
{
    return array_merge([
        'name' => 'Wanjiru Tester',
        'email' => 'wanjiru@example.com',
        'phone' => '0712345678',
        'status' => 'active',
        'roles' => [Role::findByName('Tester')->id],
    ], $overrides);
}

test('creating a tester leaves them unverified, with an unguessable password, and emails a verification link', function () {
    onboardingAdmin();
    $sentLink = null;
    $this->mock(BrevoEmailService::class)->shouldReceive('sendVerificationEmail')->once()
        ->withArgs(function (string $email, string $name, string $link) use (&$sentLink): bool {
            $sentLink = $link;

            return $email === 'wanjiru@example.com';
        })->andReturnTrue();

    Livewire::test(CreateUser::class)->fillForm(newTesterForm())->call('create')->assertHasNoFormErrors();

    $tester = User::query()->where('email', 'wanjiru@example.com')->sole();
    expect($tester->hasVerifiedEmail())->toBeFalse()
        ->and(Hash::check('Wanjiru@0712345678', $tester->password))->toBeFalse()
        ->and($sentLink)->toContain('/account/verify/'.$tester->id.'/')->toContain('signature=');
});

test('the verification link verifies the account without logging in and triggers the welcome email', function () {
    Event::fake([Verified::class]);
    $tester = User::factory()->unverified()->create(['status' => 'active']);

    $this->get($tester->accountVerificationUrl())->assertOk()->assertSee('Email verified');

    expect($tester->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatchedTimes(Verified::class, 1);
    $this->assertGuest();
});

test('a tampered, expired or wrong-email link does not verify the account', function (Closure $link, int $status) {
    $tester = User::factory()->unverified()->create(['status' => 'active']);

    $this->get($link($tester))->assertStatus($status);

    expect($tester->fresh()->hasVerifiedEmail())->toBeFalse();
})->with([
    'tampered signature' => [fn (User $user) => $user->accountVerificationUrl().'0', 403],
    'expired' => [fn (User $user) => URL::temporarySignedRoute('account.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]), 403],
    'hash of another email' => [fn (User $user) => URL::temporarySignedRoute('account.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1('someone@else.com')]), 403],
]);

test('the welcome email carries the login link and a working set-password link, and no password', function () {
    $tester = User::factory()->unverified()->create(['status' => 'active', 'email' => 'otieno@example.com']);
    $captured = null;
    $this->mock(BrevoEmailService::class)->shouldReceive('sendWelcomeEmail')->once()
        ->withArgs(function (User $user, string $setPasswordUrl) use (&$captured, $tester): bool {
            $captured = $setPasswordUrl;

            return $user->is($tester);
        })->andReturnTrue();

    $tester->markEmailAsVerified();
    event(new Verified($tester));

    expect($captured)->toContain('/reset-password/');
    $token = basename(parse_url($captured, PHP_URL_PATH));
    expect(Password::broker()->tokenExists($tester, $token))->toBeTrue();

    $html = view('mail.welcome', ['user' => $tester, 'appName' => 'Kadi Bugs', 'appUrl' => url('/'), 'loginUrl' => route('login'), 'setPasswordUrl' => $captured])->render();
    expect($html)->toContain(e($captured))->toContain(route('login'))->toContain('otieno@example.com');
});

test('verifying an already verified account does not send a second welcome email', function () {
    Event::fake([Verified::class]);
    $tester = User::factory()->create(['status' => 'active']);

    $this->get($tester->accountVerificationUrl())->assertOk();

    Event::assertNotDispatched(Verified::class);
});

test('admins can resend the verification email to an unverified user', function () {
    $tester = User::factory()->unverified()->create(['status' => 'active']);
    onboardingAdmin();
    $this->mock(BrevoEmailService::class)->shouldReceive('sendVerificationEmail')->once()->andReturnTrue();

    Livewire::test(ViewUser::class, ['record' => $tester->getRouteKey()])->callAction('resend_verification');
});

test('the resend action is hidden once the user is verified', function () {
    $tester = User::factory()->create(['status' => 'active']);
    onboardingAdmin();

    Livewire::test(ViewUser::class, ['record' => $tester->getRouteKey()])->assertActionHidden('resend_verification');
});
