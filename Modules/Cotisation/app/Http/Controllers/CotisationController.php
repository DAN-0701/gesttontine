<?php

namespace Modules\Cotisation\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cycle\Models\Tours;

class CotisationController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        abort_unless($user, 401);

        $query = Cotisation::query();
        if (! $user->isSuperAdmin()) {
            $assocId = $user->effectiveAssociationId();
            abort_if($assocId === null, 403, 'Aucune association active.');
            $query->where('association_id', $assocId);
        }

        return response()->json($query->get());
    }

    public function show(Cotisation $cotisation)
    {
        $user = Auth::user();
        abort_unless($user, 401);

        if (! $user->isSuperAdmin()) {
            $assocId = $user->effectiveAssociationId();
            abort_if($assocId === null || (int) $cotisation->association_id !== (int) $assocId, 403);
        }

        return response()->json($cotisation);
    }

    public function tour(Tours $tour)
    {
        $user = Auth::user();
        abort_unless($user, 401);

        $tour->loadMissing('cycle');
        if (! $user->isSuperAdmin()) {
            $assocId = $user->effectiveAssociationId();
            abort_if($assocId === null || (int) $tour->cycle?->association_id !== (int) $assocId, 403);
        }

        $cotisations = Cotisation::where('tour_id', $tour->id)->get();

        return response()->json($cotisations);
    }
}