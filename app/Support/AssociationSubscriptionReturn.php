<?php

namespace App\Support;

use App\Models\Users;
use Illuminate\Http\Request;

class AssociationSubscriptionReturn
{
    private const SESSION_KEY = 'abonnement.return_after_login';

    public static function remember(Request $request, int $associationId): void
    {
        $request->session()->put(self::SESSION_KEY, ['association_id' => $associationId]);
    }

    public static function destination(Request $request, Users $user, bool $consume = false): ?string
    {
        $return = $request->session()->get(self::SESSION_KEY);
        if ($consume) {
            $request->session()->forget(self::SESSION_KEY);
        }

        if (! is_array($return)
            || (int) ($return['association_id'] ?? 0) < 1
            || $user->effectiveAssociationId() !== (int) $return['association_id']
        ) {
            return null;
        }

        return route('abonnement.index');
    }
}
