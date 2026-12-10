<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Résolution cohérente du nombre d'éléments par page.
 *
 * Toutes les pages de liste proposent 10, 25, 50 et 100 éléments,
 * avec 10 par défaut.
 */
class PerPage
{
    public const OPTIONS = [10, 25, 50, 100];

    public const DEFAULT = 10;

    public static function resolve(Request $request, int $default = self::DEFAULT): int
    {
        $perPage = (int) $request->input('per_page', $default);

        return in_array($perPage, self::OPTIONS, true) ? $perPage : $default;
    }
}
