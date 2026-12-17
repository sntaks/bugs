<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\BrevoEmailService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Password;

class HandleEmailVerified
{
    /**
     * Once a user confirms their email, send the welcome email with a link to set their own password.
     */
    public function handle(Verified $event): void
    {
        /** @var User $user */
        $user = $event->user;

        $setPasswordUrl = route('password.reset', [
            'token' => Password::broker()->createToken($user),
            'email' => $user->getEmailForPasswordReset(),
        ]);

        app(BrevoEmailService::class)->sendWelcomeEmail($user, $setPasswordUrl);
    }
}
