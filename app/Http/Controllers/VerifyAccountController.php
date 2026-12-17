<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\View\View;

class VerifyAccountController extends Controller
{
    /**
     * Verify an admin-created account from the signed link in its email, without logging in.
     * The signature and expiry are checked by the `signed` middleware; the hash ties the link to the current email.
     */
    public function __invoke(int $id, string $hash): View
    {
        $user = User::query()->findOrFail($id);

        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        return view('pages.auth.account-verified', ['user' => $user]);
    }
}
