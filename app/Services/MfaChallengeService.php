<?php

namespace App\Services;

use App\Models\MfaLoginChallenge;
use App\Models\Users;
use App\Notifications\LoginApprovalNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Association\Models\MemberAccount;

class MfaChallengeService
{
    public function issue(Users|MemberAccount $account, string $guard, Request $request): string
    {
        $email = $account instanceof Users
            ? $account->email
            : $account->member?->email;

        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \LogicException('La double authentification nécessite une adresse e-mail valide.');
        }

        $previousChallengeId = $request->session()->get('mfa.pending.challenge_id');
        if ($previousChallengeId) {
            MfaLoginChallenge::whereKey($previousChallengeId)
                ->whereNull('decision')
                ->update(['decision' => 'cancelled', 'decided_at' => now()]);
        }

        $ttlMinutes = app(PlatformSecuritySettingsService::class)->duree('mfa_challenge_ttl_minutes');
        $expiresAt = now()->addMinutes($ttlMinutes);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $challenge = MfaLoginChallenge::create([
            'account_type' => $account instanceof Users ? 'user' : 'member',
            'account_id' => (int) $account->getKey(),
            'guard' => $guard,
            'token_hash' => hash('sha256', $code),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent() ? Str::limit($request->userAgent(), 500, '') : null,
            'expires_at' => $expiresAt,
        ]);

        $name = $account instanceof Users
            ? $account->name
            : trim(($account->member?->prenom ?? '').' '.($account->member?->nom ?? ''));

        try {
            Notification::route('mail', $email)->notify(new LoginApprovalNotification(
                $name !== '' ? $name : $email,
                $email,
                $challenge->ip_address,
                $challenge->user_agent,
                now()->format('d/m/Y à H:i'),
                $code,
                $ttlMinutes,
            ));
        } catch (\Throwable $exception) {
            $challenge->delete();

            throw $exception;
        }

        $account->forceFill([
            'mfa_code_hash' => Hash::make($code),
            'mfa_expires_at' => $expiresAt,
        ])->save();

        $request->session()->put('mfa.pending', [
            'guard' => $guard,
            'account_id' => (int) $account->getKey(),
            'challenge_id' => $challenge->id,
            'masked_email' => $this->maskEmail($email),
            'expires_in_minutes' => $ttlMinutes,
        ]);

        return $this->maskEmail($email);
    }

    private function maskEmail(string $email): string
    {
        [$localPart, $domain] = explode('@', $email, 2);

        return substr($localPart, 0, 1).str_repeat('*', max(1, strlen($localPart) - 1)).'@'.$domain;
    }
}
