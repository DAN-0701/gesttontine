<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Modules\Association\Models\ParametrePenalite;
use Modules\Association\Models\ReglePenalite;

class ParametrePenaliteController extends Controller
{
    private const CATEGORIES = ['action', 'condition', 'mode'];

    private function checkPermission(string ...$permissions): void
    {
        $user = Auth::user();

        if (! $user) {
            abort(401);
        }

        if (method_exists($user, 'isAssociationAdmin') && $user->isAssociationAdmin()) {
            return;
        }

        if (method_exists($user, 'hasPermission')) {
            foreach ($permissions as $permission) {
                if ($user->hasPermission($permission)) {
                    return;
                }
            }
        }

        abort(403, "Action non autorisée : permission '".implode(' ou ', $permissions)."' requise.");
    }

    private function associationId(): int
    {
        $associationId = Auth::user()?->effectiveAssociationId();

        if ($associationId === null) {
            abort(403, 'Cette page est réservée aux administrateurs d\'association.');
        }

        return (int) $associationId;
    }

    public function index()
    {
        $this->checkPermission(
            'parametre_penalite.gerer',
            'voir_parametres_penalites',
            'creer_parametre_penalite',
            'modifier_parametre_penalite',
            'activer_parametre_penalite',
            'desactiver_parametre_penalite',
            'supprimer_parametre_penalite'
        );
        $associationId = $this->associationId();

        $parametres = ParametrePenalite::visiblesPour($associationId)
            ->orderBy('categorie')
            ->orderBy('code')
            ->get()
            ->map(fn (ParametrePenalite $parametre) => [
                'id' => $parametre->id,
                'association_id' => $parametre->association_id,
                'est_global' => $parametre->association_id === null,
                'categorie' => $parametre->categorie,
                'code' => $parametre->code,
                'nom' => $parametre->nom,
                'description' => $parametre->description,
                'unite_valeur' => $parametre->unite_valeur,
                'autorise_automatique' => $parametre->autorise_automatique,
                'autorise_manuelle' => $parametre->autorise_manuelle,
                'actif' => $parametre->actif,
            ]);

        return Inertia::render('Administration/ParametresPenalites/Index', [
            'parametres' => $parametres,
        ]);
    }

    public function store(Request $request)
    {
        $this->checkPermission('creer_parametre_penalite');
        $associationId = $this->associationId();

        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate($this->rules());

        $existe = ParametrePenalite::where('association_id', $associationId)
            ->where('categorie', $validated['categorie'])
            ->where('code', $validated['code'])
            ->exists();

        if ($existe) {
            return back()->withErrors([
                'code' => 'Un paramètre avec ce code existe déjà pour cette catégorie dans votre association.',
            ])->withInput();
        }

        ParametrePenalite::create(array_merge($validated, [
            'association_id' => $associationId,
        ]));

        return back()->with('success', 'Paramètre de pénalité créé.');
    }

    public function personnaliser($id)
    {
        $this->checkPermission('creer_parametre_penalite', 'modifier_parametre_penalite');
        $associationId = $this->associationId();
        $parametre = ParametrePenalite::withoutGlobalScopes()
            ->whereNull('association_id')
            ->findOrFail($id);

        $existe = ParametrePenalite::withoutGlobalScopes()
            ->where('association_id', $associationId)
            ->where('categorie', $parametre->categorie)
            ->where('code', $parametre->code)
            ->exists();

        if ($existe) {
            return back()->with('error', 'Ce paramètre est déjà personnalisé pour votre association.');
        }

        ParametrePenalite::create([
            'association_id' => $associationId,
            'categorie' => $parametre->categorie,
            'code' => $parametre->code,
            'nom' => $parametre->nom,
            'description' => $parametre->description,
            'unite_valeur' => $parametre->unite_valeur,
            'autorise_automatique' => $parametre->autorise_automatique,
            'autorise_manuelle' => $parametre->autorise_manuelle,
            'actif' => $parametre->actif,
        ]);

        return back()->with('success', 'Une version personnalisée du paramètre a été créée pour votre association.');
    }

    public function update(Request $request, ParametrePenalite $parametre)
    {
        $this->checkPermission('modifier_parametre_penalite');
        $associationId = $this->associationId();

        if ($parametre->association_id !== $associationId) {
            abort(403, 'Seuls les paramètres propres à votre association peuvent être modifiés.');
        }

        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate($this->rules());

        $conflit = ParametrePenalite::where('association_id', $associationId)
            ->where('categorie', $validated['categorie'])
            ->where('code', $validated['code'])
            ->where('id', '!=', $parametre->id)
            ->exists();

        if ($conflit) {
            return back()->withErrors([
                'code' => 'Un paramètre avec ce code existe déjà pour cette catégorie dans votre association.',
            ])->withInput();
        }

        $parametre->update($validated);

        return back()->with('success', 'Paramètre de pénalité mis à jour.');
    }

    public function toggle(ParametrePenalite $parametre)
    {
        $associationId = $this->associationId();

        if ($parametre->association_id !== $associationId) {
            abort(403, 'Seuls les paramètres propres à votre association peuvent être modifiés.');
        }

        $this->checkPermission($parametre->actif ? 'desactiver_parametre_penalite' : 'activer_parametre_penalite');
        $parametre->update(['actif' => ! $parametre->actif]);

        return back()->with('success', $parametre->actif
            ? 'Paramètre activé.'
            : 'Paramètre désactivé.');
    }

    public function destroy(ParametrePenalite $parametre)
    {
        $this->checkPermission('supprimer_parametre_penalite');
        $associationId = $this->associationId();

        if ($parametre->association_id !== $associationId) {
            abort(403, 'Seuls les paramètres propres à votre association peuvent être supprimés.');
        }

        $utilise = ReglePenalite::withoutGlobalScopes()
            ->where(function ($query) use ($parametre) {
                $query->where('action_parametre_id', $parametre->id)
                    ->orWhere('condition_parametre_id', $parametre->id)
                    ->orWhere('mode_parametre_id', $parametre->id);
            })
            ->exists();

        if ($utilise) {
            return back()->with('error', 'Ce paramètre est utilisé par une règle de pénalité et ne peut pas être supprimé.');
        }

        $parametre->delete();

        return back()->with('success', 'Paramètre de pénalité supprimé.');
    }

    private function rules(): array
    {
        return [
            'categorie' => ['required', Rule::in(self::CATEGORIES)],
            'code' => ['required', 'string', 'max:80', 'regex:/^[A-Z0-9_]+$/'],
            'nom' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'unite_valeur' => ['nullable', 'string', 'max:20'],
            'autorise_automatique' => ['sometimes', 'boolean'],
            'autorise_manuelle' => ['sometimes', 'boolean'],
        ];
    }
}
