<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Administration\Models\Notification;

class NotificationController extends Controller
{
    /**
     * Retourner les notifications non lues (pour la cloche navbar)
     */
    public function index()
    {
        $user = Auth::user();
        $query = Notification::orderBy('created_at', 'desc');

        if ($user && $user->association_id !== null) {
            $query->where(function ($q) use ($user) {
                $q->where('association_id', $user->association_id)
                  ->orWhereNull('association_id');
            })->where(function ($q) use ($user) {
                $q->whereNull('user_id')->orWhere('user_id', $user->id);
            });
        }

        $notifications = (clone $query)
            ->limit(30)
            ->get()
            ->map(fn($n) => [
                'id'         => $n->id,
                'type'       => $n->type,
                'titre'      => $n->titre,
                'message'    => $n->message,
                'cycle_id'   => $n->cycle_id,
                'tour_id'    => $n->tour_id,
                'lue'        => $n->lue,
                'created_at' => $n->created_at ? $n->created_at->diffForHumans() : null,
            ]);

        $nonLues = (clone $query)->where('lue', false)->count();

        return response()->json([
            'notifications' => $notifications,
            'non_lues'      => $nonLues,
        ]);
    }

    /**
     * Marquer une notification comme lue
     */
    public function marquerLue(Notification $notification)
    {
        $notification->update(['lue' => true]);
        return response()->json(['success' => true]);
    }

    /**
     * Marquer toutes les notifications comme lues
     */
    public function marquerToutesLues()
    {
        $user = Auth::user();
        $query = Notification::where('lue', false);
        if ($user && $user->association_id !== null) {
            $query->where(function ($q) use ($user) {
                $q->where('association_id', $user->association_id)
                  ->orWhereNull('association_id');
            });
        }
        $query->update(['lue' => true]);
        return response()->json(['success' => true, 'message' => 'Toutes les notifications marquées comme lues.']);
    }
}
