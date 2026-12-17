<?php

namespace App\Filament\Resources\Bugs\Actions;

use App\Exceptions\BugPaymentException;
use App\Models\Bug;
use App\Services\PayoutBudgetService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

class PaidBugAction extends Action
{
    public static function make(?string $name = null): static
    {
        return parent::make($name);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Mark as Paid')
            ->color('success')
            ->icon('')
            ->requiresConfirmation()
            ->modalHeading('Mark Bug as Paid')
            ->modalDescription(fn (Bug $bug): string => "Are you sure you want to mark Bug #{$bug->bug_no} as paid? A payout transaction of Ksh. {$bug->final_amount} will be created for {$bug->reporter->name} and the bug will be marked as paid.")
            ->modalSubmitActionLabel('Yes, Mark as Paid')
            ->visible(fn (?Bug $bug): bool => $bug !== null && auth()->user()?->isAdmin() && $bug->isPayable())
            ->action(function (Bug $record): void {
                try {
                    $amount = $record->markPaid(app(PayoutBudgetService::class));
                } catch (BugPaymentException $e) {
                    Notification::make()
                        ->title('Bug Not Paid')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Bug Marked as Paid')
                    ->body("Bug #{$record->bug_no} has been paid KES ".number_format($amount, 2).'.')
                    ->success()
                    ->send();
            });
    }
}
