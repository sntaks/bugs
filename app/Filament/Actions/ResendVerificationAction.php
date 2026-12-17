<?php

namespace App\Filament\Actions;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Re-sends the verification email to a user who has not confirmed their address yet.
 */
class ResendVerificationAction extends Action
{
    public static function make(?string $name = 'resend_verification'): static
    {
        return parent::make($name);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Resend verification email')
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription(fn (User $record): string => "Send a new verification link to {$record->email}? Earlier links stop working after 60 minutes anyway.")
            ->visible(fn (User $record): bool => (auth()->user()?->isAdmin() ?? false) && ! $record->hasVerifiedEmail())
            ->action(function (User $record): void {
                $record->sendEmailVerificationNotification();

                Notification::make()->title('Verification email sent')->body("Sent to {$record->email}.")->success()->send();
            });
    }
}
