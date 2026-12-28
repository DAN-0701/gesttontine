<?php

namespace App\Services;

use App\Models\Users;
use App\Notifications\TempPasswordNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Association\Models\MemberAccount;

class TemporaryPasswordService
{
    public function issue(Users|MemberAccount $account): void
    {
        $email = $account instanceof Users
            ? $account->email
            : $account->member?->email;

        if (! $email) {
            throw new \LogicException('Un compte avec mot de passe temporaire doit posséder une adresse e-mail.');
        }

        $temporaryPassword = Str::password(24, letters: true, numbers: true, symbols: true, spaces: false);

        DB::transaction(function () use ($account, $email, $temporaryPassword): void {
            $account->forceFill([
                'password' => $temporaryPassword,
                'force_password_change' => true,
                'temporary_password_expires_at' => now()->addHours(
                    app(PlatformSecuritySettingsService::class)->duree('temporary_password_ttl_hours')
                ),
                'mfa_code_hash' => null,
                'mfa_expires_at' => null,
            ])->save();

            Notification::route('mail', $email)
                ->notify(new TempPasswordNotification($temporaryPassword));
        });
    }
}
