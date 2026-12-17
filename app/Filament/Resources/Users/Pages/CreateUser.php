<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /**
     * New accounts start unverified: the user confirms their email, then gets the welcome email with a set-password link.
     */
    protected function afterCreate(): void
    {
        /** @var User $user */
        $user = $this->record;
        $user->sendEmailVerificationNotification();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Without a password from the admin, store an unguessable one; the user sets their own from the welcome email.
        $data['password'] = Hash::make(filled($data['password'] ?? null) ? $data['password'] : Str::password(32));
        $data['email_verified_at'] = null;

        if (! isset($data['username']) && isset($data['name'])) {
            $data['username'] = Str::slug($data['name']);
        }

        if (! isset($data['account_no'])) {
            do {
                $accountNo = 'DOB'.str_pad(mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
            } while (User::where('account_no', $accountNo)->exists());
            $data['account_no'] = $accountNo;
        }

        return $data;
    }
}
