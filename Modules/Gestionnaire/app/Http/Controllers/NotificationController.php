<?php

namespace Modules\Gestionnaire\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\ActiveMemberResolver;
use App\Support\LoginIdentity;
use App\Support\PerPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Modules\Gestionnaire\Models\Notification;

class NotificationController extends Controller
{
    private function applyScope($query)
    {
        if (request()->hasSession() && request()->session()->get('active_space') === 'membre') {
            $identity = LoginIdentity::fromRequest(request());
            $associationId = request()->session()->get('active_association_id');
            $member = $identity
                ? app(ActiveMemberResolver::class)->resolve(
                    $identity,
                    $associationId !== null ? (int) $associationId : null
                )
                : null;

            if ($member) {
                $query->where('association_id', $member->association_id)->whereNull('user_id');
            } else {
                $query->whereRaw('1 = 0');
            }

            return;
        }

        if (Auth::guard('member')->check()) {
            $memberAccount = Auth::guard('member')->user();
            $assocId = $memberAccount && $memberAccount->member_id
                ? DB::table('members')->where('id', $memberAccount->member_id)->value('association_id')
                : null;

            if ($assocId !== null) {
                $query->where('association_id', $assocId)->whereNull('user_id');
            } else {
                $query->whereRaw('1 = 0');
            }

            return;
        }

        $user = Auth::guard('web')->user();
        if (! $user) {
            $query->whereRaw('1 = 0');

            return;
        }

        if ($user->effectiveAssociationId() !== null) {
            $query->where('association_id', $user->effectiveAssociationId())
                ->where(function ($q) use ($user) {
                    $q->whereNull('user_id')->orWhere('user_id', $user->id);
                });
        } else {
            // Super Admin : notifications système/plateforme uniquement
            $query->whereNull('association_id');
        }
    }

    /**
     * Retourner les notifications (pour la cloche navbar)
     */
    public function index()
    {
        $query = Notification::orderBy('created_at', 'desc');
        $this->applyScope($query);

        $notifications = (clone $query)
            ->limit(30)
            ->get()
            ->map(fn ($n) => [
                'id' => $n->id,
                'type' => $n->type,
                'titre' => $n->titre,
                'message' => $n->message,
                'cycle_id' => $n->cycle_id,
                'tour_id' => $n->tour_id,
                'lue' => $n->lue,
                'created_at' => $n->created_at ? $n->created_at->diffForHumans() : null,
            ]);

        $nonLues = (clone $query)->where('lue', false)->count();

        return response()->json([
            'notifications' => $notifications,
            'non_lues' => $nonLues,
        ]);
    }

    /**
     * Page complète des notifications, avec filtres et pagination.
     */
    public function page(Request $request)
    {
        $query = Notification::orderBy('created_at', 'desc');
        $this->applyScope($query);

        if ($request->filled('etat')) {
            $request->input('etat') === 'non_lues'
                ? $query->where('lue', false)
                : $query->where('lue', true);
        }

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('titre', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%")
                    ->orWhere('type', 'like', "%{$search}%");
            });
        }

        $notifications = $query->paginate(PerPage::resolve($request))->withQueryString();

        return Inertia::render('Notifications/Index', [
            'notifications' => $notifications,
            'filters' => [
                'search' => $request->input('search', ''),
                'etat' => $request->input('etat', ''),
                'per_page' => $notifications->perPage(),
            ],
        ]);
    }

    public function superAdminPage(Request $request)
    {
        abort_unless(Auth::guard('web')->user()?->isSuperAdmin(), 403);

        return $this->page($request);
    }

    /**
     * Marquer une notification comme lue
     */
    public function marquerLue(Notification $notification)
    {
        $query = Notification::where('id', $notification->id);
        $this->applyScope($query);
        if (! $query->exists()) {
            abort(403);
        }

        $notification->update(['lue' => true]);

        return response()->json(['success' => true]);
    }

    /**
     * Marquer toutes les notifications comme lues
     */
    public function marquerToutesLues()
    {
        $query = Notification::where('lue', false);
        $this->applyScope($query);
        $query->update(['lue' => true]);

        return response()->json(['success' => true, 'message' => 'Toutes les notifications marquées comme lues.']);
    }

    /**
     * Supprimer une notification
     */
    public function destroy(Notification $notification)
    {
        $query = Notification::where('id', $notification->id);
        $this->applyScope($query);
        if (! $query->exists()) {
            abort(403);
        }

        $notification->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Supprimer toutes les notifications de l'utilisateur / plateforme
     */
    public function destroyAll()
    {
        $query = Notification::query();
        $this->applyScope($query);
        $query->delete();

        return response()->json(['success' => true, 'message' => 'Toutes les notifications ont été supprimées.']);
    }
}
