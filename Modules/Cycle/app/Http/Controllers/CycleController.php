<?php

namespace Modules\Cycle\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\AccountStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Abonnement\Models\AssociationAbonnement;
use Modules\Administration\Models\Notification;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\CategorieMembre;
use Modules\Association\Models\Caution;
use Modules\Association\Models\Devise;
use Modules\Association\Models\ModeleCaution;
use Modules\Association\Models\MoyenPaiement;
use Modules\Association\Models\Periodicite;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\TypePieceIdentite;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\Paiements;
use Modules\Cotisation\Models\Penalites;
use Modules\Cotisation\Services\PenaliteService;
use Modules\Cotisation\Services\StatistiquesCotisationService;
use Modules\Cycle\Models\Cycle;
use Modules\Cycle\Models\CycleMembers;
use Modules\Cycle\Models\Tours;
use Modules\Cycle\Services\TourService;
use Modules\Members\Models\members;

class CycleController extends Controller
{
    /**
     * Vérifier les permissions de l'utilisateur
     */
    private function checkPermission(string $permission)
    {
        $user = Auth::user();
        if ($user && method_exists($user, 'hasPermission')) {
            if (! $user->hasPermission($permission)) {
                abort(403, "Action non autorisée : permission '{$permission}' requise.");
            }

            return;
        }

        // Fallback rôle si hasPermission n'est pas encore chargé
        if ($user && $user->role === 'tresorier') {
            abort(403, 'Action non autorisée pour le trésorier.');
        }
    }

    private function checkGestionnaire()
    {
        $this->checkPermission('creer_cycle');
    }

    /**
     * Requête de cycles limitée à l'association effective de l'utilisateur.
     * Le filtre est explicite car le scope global est désactivé en CLI.
     */
    private function cyclesVisiblesQuery(?int $associationId): Builder
    {
        $query = Cycle::query();

        if ($associationId !== null) {
            $query->where('association_id', $associationId);
        }

        return $query;
    }

    /**
     * Tableau de bord principal (Image 02)
     */
    public function dashboard(Request $request)
    {
        $authUser = Auth::user();
        $canViewCycles = false;
        if ($authUser && method_exists($authUser, 'isAssociationAdmin') && $authUser->isAssociationAdmin()) {
            $canViewCycles = true;
        } elseif ($authUser && method_exists($authUser, 'hasPermission')) {
            $canViewCycles = $authUser->hasPermission('voir_cycles');
        }

        if (! $canViewCycles) {
            return Inertia::render('Dashboard', [
                'cycle' => null,
                'availableCycles' => [],
                'selectedCycleId' => null,
                'canViewCycles' => false,
                'canViewCycleParams' => false,
                'toursDisponibles' => [],
                'filtresStatistiques' => [
                    'tour_id' => null,
                    'periode' => 'toutes',
                    'date_debut' => null,
                    'date_fin' => null,
                ],
                'statistiquesCotisations' => [],
                'statistiquesModesPaiement' => [],
            ]);
        }

        // Traitement automatique à la volée des cycles dont la date est atteinte
        $this->traiterDemarrageAutomatique();
        $this->traiterAvancementToursAutomatique();
        $this->traiterClotureCyclesAutomatique();

        $associationId = null;
        if ($authUser) {
            if (method_exists($authUser, 'effectiveAssociationId')) {
                $associationId = $authUser->effectiveAssociationId();
            } elseif ($authUser->association_id !== null) {
                $associationId = (int) $authUser->association_id;
            }
        }

        // Récupérer tous les cycles disponibles pour le sélecteur
        $allCycles = $this->cyclesVisiblesQuery($associationId)
            ->select('id', 'libelle', 'statut')
            ->orderBy('id', 'desc')
            ->get();

        // Si l'utilisateur a choisi un cycle spécifique via le paramètre GET ?cycle_id=...
        $selectedCycleId = $request->input('cycle_id');
        $relations = ['devise', 'membres', 'tours.beneficiaire', 'tours.cotisations.membre', 'tours.cotisations.penalite'];

        $cycle = null;
        if ($selectedCycleId) {
            $cycle = $this->cyclesVisiblesQuery($associationId)
                ->with($relations)
                ->find($selectedCycleId);
        }

        // Sinon, chercher d'abord un cycle actif, puis à défaut le dernier créé
        if (! $cycle) {
            $cycle = $this->cyclesVisiblesQuery($associationId)
                ->where('statut', 'actif')
                ->with($relations)
                ->latest('id')
                ->first();
        }

        if (! $cycle) {
            $cycle = $this->cyclesVisiblesQuery($associationId)
                ->with($relations)
                ->latest('id')
                ->first();
        }

        $data = [
            'cycle' => null,
            'availableCycles' => $allCycles,
            'selectedCycleId' => $cycle ? $cycle->id : null,
            'canViewCycles' => true,
            'canViewCycleParams' => $authUser && method_exists($authUser, 'hasPermission')
                && $authUser->hasPermission('voir_parametres_cycle'),
        ];

        $statistiquesCotisation = new StatistiquesCotisationService;

        $filtresStatistiques = $statistiquesCotisation->resoudreFiltres([
            'tour_id' => $request->input('tour_id'),
            'periode' => $request->input('periode_stat'),
            'date_debut' => $request->input('date_debut_stat'),
            'date_fin' => $request->input('date_fin_stat'),
        ]);

        if ($cycle && $filtresStatistiques['tour_id'] !== null
            && ! $cycle->tours->contains('id', $filtresStatistiques['tour_id'])) {
            $filtresStatistiques['tour_id'] = null;
        }

        $data['toursDisponibles'] = $cycle
            ? $statistiquesCotisation->toursDisponibles((int) $associationId, (int) $cycle->id)
            : [];
        $data['filtresStatistiques'] = $filtresStatistiques;
        $data['statistiquesCotisations'] = $associationId
            ? $statistiquesCotisation->parTour((int) $associationId, $cycle?->id, $filtresStatistiques)
            : [];
        $data['statistiquesModesPaiement'] = $associationId
            ? $statistiquesCotisation->repartitionModes((int) $associationId, $cycle?->id, $filtresStatistiques)
            : [];

        if ($cycle) {
            $tourOuvert = $cycle->tours->where('statut', 'ouvert')->first();
            if (! $tourOuvert && $cycle->tours->count() > 0) {
                $tourOuvert = $cycle->tours->first();
            }

            $toursFiltres = $cycle->tours->values();
            $tourSelectionne = null;

            if (! empty($filtresStatistiques['tour_id'])) {
                $tourSelectionne = $cycle->tours->firstWhere('id', (int) $filtresStatistiques['tour_id']);
                $toursFiltres = $tourSelectionne ? collect([$tourSelectionne]) : collect();
            } elseif (($filtresStatistiques['periode'] ?? 'toutes') === 'personnalise'
                && ! empty($filtresStatistiques['date_debut'])
                && ! empty($filtresStatistiques['date_fin'])
            ) {
                $debutFiltre = Carbon::parse($filtresStatistiques['date_debut'])->startOfDay();
                $finFiltre = Carbon::parse($filtresStatistiques['date_fin'])->endOfDay();

                $toursFiltres = $cycle->tours->filter(function ($t) use ($debutFiltre, $finFiltre) {
                    $dateRef = $t->date_prevue ?: $t->date_echeance;
                    if (! $dateRef) {
                        return false;
                    }
                    $d = Carbon::parse($dateRef);

                    return $d->between($debutFiltre, $finFiltre);
                })->values();
            }

            $tourReference = $tourSelectionne ?: $tourOuvert;
            $totalMembres = $cycle->membres->count();

            $encaisse = 0;
            $totalAttendu = 0;
            $membresPayes = 0;
            $totalCotisationsFiltrees = 0;
            $cotisationsEnRetard = 0;
            $montantRetard = 0;
            $montantPenalitesDues = 0;
            $retards = [];
            $toleranceJours = $cycle->delai_tolerance_jours ?? 0;

            foreach ($toursFiltres as $tourItem) {
                $isRetardApplicable = false;
                if ($tourItem->date_prevue) {
                    $dateToleranceLimite = Carbon::parse($tourItem->date_prevue)->addDays($toleranceJours);
                    $isRetardApplicable = Carbon::today()->greaterThan($dateToleranceLimite);
                }

                if ($tourItem->cotisations) {
                    foreach ($tourItem->cotisations as $cotisation) {
                        $totalCotisationsFiltrees++;
                        $totalAttendu += (float) $cotisation->montant_attendu;
                        $encaisse += (float) $cotisation->montant_paye;

                        if (in_array($cotisation->statut, ['paye', 'payee', 'paye_par_caution'], true)) {
                            $membresPayes++;
                        }

                        $reste = max(0, (float) $cotisation->montant_attendu - (float) $cotisation->montant_paye);
                        $estEnRetard = ($cotisation->statut === 'en_retard') ||
                            ($reste > 0 && ! in_array($cotisation->statut, ['paye', 'payee', 'paye_par_caution'], true) && $isRetardApplicable);

                        if ($estEnRetard) {
                            $cotisationsEnRetard++;
                            $montantRetard += $reste;
                            $membre = $cotisation->membre;
                            $penalite = $cotisation->penalite;
                            $montantPen = (float) ($penalite ? $penalite->montant : ($cycle->montant_penalite ?? 0));
                            $montantPenalitesDues += $montantPen;
                            $retards[] = [
                                'membre' => $membre ? $membre->prenom.' '.$membre->nom : '',
                                'telephone' => $membre ? $membre->telephone : '',
                                'tour_numero' => $tourItem->numero,
                                'reste_du' => $reste,
                                'penalite' => $montantPen,
                            ];
                        }
                    }
                }
            }

            if (($filtresStatistiques['periode'] ?? 'toutes') === 'personnalise') {
                $encaisse = collect($data['statistiquesCotisations'])->sum('collecte');
            }

            if ($toursFiltres->isEmpty() && $tourSelectionne === null && ($filtresStatistiques['periode'] ?? 'toutes') === 'toutes') {
                $totalAttendu = $totalMembres * $cycle->montant_cotisation;
            }

            $dateToleranceLimiteRef = ($tourReference && $tourReference->date_prevue)
                ? Carbon::parse($tourReference->date_prevue)->addDays($toleranceJours)
                : null;
            $cagnotte = max(0, $encaisse - ($cycle->frais_gestion ?? 0));

            $data['cycle'] = [
                'id' => $cycle->id,
                'libelle' => $cycle->libelle,
                'statut' => $cycle->statut,
                'tour_actuel' => $tourReference ? $tourReference->numero : 1,
                'total_tours' => $cycle->tours->count() > 0 ? $cycle->tours->count() : $totalMembres,
                'date_echeance' => $tourReference ? $tourReference->date_prevue : null,
                'delai_tolerance' => $toleranceJours,
                'date_tolerance_limite' => $dateToleranceLimiteRef ? $dateToleranceLimiteRef->toDateString() : null,
                'encaisse' => $encaisse,
                'total_attendu' => $totalAttendu,
                'membres_payes' => $membresPayes,
                'total_cotisations' => $totalCotisationsFiltrees,
                'total_membres' => $totalMembres,
                'cotisations_en_retard' => $cotisationsEnRetard,
                'montant_retard' => $montantRetard,
                'penalites_dues' => count($retards),
                'montant_penalite' => $montantPenalitesDues,
                'cagnotte' => $cagnotte,
                'frais_gestion' => $cycle->frais_gestion ?? 0,
                'devise_id' => $cycle->devise_id,
                'devise_code' => $cycle->devise_code ?: ($cycle->devise?->code_devise),
                'devise_symbole' => $cycle->devise_symbole ?: ($cycle->devise?->symbole ?: ($cycle->devise?->code_devise ?: 'FCFA')),
                'beneficiaire' => $tourReference && $tourReference->beneficiaire ? [
                    'nom' => $tourReference->beneficiaire->prenom.' '.$tourReference->beneficiaire->nom,
                    'rang' => $tourReference->numero,
                ] : null,
                'retards' => $retards,
            ];
        }

        return Inertia::render('Dashboard', $data);
    }

    /**
     * Liste des cycles (Image 05)
     */
    public function index(Request $request)
    {
        // Traitement automatique à la volée des cycles dont la date est atteinte
        $this->traiterDemarrageAutomatique();
        $this->traiterAvancementToursAutomatique();
        $this->traiterClotureCyclesAutomatique();

        $query = Cycle::withCount('membres')->with(['tours', 'devise']);

        if ($search = $request->input('search')) {
            $query->where('libelle', 'like', "%{$search}%");
        }

        if ($statut = $request->input('statut')) {
            if ($statut !== 'tous') {
                $query->where('statut', $statut);
            }
        }

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $cyclesPaginated = $query->orderBy('id', 'desc')->paginate($perPage)->withQueryString();

        $cyclesPaginated->through(function ($c) {
            $totalTours = $c->tours->count();
            $toursDistribues = $c->tours->whereIn('statut', ['ferme', 'distribue', 'cloture', 'cloture_forcee'])->count();
            $tourOuvert = $c->tours->where('statut', 'ouvert')->first();

            return [
                'id' => $c->id,
                'libelle' => $c->libelle,
                'statut' => $c->statut,
                'montant_cotisation' => $c->montant_cotisation,
                'montant_caution' => (float) ($c->montant_caution ?? 0),
                'periodicite' => $c->periodicite,
                'devise_id' => $c->devise_id,
                'devise_code' => $c->devise_code ?: ($c->devise?->code_devise),
                'devise_symbole' => $c->devise_symbole ?: ($c->devise?->symbole ?: ($c->devise?->code_devise ?: 'FCFA')),
                'date_debut' => $c->date_debut,
                'date_fin' => $c->date_fin,
                'membres_count' => $c->membres_count,
                'total_tours' => $totalTours,
                'tours_distribues' => $toursDistribues,
                'tour_actuel' => $tourOuvert ? $tourOuvert->numero : 1,
            ];
        });

        return Inertia::render('Cycles/Index', [
            'cycles' => $cyclesPaginated,
            'filters' => [
                'search' => $search,
                'statut' => $statut ?? 'tous',
                'per_page' => $perPage,
            ],
        ]);
    }

    private function getAbonnementInfo(?int $associationId): array
    {
        if (! $associationId) {
            return ['frais_gestion' => 0, 'abonnement_nom' => null, 'has_abonnement' => false];
        }

        $assocAbo = AssociationAbonnement::where('association_id', $associationId)
            ->where('statut', 'actif')
            ->with('abonnement')
            ->latest('id')
            ->first();

        if ($assocAbo && $assocAbo->date_fin && $assocAbo->date_fin->lt(Carbon::today())) {
            $assocAbo->update(['statut' => 'expire']);
            Notification::create([
                'association_id' => $associationId,
                'type' => 'abonnement_expire',
                'titre' => 'Abonnement expiré',
                'message' => "Votre abonnement ({$assocAbo->abonnement?->nom}) a expiré le {$assocAbo->date_fin->format('d/m/Y')}.",
                'lue' => false,
            ]);
            $assocAbo = null;
        }

        if ($assocAbo && $assocAbo->abonnement) {
            return [
                'frais_gestion' => (float) $assocAbo->abonnement->frais_gestion_cycle,
                'abonnement_nom' => $assocAbo->abonnement->nom,
                'has_abonnement' => true,
            ];
        }

        return ['frais_gestion' => 0, 'abonnement_nom' => null, 'has_abonnement' => false];
    }

    /**
     * Informations de la devise active d'une association, prêtes pour le front.
     */
    private function formatDevise(?Devise $devise): ?array
    {
        if (! $devise) {
            return null;
        }

        return [
            'id' => $devise->id,
            'code' => $devise->code_devise,
            'nom' => $devise->nom_devise,
            'symbole' => $devise->symbole ?: $devise->code_devise,
            'supporte_cinetpay' => (bool) $devise->supporte_cinetpay,
        ];
    }

    /**
     * Devises actives que l'association peut choisir pour un cycle.
     */
    private function devisesDisponiblesPour(?int $assocId): array
    {
        return Devise::actifsPourAssociation($assocId)
            ->map(fn (Devise $d) => [
                'id' => $d->id,
                'code' => $d->code_devise,
                'nom' => $d->nom_devise,
                'symbole' => $d->symbole ?: $d->code_devise,
                'supporte_cinetpay' => (bool) $d->supporte_cinetpay,
            ])
            ->values()
            ->all();
    }

    /**
     * Résout la devise choisie pour un cycle. Une devise fournie doit être
     * active pour l'association, sinon on retombe sur la devise par défaut.
     */
    private function resoudreDeviseCycle(?int $assocId, $deviseId, bool $strict = false): ?Devise
    {
        $devises = Devise::actifsPourAssociation($assocId);

        if ($deviseId !== null && $deviseId !== '') {
            $devise = $devises->firstWhere('id', (int) $deviseId);

            if (! $devise && $strict) {
                throw ValidationException::withMessages([
                    'devise_id' => "La devise sélectionnée n'est pas active pour votre association.",
                ]);
            }

            if ($devise) {
                return $devise;
            }
        }

        return Devise::defautPourAssociation($assocId);
    }

    /**
     * Périodicités effectivement autorisées pour l'association.
     *
     * Une périodicité définie par l'association masque la périodicité standard
     * de même code (y compris lorsqu'elle est désactivée), afin que le
     * paramétrage de l'association soit toujours celui appliqué.
     */
    private function periodicitesAutorisees(?int $assocId)
    {
        return Periodicite::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->where('association_id', $assocId)->orWhereNull('association_id');
            })
            ->orderByRaw('association_id IS NULL')
            ->orderBy('id')
            ->get()
            ->unique('code_periodicite')
            ->filter(fn (Periodicite $p) => (bool) $p->actif)
            ->values();
    }

    /**
     * Périodicités actives que l'association peut utiliser pour un cycle.
     */
    private function periodicitesDisponiblesPour(?int $assocId): array
    {
        return $this->periodicitesAutorisees($assocId)
            ->map(fn (Periodicite $p) => [
                'id' => $p->id,
                'code_periodicite' => $p->code_periodicite,
                'description' => $p->description,
                'duree_jours' => $p->duree_jours !== null ? (int) $p->duree_jours : null,
                'duree_mois' => $p->duree_mois !== null ? (int) $p->duree_mois : null,
                'est_defaut' => (bool) $p->est_defaut,
            ])
            ->all();
    }

    /**
     * Résout la périodicité choisie parmi celles autorisées pour l'association.
     */
    private function resoudrePeriodicite(?int $assocId, $periodiciteId, ?string $code = null): ?Periodicite
    {
        $periodicites = $this->periodicitesAutorisees($assocId);

        if ($periodiciteId !== null && $periodiciteId !== '') {
            return $periodicites->firstWhere('id', (int) $periodiciteId);
        }

        if ($code !== null && $code !== '') {
            return $periodicites->firstWhere('code_periodicite', strtolower(trim($code)));
        }

        return null;
    }

    /**
     * Devise figée dans un cycle existant (snapshot), avec repli sur la devise
     * active de l'association pour les cycles historiques.
     */
    private function formatDeviseCycle(Cycle $cycle, ?Devise $deviseActive = null): ?array
    {
        $cycle->loadMissing('devise');

        $code = $cycle->devise_code ?: ($cycle->devise?->code_devise ?: $deviseActive?->code_devise);
        $symbole = $cycle->devise_symbole
            ?: ($cycle->devise?->symbole ?: $deviseActive?->symbole);

        if (! $code && ! $deviseActive) {
            return null;
        }

        return [
            'id' => $cycle->devise_id ?: $deviseActive?->id,
            'code' => $code,
            'nom' => $cycle->devise?->nom_devise ?: $deviseActive?->nom_devise,
            'symbole' => $symbole ?: $code ?: 'FCFA',
            'supporte_cinetpay' => (bool) ($cycle->devise?->supporte_cinetpay ?? $deviseActive?->supporte_cinetpay),
        ];
    }

    /**
     * Modèles de cautions actifs pour l'association et la devise du cycle.
     */
    private function modelesCautionsPour(?int $assocId): array
    {
        if (! $assocId) {
            return [];
        }

        return ModeleCaution::withoutGlobalScopes()
            ->where('association_id', $assocId)
            ->where('est_actif', true)
            ->orderBy('nom')
            ->get()
            ->map(fn (ModeleCaution $m) => [
                'id' => $m->id,
                'nom' => $m->nom,
                'montant' => (float) $m->montant,
                'devise_id' => $m->devise_id,
            ])
            ->values()
            ->all();
    }

    /**
     * Indique si un membre a déjà déposé une caution sur ce cycle.
     */
    private function cautionDejaDeposee(Cycle $cycle): bool
    {
        return Caution::withoutGlobalScopes()
            ->where('cycle_id', $cycle->id)
            ->exists();
    }

    /**
     * Statuts membres disponibles pour l'association : statuts globaux + personnalisés.
     */
    private function statutsMembresDisponibles(?int $assocId)
    {
        return StatutMembre::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->whereNull('association_id');
                if ($assocId !== null) {
                    $q->orWhere('association_id', $assocId);
                }
            })
            // Les rôles/statuts créés par l'association priment sur les globaux de même code.
            ->orderByRaw('association_id IS NULL')
            ->orderBy('id')
            ->get()
            // Ne proposer que les statuts encore actifs (les désactivés ne doivent
            // plus apparaître dans les sélections de statut).
            ->where('actif', true)
            ->unique('code_statut')
            ->values();
    }

    /**
     * Identifiants des statuts autorisés par défaut (le statut "actif", sinon le premier).
     */
    private function statutsAutorisesDefaut($statuts): array
    {
        $actifs = $statuts
            ->filter(fn ($s) => AccountStatus::normalize($s->code_statut) === AccountStatus::ACTIF)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if (! empty($actifs)) {
            return $actifs;
        }

        return $statuts->pluck('id')->take(1)->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Résout les statuts autorisés d'un cycle en identifiants + codes techniques.
     *
     * @return array{0: array<int>, 1: array<int, string>}
     */
    private function resoudreStatutsAutorises(?array $statutIds, ?int $assocId): array
    {
        $statuts = $this->statutsMembresDisponibles($assocId);

        $ids = collect($statutIds ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            $ids = collect($this->statutsAutorisesDefaut($statuts));
        }

        $codes = $statuts
            ->whereIn('id', $ids)
            ->pluck('code_statut')
            ->map(fn ($code) => AccountStatus::normalize($code))
            ->unique()
            ->values()
            ->all();

        if (empty($codes)) {
            $codes = [AccountStatus::ACTIF];
        }

        return [$ids->values()->all(), $codes];
    }

    /**
     * Membre dont le statut réel n'est pas autorisé par le cycle.
     *
     * @return array<int, string>
     */
    private function membresAvecStatutInterdit(array $memberIds, array $codesAutorises): array
    {
        if (empty($memberIds)) {
            return [];
        }

        return members::whereIn('id', $memberIds)
            ->get()
            ->filter(fn ($m) => ! in_array(AccountStatus::memberCode($m), $codesAutorises, true))
            ->map(fn ($m) => trim($m->prenom.' '.$m->nom))
            ->values()
            ->all();
    }

    /**
     * Prépare les membres disponibles pour le formulaire de cycle,
     * en exposant leur statut réel pour le filtrage côté interface.
     */
    private function categoriesMembresDisponibles(?int $assocId)
    {
        $categories = CategorieMembre::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->whereNull('association_id');
                if ($assocId !== null) {
                    $q->orWhere('association_id', $assocId);
                }
            })
            ->orderByRaw('association_id IS NULL')
            ->orderBy('id')
            ->get();

        $codesGlobalementDesactives = $categories
            ->whereNull('association_id')
            ->where('actif', false)
            ->pluck('code_categorie');

        return $categories
            ->reject(fn (CategorieMembre $cat) => $codesGlobalementDesactives->contains($cat->code_categorie))
            ->unique('code_categorie')
            ->where('actif', true)
            ->values();
    }

    private function membresDisponiblesPourCycle(array $membresDuCycleIds = [])
    {
        return members::with(['categorieModel' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('nom')
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'nom' => $m->prenom.' '.$m->nom,
                'telephone' => $m->telephone,
                'statut_id' => $m->statut_id,
                'statut_code' => AccountStatus::memberCode($m),
                'statut_nom' => $m->statut_nom,
                'categorie_id' => $m->categorie_membre_id,
                'categorie_code' => $m->categorieModel?->code_categorie,
                'categorie_nom' => $m->categorieModel?->nom,
                'dans_cycle' => in_array($m->id, $membresDuCycleIds),
            ]);
    }

    /**
     * Formulaire nouveau cycle (Image 06)
     */
    public function create()
    {
        $this->checkGestionnaire();

        $assocId = Auth::user()?->effectiveAssociationId();
        $statuts = $this->statutsMembresDisponibles($assocId);
        $aboInfo = $this->getAbonnementInfo($assocId);
        $deviseActive = Devise::activePourAssociation($assocId);
        $typesPieces = TypePieceIdentite::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->where('association_id', $assocId)->orWhereNull('association_id');
            })
            ->where('statut', true)
            ->get();

        return Inertia::render('Cycles/Create', [
            'membresDisponibles' => $this->membresDisponiblesPourCycle(),
            'membresDuCycle' => [],
            'statutsDisponibles' => $statuts,
            'categoriesDisponibles' => $this->categoriesMembresDisponibles($assocId),
            'statutsAutorisesDefaut' => $this->statutsAutorisesDefaut($statuts),
            'typesPieces' => $typesPieces,
            'fraisGestionAbonnement' => $aboInfo['frais_gestion'],
            'abonnementActifNom' => $aboInfo['abonnement_nom'],
            'deviseActive' => $this->formatDevise($deviseActive),
            'deviseDefaut' => $this->formatDevise($deviseActive),
            'devisesDisponibles' => $this->devisesDisponiblesPour($assocId),
            'periodicitesDisponibles' => $this->periodicitesDisponiblesPour($assocId),
            'modelesCautions' => $this->modelesCautionsPour($assocId),
            'cautionVerrouillee' => false,
            'deviseChangee' => false,
        ]);
    }

    /**
     * Enregistrer un nouveau cycle (brouillon) avec ses membres
     */
    public function store(Request $request)
    {
        $this->checkGestionnaire();

        $data = $request->validate([
            'cycle_parent_id' => 'nullable|exists:cycles,id',
            'libelle' => 'required|string',
            'montant_cotisation' => 'required|numeric|min:1',
            'montant_caution' => 'nullable|numeric|min:0',
            'periodicite' => 'required|string',
            'periodicite_id' => 'nullable|integer',
            'date_debut' => 'required|date',
            'delai_tolerance_jours' => 'nullable|integer|min:0',
            'montant_penalite' => 'nullable|numeric|min:0',
            'frais_gestion' => 'nullable|numeric|min:0',
            'statuts_autorises' => 'nullable|array',
            'statuts_autorises.*' => 'integer|exists:statuts_membres,id',
            'membres' => 'nullable|array',
            'devise_id' => 'nullable|integer|exists:devises,id',
        ]);

        $assocId = Auth::user()?->effectiveAssociationId();
        if (! $assocId && ! empty($data['cycle_parent_id'])) {
            $assocId = Cycle::where('id', $data['cycle_parent_id'])->value('association_id');
        }

        [$statutsAutorises, $codesAutorises] = $this->resoudreStatutsAutorises(
            $data['statuts_autorises'] ?? null,
            $assocId
        );

        $membresInterdits = $this->membresAvecStatutInterdit(
            $request->input('membres', []),
            $codesAutorises
        );
        if (! empty($membresInterdits)) {
            throw ValidationException::withMessages([
                'membres' => 'Ces membres ont un statut non autorisé pour ce cycle : '.implode(', ', $membresInterdits).'.',
            ]);
        }

        // Périodicité : celle paramétrée par l'association (prioritaire) ou un
        // code standard historique. La périodicité personnalisée est aussi
        // référencée via periodicite_id pour connaître ses durées réelles.
        $periodiciteId = $data['periodicite_id'] ?? null;
        $periodiciteModele = $this->resoudrePeriodicite($assocId, $periodiciteId, $data['periodicite'] ?? null);

        if ($periodiciteId !== null && $periodiciteId !== '' && ! $periodiciteModele) {
            throw ValidationException::withMessages([
                'periodicite_id' => "La périodicité sélectionnée n'est pas active pour votre association.",
            ]);
        }

        $periodicite = $periodiciteModele?->code_periodicite
            ?? strtolower(trim($data['periodicite']));

        $validPeriodicites = ['mensuelle', 'trimestrielle', 'semestrielle', 'annuelle', 'journalier', 'hebdomadaire'];
        if (! $periodiciteModele && ! in_array($periodicite, $validPeriodicites, true)) {
            $periodicite = 'mensuelle';
        }

        // Calcul automatique obligatoire de la date de fin (jamais saisie manuellement)
        // Durée réelle du tour = Périodicité + Délai de tolérance
        $membresIds = $request->input('membres', []);
        $nbMembres = max(1, count($membresIds));
        $tolerance = (int) ($data['delai_tolerance_jours'] ?? 0);
        $dateDebut = Carbon::parse($data['date_debut']);
        $dateFin = $this->calculerDateFinAutomatique($dateDebut, $periodicite, $nbMembres, $tolerance, $periodiciteModele);

        $userId = Auth::id() ?? 1;

        // Frais de gestion imposés par l'abonnement actif de l'association
        $aboInfo = $this->getAbonnementInfo($assocId);
        $fraisGestion = $aboInfo['has_abonnement'] ? $aboInfo['frais_gestion'] : ($data['frais_gestion'] ?? 0);

        // Lot 1 : la devise choisie (ou la devise par défaut) est copiée puis figée.
        $devise = $this->resoudreDeviseCycle($assocId, $data['devise_id'] ?? null, true);

        $cycle = Cycle::create([
            'association_id' => $assocId,
            'cycle_parent_id' => $data['cycle_parent_id'] ?? null,
            'libelle' => $data['libelle'],
            'montant_cotisation' => $data['montant_cotisation'],
            'montant_caution' => $data['montant_caution'] ?? 0,
            'statuts_autorises' => $statutsAutorises,
            'periodicite' => $periodicite,
            'periodicite_id' => $periodiciteModele?->id,
            'devise_id' => $devise?->id,
            'devise_code' => $devise?->code_devise,
            'devise_symbole' => $devise?->symbole ?: $devise?->code_devise,
            'date_debut' => $dateDebut->toDateString(),
            'date_fin' => $dateFin->toDateString(),
            'delai_tolerance_jours' => $tolerance,
            'montant_penalite' => $data['montant_penalite'] ?? 0,
            'frais_gestion' => $fraisGestion,
            'statut' => 'brouillon',
            'createur_id' => $userId,
        ]);

        // Enregistrement des membres sélectionnés dans la table pivot cycle_member
        if (! empty($membresIds)) {
            foreach ($membresIds as $index => $memberId) {
                CycleMembers::create([
                    'cycle_id' => $cycle->id,
                    'member_id' => $memberId,
                    'rang' => $index + 1,
                ]);
            }
        }

        if (! empty($data['cycle_parent_id'])) {
            AuditLog::create([
                'association_id' => $assocId,
                'user_id' => Auth::id(),
                'action' => 'relance_cycle',
                'model_type' => 'Cycle',
                'model_id' => $cycle->id,
                'nouvelles_valeurs' => ['cycle_parent_id' => $data['cycle_parent_id'], 'libelle' => $cycle->libelle],
                'ip_address' => $request->ip(),
            ]);
        } else {
            AuditLog::create([
                'association_id' => $cycle->association_id,
                'user_id' => Auth::id(),
                'action' => 'creation_cycle',
                'model_type' => 'Cycle',
                'model_id' => $cycle->id,
                'nouvelles_valeurs' => [
                    'libelle' => $cycle->libelle,
                    'montant_cotisation' => $cycle->montant_cotisation,
                    'periodicite' => $cycle->periodicite,
                    'date_debut' => $cycle->date_debut,
                    'nb_membres' => count($membresIds),
                    'statuts_autorises' => $statutsAutorises,
                ],
                'ip_address' => $request->ip(),
            ]);
        }

        // Si la date de début est aujourd'hui ou antérieure, démarrer immédiatement le cycle (si cautions OK)
        $this->traiterDemarrageAutomatique();

        $msg = ! empty($data['cycle_parent_id'])
            ? "Le cycle « {$cycle->libelle} » a été relancé avec succès."
            : 'Cycle créé avec succès.';

        return redirect()->route('cycles.index')->with('success', $msg);
    }

    /**
     * Affichage du tableau matriciel du cycle (Image 07)
     */
    public function show(Cycle $cycle)
    {
        // Auto-réparation si un cycle actif n'a aucun tour ouvert et a un tour 1 en brouillon (ex: relance)
        if ($cycle->statut === 'actif' && ! $cycle->tours()->where('statut', 'ouvert')->exists()) {
            $premierTourBrouillon = $cycle->tours()->whereIn('statut', ['brouillon', 'en_attente'])->orderBy('numero')->first();
            if ($premierTourBrouillon) {
                $premierTourBrouillon->update(['statut' => 'ouvert']);
            }
        }

        $cycle->load([
            'devise',
            'membres' => fn ($q) => $q->orderBy('cycle_member.rang'),
            'tours' => fn ($q) => $q->orderBy('numero'),
            'tours.beneficiaire',
            'tours.cotisations.membre',
            'tours.cotisations.paiements',
            'tours.cotisations.penalite',
        ]);

        $membres = $cycle->membres->map(fn ($m) => [
            'id' => $m->id,
            'nom' => $m->prenom.' '.$m->nom,
            'rang' => $m->pivot->rang,
        ]);

        $tours = $cycle->tours->map(function ($tour) use ($cycle) {
            $toleranceJours = $cycle->delai_tolerance_jours ?? 0;
            $isRetardApplicable = false;
            if ($tour->date_prevue) {
                $limite = Carbon::parse($tour->date_prevue)->addDays($toleranceJours);
                $isRetardApplicable = Carbon::today()->greaterThan($limite);
            }

            return [
                'id' => $tour->id,
                'numero' => $tour->numero,
                'date_prevue' => $tour->date_prevue,
                'statut' => $tour->statut,
                'distribue_le' => $tour->distribue_le,
                'is_retard_applicable' => $isRetardApplicable,
                'beneficiaire' => $tour->beneficiaire ? [
                    'id' => $tour->beneficiaire->id,
                    'nom' => $tour->beneficiaire->prenom.' '.$tour->beneficiaire->nom,
                ] : null,
                'cotisations' => $tour->cotisations->map(function ($c) {
                    $reste = max(0, $c->montant_attendu - $c->montant_paye);

                    return [
                        'id' => $c->id,
                        'membre_id' => $c->membre_id,
                        'montant_attendu' => $c->montant_attendu,
                        'montant_paye' => $c->montant_paye,
                        'statut' => $c->statut,
                        'reste_du' => $reste,
                        'paiements' => $c->paiements->map(fn ($p) => [
                            'id' => $p->id,
                            'montant' => $p->montant,
                            'date_paiement' => $p->date_paiement,
                            'mode' => $p->mode,
                            'annule' => (bool) $p->annule,
                            'motif_annulation' => $p->motif_annulation,
                        ]),
                        'penalite' => $c->penalite ? [
                            'id' => $c->penalite->id,
                            'montant' => $c->penalite->montant,
                            'statut' => $c->penalite->statut,
                            'motif_annulation' => $c->penalite->motif_annulation,
                        ] : null,
                    ];
                }),
            ];
        });

        $tourOuvert = $cycle->tours->where('statut', 'ouvert')->first();

        $cautions = Caution::withoutGlobalScopes()
            ->where('cycle_id', $cycle->id)
            ->get()
            ->keyBy('member_id')
            ->map(fn ($c) => [
                'id' => $c->id,
                'member_id' => $c->member_id,
                'montant_initial' => (float) $c->montant_initial,
                'montant_restant' => (float) $c->montant_restant,
                'statut' => $c->statut,
                'date_depot' => $c->date_depot ? $c->date_depot->toDateString() : null,
            ]);

        $assocId = Auth::user()?->effectiveAssociationId() ?? $cycle->association_id;
        // Tous les moyens de paiement actifs de l'association (en ligne + manuels : Orange Money, MTN, Wave, Espèces, etc.)
        $moyensPaiementManuel = MoyenPaiement::actifsPourAssociation($assocId);

        return Inertia::render('Cycles/Tableau', [
            'cycle' => [
                'id' => $cycle->id,
                'libelle' => $cycle->libelle,
                'statut' => $cycle->statut,
                'montant_cotisation' => $cycle->montant_cotisation,
                'montant_caution' => (float) ($cycle->montant_caution ?? 0),
                'delai_tolerance_jours' => (int) ($cycle->delai_tolerance_jours ?? 0),
                'periodicite' => $cycle->periodicite,
                'date_debut' => $cycle->date_debut,
                'date_fin' => $cycle->date_fin,
                'frais_gestion' => $cycle->frais_gestion ?? 0,
                'devise_id' => $cycle->devise_id,
                'devise_code' => $cycle->devise_code ?: ($cycle->devise?->code_devise),
                'devise_symbole' => $cycle->devise_symbole ?: ($cycle->devise?->symbole ?: ($cycle->devise?->code_devise ?: 'FCFA')),
            ],
            'membres' => $membres,
            'tours' => $tours,
            'cautions' => $cautions,
            'moyensPaiementManuel' => $moyensPaiementManuel,
            'tourOuvert' => $tourOuvert ? [
                'id' => $tourOuvert->id,
                'numero' => $tourOuvert->numero,
                'beneficiaire' => $tourOuvert->beneficiaire ? $tourOuvert->beneficiaire->prenom.' '.$tourOuvert->beneficiaire->nom : null,
            ] : null,
        ]);
    }

    /**
     * Éditer le cycle (mode brouillon)
     */
    public function edit(Cycle $cycle)
    {
        $this->checkGestionnaire();

        if ($cycle->statut !== 'brouillon') {
            return redirect()->route('cycles.show', $cycle->id)->with('error', 'Seul un cycle au statut brouillon peut être modifié.');
        }

        return Inertia::render('Cycles/Create', $this->donneesFormulaireCycle($cycle, false));
    }

    /**
     * Consultation seule des paramètres ayant servi à créer le cycle.
     */
    public function parametres(Cycle $cycle)
    {
        $this->checkPermission('voir_parametres_cycle');

        return Inertia::render('Cycles/Create', $this->donneesFormulaireCycle($cycle, true));
    }

    /**
     * Données du formulaire de création, utilisées en édition et en consultation.
     *
     * @return array<string, mixed>
     */
    private function donneesFormulaireCycle(Cycle $cycle, bool $readOnly): array
    {
        $cycle->load(['membres' => function ($q) {
            $q->orderBy('cycle_member.rang');
        }]);

        $membresDuCycle = $cycle->membres->map(fn ($m) => [
            'id' => $m->id,
            'nom' => $m->prenom.' '.$m->nom,
            'telephone' => $m->telephone,
            'statut_id' => $m->statut_id,
            'statut_code' => AccountStatus::memberCode($m),
            'statut_nom' => $m->statut_nom,
            'rang' => $m->pivot->rang,
        ]);

        $membresIds = $cycle->membres->pluck('id')->toArray();

        $assocId = $cycle->association_id ?? Auth::user()?->effectiveAssociationId();
        $statuts = $this->statutsMembresDisponibles($assocId);
        $statutsCycle = is_array($cycle->statuts_autorises) && ! empty($cycle->statuts_autorises)
            ? array_map('intval', $cycle->statuts_autorises)
            : $this->statutsAutorisesDefaut($statuts);

        $aboInfo = $this->getAbonnementInfo($assocId);
        $deviseActive = Devise::activePourAssociation($assocId);
        $deviseCycle = $this->formatDeviseCycle($cycle, $deviseActive);
        $devisesDisponibles = Devise::actifsPourAssociation($assocId);

        // Si la devise du brouillon n'est plus active, on repart de la devise
        // par défaut pour que le sélecteur propose une valeur valide.
        if ($cycle->devise_id && ! $devisesDisponibles->firstWhere('id', (int) $cycle->devise_id)) {
            $cycle->devise_id = $deviseActive?->id;
        }

        $typesPieces = TypePieceIdentite::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->where('association_id', $assocId)->orWhereNull('association_id');
            })
            ->where('statut', true)
            ->get();

        return [
            'cycle' => $cycle,
            'membresDuCycle' => $membresDuCycle,
            'membresDisponibles' => $this->membresDisponiblesPourCycle($membresIds),
            'statutsDisponibles' => $statuts,
            'categoriesDisponibles' => $this->categoriesMembresDisponibles($assocId),
            'statutsAutorisesDefaut' => $statutsCycle,
            'typesPieces' => $typesPieces,
            'fraisGestionAbonnement' => $aboInfo['frais_gestion'],
            'abonnementActifNom' => $aboInfo['abonnement_nom'],
            'deviseActive' => $deviseCycle,
            'deviseDefaut' => $this->formatDevise($deviseActive),
            'devisesDisponibles' => $this->devisesDisponiblesPour($assocId),
            'periodicitesDisponibles' => $this->periodicitesDisponiblesPour($assocId),
            'modelesCautions' => $this->modelesCautionsPour($assocId),
            'cautionVerrouillee' => $this->cautionDejaDeposee($cycle),
            'deviseChangee' => false,
            'readOnly' => $readOnly,
        ];
    }

    /**
     * Vérifie les cautions obligatoires des membres d'un cycle avant démarrage.
     * Retourne la liste des membres n'ayant pas réglé leur caution complète.
     */
    private function verifierCautionsCycle(Cycle $cycle): array
    {
        $montantCaution = (float) ($cycle->montant_caution ?? 0);
        if ($montantCaution <= 0) {
            return [];
        }

        $participants = CycleMembers::where('cycle_id', $cycle->id)
            ->with('member')
            ->orderBy('rang')
            ->get();

        $unpaid = [];
        foreach ($participants as $cm) {
            $paye = (float) Caution::withoutGlobalScopes()
                ->where('cycle_id', $cycle->id)
                ->where('member_id', $cm->member_id)
                ->where('statut', '!=', 'restituee')
                ->sum('montant_initial');

            if ($paye < $montantCaution) {
                $unpaid[] = [
                    'member_id' => $cm->member_id,
                    'nom' => $cm->member ? ($cm->member->prenom.' '.$cm->member->nom) : 'Membre #'.$cm->member_id,
                    'telephone' => $cm->member ? $cm->member->telephone : '',
                    'montant_caution' => $montantCaution,
                    'montant_paye' => $paye,
                    'montant_manquant' => $montantCaution - $paye,
                ];
            }
        }

        return $unpaid;
    }

    /**
     * Enregistrer le dépôt de caution d'un membre pour un cycle
     */
    public function enregistrerCaution(Request $request, Cycle $cycle)
    {
        $this->checkPermission('enregistrer_paiement');

        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'montant' => 'required|numeric|min:1',
            'date_depot' => 'nullable|date',
        ]);

        $caution = Caution::withoutGlobalScopes()
            ->where('cycle_id', $cycle->id)
            ->where('member_id', $validated['member_id'])
            ->first();

        if ($caution) {
            $caution->update([
                'montant_initial' => $caution->montant_initial + $validated['montant'],
                'montant_restant' => $caution->montant_restant + $validated['montant'],
                'date_depot' => $validated['date_depot'] ?? now()->toDateString(),
                'statut' => 'active',
            ]);
        } else {
            $caution = Caution::create([
                'association_id' => Auth::user()?->effectiveAssociationId() ?? $cycle->association_id,
                'member_id' => $validated['member_id'],
                'cycle_id' => $cycle->id,
                'montant_initial' => $validated['montant'],
                'montant_restant' => $validated['montant'],
                'date_depot' => $validated['date_depot'] ?? now()->toDateString(),
                'statut' => 'active',
            ]);
        }

        AuditLog::create([
            'association_id' => $cycle->association_id,
            'user_id' => Auth::id(),
            'action' => 'depot_caution',
            'model_type' => 'Caution',
            'model_id' => $caution->id,
            'nouvelles_valeurs' => ['cycle_id' => $cycle->id, 'member_id' => $validated['member_id'], 'montant' => $validated['montant']],
            'ip_address' => $request->ip(),
        ]);

        return back()->with(
            'success',
            'Caution de '.number_format((float) $validated['montant'], 0, ',', ' ')
            .' '.$cycle->devise_symbole_affiche.' enregistrée avec succès.'
        );
    }

    /**
     * Démarrer le cycle et générer les tours et cotisations (avec vérification des cautions)
     */
    public function demarrer(Request $request, Cycle $cycle)
    {
        $this->checkPermission('demarrer_cycle');

        if ($cycle->statut !== 'brouillon') {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'Le cycle est déjà démarré.'], 422);
            }

            return redirect()->back()->with('error', 'Le cycle est déjà démarré.');
        }

        $participants = CycleMembers::where('cycle_id', $cycle->id)
            ->orderBy('rang')
            ->get();

        if ($participants->count() == 0) {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'Aucun membre dans le cycle.'], 422);
            }

            return redirect()->back()->with('error', 'Aucun membre dans le cycle.');
        }

        // Vérification des cautions obligatoires
        $unpaidMembers = $this->verifierCautionsCycle($cycle);
        $actionCaution = $request->input('action_caution'); // null | 'retirer_non_payes' | 'demarrer_sans_retrait'

        if (! empty($unpaidMembers) && empty($actionCaution)) {
            if ($request->wantsJson()) {
                return response()->json([
                    'requires_caution_confirmation' => true,
                    'message' => "Certains membres n'ont pas payé leur caution. Souhaitez-vous les retirer du cycle ?",
                    'unpaid_members' => $unpaidMembers,
                    'devise_symbole' => $cycle->devise_symbole_affiche,
                ], 200);
            }

            return redirect()->back()->with('caution_warning', [
                'cycle_id' => $cycle->id,
                'message' => "Certains membres n'ont pas payé leur caution. Souhaitez-vous les retirer du cycle ?",
                'unpaid_members' => $unpaidMembers,
                'devise_symbole' => $cycle->devise_symbole_affiche,
            ]);
        }

        DB::beginTransaction();
        try {
            if (! empty($unpaidMembers) && $actionCaution === 'retirer_non_payes') {
                $unpaidIds = array_column($unpaidMembers, 'member_id');

                CycleMembers::where('cycle_id', $cycle->id)
                    ->whereIn('member_id', $unpaidIds)
                    ->delete();

                // Réordonner les rangs des membres restants
                $restants = CycleMembers::where('cycle_id', $cycle->id)->orderBy('rang')->get();
                if ($restants->count() < 2) {
                    DB::rollBack();
                    $msg = 'Impossible de démarrer le cycle : il faut au minimum 2 membres après retrait des cautions non réglées (restants : '.$restants->count().').';

                    return $request->wantsJson()
                        ? response()->json(['error' => $msg], 422)
                        : redirect()->back()->with('error', $msg);
                }

                foreach ($restants as $idx => $cm) {
                    $cm->update(['rang' => $idx + 1]);
                }

                // Recalculer date_fin avec le nouveau nombre de membres
                $nouvelleDateFin = $this->calculerDateFinAutomatique(
                    Carbon::parse($cycle->date_debut),
                    $cycle->periodicite,
                    $restants->count(),
                    (int) ($cycle->delai_tolerance_jours ?? 0),
                    $cycle->periodiciteDetails
                );
                $cycle->update(['date_fin' => $nouvelleDateFin->toDateString()]);

                // Notifications de retrait + Journal d'audit
                foreach ($unpaidMembers as $um) {
                    Notification::create([
                        'association_id' => $cycle->association_id,
                        'member_id' => $um['member_id'],
                        'type' => 'retrait_caution',
                        'titre' => "Retrait du cycle : {$cycle->libelle}",
                        'message' => "Vous avez été retiré du cycle car votre caution obligatoire n'a pas été réglée.",
                        'cycle_id' => $cycle->id,
                        'lue' => false,
                    ]);
                }

                AuditLog::create([
                    'association_id' => $cycle->association_id,
                    'user_id' => Auth::id(),
                    'action' => 'retrait_membres_caution_impayee',
                    'model_type' => 'Cycle',
                    'model_id' => $cycle->id,
                    'nouvelles_valeurs' => ['membres_retires' => $unpaidMembers],
                    'ip_address' => $request->ip(),
                ]);
            }

            (new TourService)->genererTours($cycle);
            $cycle->update(['statut' => 'actif']);

            AuditLog::create([
                'association_id' => $cycle->association_id,
                'user_id' => Auth::id(),
                'action' => 'demarrage_cycle',
                'model_type' => 'Cycle',
                'model_id' => $cycle->id,
                'nouvelles_valeurs' => [
                    'libelle' => $cycle->libelle,
                    'nb_participants' => CycleMembers::where('cycle_id', $cycle->id)->count(),
                ],
                'ip_address' => $request->ip(),
            ]);

            // Notifier tous les membres restants du démarrage
            $membresRestants = CycleMembers::where('cycle_id', $cycle->id)->get();
            foreach ($membresRestants as $mr) {
                Notification::create([
                    'association_id' => $cycle->association_id,
                    'member_id' => $mr->member_id,
                    'type' => 'cycle_demarre',
                    'titre' => "Cycle démarré : {$cycle->libelle}",
                    'message' => "Le cycle {$cycle->libelle} a démarré.",
                    'cycle_id' => $cycle->id,
                    'lue' => false,
                ]);
            }

            // Notification globale pour le tableau de bord association
            Notification::create([
                'association_id' => $cycle->association_id,
                'type' => 'cycle_demarre',
                'titre' => "Cycle démarré : {$cycle->libelle}",
                'message' => "Le cycle {$cycle->libelle} a démarré. {$membresRestants->count()} tour(s) ont été générés.",
                'cycle_id' => $cycle->id,
                'lue' => false,
            ]);

            DB::commit();

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'redirect' => route('cycles.show', $cycle->id),
                    'message' => 'Cycle démarré et tours générés avec succès.',
                ]);
            }

            return redirect()->route('cycles.show', $cycle->id)->with('success', 'Cycle démarré et tours générés avec succès.');
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->wantsJson()) {
                return response()->json(['error' => $e->getMessage()], 500);
            }

            return redirect()->back()->with('error', 'Erreur lors du démarrage : '.$e->getMessage());
        }
    }

    /**
     * Changer l'ordre / bénéficiaire par les flèches monter/descendre sur les membres (Demande utilisateur)
     */
    public function swapRangMembre(Request $request, Cycle $cycle, members $membre)
    {
        $this->checkPermission('changer_beneficiaire');

        $direction = $request->input('direction'); // 'up' ou 'down'
        if (! in_array($direction, ['up', 'down'])) {
            return redirect()->back()->with('error', 'Direction invalide.');
        }

        $currentEntry = CycleMembers::where('cycle_id', $cycle->id)->where('member_id', $membre->id)->first();
        if (! $currentEntry) {
            return redirect()->back()->with('error', 'Membre non trouvé dans ce cycle.');
        }

        $currentRang = $currentEntry->rang;
        $targetRang = $direction === 'up' ? $currentRang - 1 : $currentRang + 1;

        $targetEntry = CycleMembers::where('cycle_id', $cycle->id)->where('rang', $targetRang)->first();
        if (! $targetEntry) {
            return redirect()->back()->with('error', 'Impossible de déplacer ce membre dans cette direction.');
        }

        DB::transaction(function () use ($cycle, $currentEntry, $targetEntry, $currentRang, $targetRang) {
            // Swap dans cycle_member
            $currentEntry->update(['rang' => $targetRang]);
            $targetEntry->update(['rang' => $currentRang]);

            // Swap des bénéficiaires dans la table tours si les tours existent
            $tourCurrent = Tours::where('cycle_id', $cycle->id)->where('numero', $currentRang)->first();
            $tourTarget = Tours::where('cycle_id', $cycle->id)->where('numero', $targetRang)->first();

            if ($tourCurrent && $tourTarget) {
                // Ne pas modifier les tours déjà clôturés
                if (in_array($tourCurrent->statut, ['cloture', 'cloture_forcee', 'ferme']) || in_array($tourTarget->statut, ['cloture', 'cloture_forcee', 'ferme'])) {
                    throw new \Exception('Impossible de modifier le bénéficiaire d\'un tour déjà clôturé.');
                }

                $memberIdCurrent = $currentEntry->member_id;
                $memberIdTarget = $targetEntry->member_id;

                $tourCurrent->update(['beneficiaire_id' => $memberIdTarget]);
                $tourTarget->update(['beneficiaire_id' => $memberIdCurrent]);
            }
        });

        AuditLog::create([
            'association_id' => $cycle->association_id,
            'user_id' => Auth::id(),
            'action' => 'changement_ordre_beneficiaires',
            'model_type' => 'CycleMembers',
            'model_id' => $currentEntry->id,
            'nouvelles_valeurs' => [
                'cycle_id' => $cycle->id,
                'member_id' => $membre->id,
                'direction' => $direction,
                'ancien_rang' => $currentRang,
                'nouveau_rang' => $targetRang,
            ],
            'ip_address' => $request->ip(),
        ]);

        return redirect()->back()->with('success', 'Ordre des bénéficiaires mis à jour avec succès.');
    }

    /**
     * Clôture forcée d'un tour avec motif obligatoire
     */
    public function clotureForceeTour(Request $request, Cycle $cycle, Tours $tour)
    {
        $this->checkPermission('cloturer_tour');

        $request->validate([
            'motif' => 'required|string|min:3',
        ]);

        (new TourService)->cloturerTour($cycle, $tour, $request->input('motif'), Auth::id());

        AuditLog::create([
            'association_id' => $cycle->association_id,
            'user_id' => Auth::id(),
            'action' => 'cloture_tour',
            'model_type' => 'Tours',
            'model_id' => $tour->id,
            'nouvelles_valeurs' => [
                'cycle_id' => $cycle->id,
                'numero' => $tour->numero,
                'forcee' => true,
                'motif' => $request->input('motif'),
            ],
            'ip_address' => $request->ip(),
        ]);

        return redirect()->back()->with('success', "Le tour {$tour->numero} a fait l'objet d'une clôture forcée avec succès.");
    }

    /**
     * Clôturer le tour courant et ouvrir le suivant
     */
    public function cloturerTour(Cycle $cycle, Tours $tour)
    {
        $this->checkPermission('cloturer_tour');

        (new TourService)->cloturerTour($cycle, $tour, null, Auth::id());

        AuditLog::create([
            'association_id' => $cycle->association_id,
            'user_id' => Auth::id(),
            'action' => 'cloture_tour',
            'model_type' => 'Tours',
            'model_id' => $tour->id,
            'nouvelles_valeurs' => [
                'cycle_id' => $cycle->id,
                'numero' => $tour->numero,
                'forcee' => false,
            ],
            'ip_address' => request()->ip(),
        ]);

        return redirect()->back()->with('success', "Le tour {$tour->numero} a été clôturé.");
    }

    /**
     * Clôturer le cycle et restituer les cautions restantes
     */
    public function cloturer(Cycle $cycle)
    {
        $this->checkPermission('cloturer_cycle');

        $cycle->update(['statut' => 'termine']);
        TourService::restituerCautionsCycle($cycle, Auth::id());

        AuditLog::create([
            'association_id' => $cycle->association_id,
            'user_id' => Auth::id(),
            'action' => 'cloture_cycle',
            'model_type' => 'Cycle',
            'model_id' => $cycle->id,
            'nouvelles_valeurs' => [
                'libelle' => $cycle->libelle,
                'statut' => 'termine',
            ],
            'ip_address' => request()->ip(),
        ]);

        return redirect()->back()->with('success', 'Cycle clôturé et cautions restantes restituées avec succès.');
    }

    /**
     * Supprimer un cycle
     */
    public function destroy(Cycle $cycle)
    {
        $this->checkGestionnaire();

        if ($cycle->statut !== 'brouillon') {
            return redirect()->back()->with('error', 'Seul un cycle au statut brouillon peut être supprimé.');
        }

        $donneesCycle = [
            'libelle' => $cycle->libelle,
            'montant_cotisation' => $cycle->montant_cotisation,
            'statut' => $cycle->statut,
        ];
        $cycleId = $cycle->id;
        $assocId = $cycle->association_id;

        DB::transaction(function () use ($cycle) {
            // Supprimer les cotisations et pénalités associées aux tours du cycle
            $tourIds = $cycle->tours()->pluck('id')->toArray();
            if (! empty($tourIds)) {
                $cotisationIds = Cotisation::whereIn('tour_id', $tourIds)->pluck('id')->toArray();
                if (! empty($cotisationIds)) {
                    Penalites::whereIn('cotisation_id', $cotisationIds)->delete();
                    Paiements::whereIn('cotisation_id', $cotisationIds)->delete();
                    Cotisation::whereIn('id', $cotisationIds)->delete();
                }
                Tours::whereIn('id', $tourIds)->delete();
            }

            // Supprimer les liaisons cycle_member
            CycleMembers::where('cycle_id', $cycle->id)->delete();

            // Supprimer les notifications liées
            Notification::where('cycle_id', $cycle->id)->delete();

            // Supprimer le cycle
            $cycle->delete();
        });

        AuditLog::create([
            'association_id' => $assocId,
            'user_id' => Auth::id(),
            'action' => 'suppression_cycle',
            'model_type' => 'Cycle',
            'model_id' => $cycleId,
            'anciennes_valeurs' => $donneesCycle,
            'ip_address' => request()->ip(),
        ]);

        return redirect()->route('cycles.index')->with('success', 'Cycle brouillon supprimé avec succès.');
    }

    /**
     * Mettre à jour un cycle existant
     */
    public function update(Request $request, Cycle $cycle)
    {
        $this->checkGestionnaire();

        if ($cycle->statut !== 'brouillon') {
            return redirect()->route('cycles.show', $cycle->id)->with('error', 'Seul un cycle au statut brouillon peut être modifié.');
        }

        $data = $request->validate([
            'libelle' => 'required|string',
            'montant_cotisation' => 'required|numeric|min:1',
            'montant_caution' => 'nullable|numeric|min:0',
            'periodicite' => 'required|string',
            'periodicite_id' => 'nullable|integer',
            'date_debut' => 'required|date',
            'delai_tolerance_jours' => 'nullable|integer|min:0',
            'montant_penalite' => 'nullable|numeric|min:0',
            'frais_gestion' => 'nullable|numeric|min:0',
            'statuts_autorises' => 'nullable|array',
            'statuts_autorises.*' => 'integer|exists:statuts_membres,id',
            'membres' => 'nullable|array',
            'devise_id' => 'nullable|integer|exists:devises,id',
        ]);

        $assocId = $cycle->association_id ?? Auth::user()?->effectiveAssociationId();

        // Lot 12b : le montant de caution est figé dès qu'un dépôt existe.
        $cautionVerrouillee = $this->cautionDejaDeposee($cycle);
        if ($cautionVerrouillee && (float) ($data['montant_caution'] ?? 0) !== (float) ($cycle->montant_caution ?? 0)) {
            return back()->with('error', 'Le montant de caution ne peut plus être modifié : un membre a déjà déposé une caution sur ce cycle.');
        }

        [$statutsAutorises, $codesAutorises] = $this->resoudreStatutsAutorises(
            $data['statuts_autorises'] ?? null,
            $assocId
        );

        $membresInterdits = $this->membresAvecStatutInterdit(
            $request->input('membres', []),
            $codesAutorises
        );
        if (! empty($membresInterdits)) {
            throw ValidationException::withMessages([
                'membres' => 'Ces membres ont un statut non autorisé pour ce cycle : '.implode(', ', $membresInterdits).'.',
            ]);
        }

        // Périodicité : celle paramétrée par l'association (prioritaire) ou un
        // code standard historique. La périodicité personnalisée est aussi
        // référencée via periodicite_id pour connaître ses durées réelles.
        $periodiciteId = $data['periodicite_id'] ?? null;
        $periodiciteModele = $this->resoudrePeriodicite($assocId, $periodiciteId, $data['periodicite'] ?? null);

        if ($periodiciteId !== null && $periodiciteId !== '' && ! $periodiciteModele) {
            throw ValidationException::withMessages([
                'periodicite_id' => "La périodicité sélectionnée n'est pas active pour votre association.",
            ]);
        }

        $periodicite = $periodiciteModele?->code_periodicite
            ?? strtolower(trim($data['periodicite']));

        $validPeriodicites = ['mensuelle', 'trimestrielle', 'semestrielle', 'annuelle', 'journalier', 'hebdomadaire'];
        if (! $periodiciteModele && ! in_array($periodicite, $validPeriodicites, true)) {
            $periodicite = 'mensuelle';
            $periodiciteModele = null;
        }

        $membresIds = $request->input('membres', []);
        $nbMembres = max(1, count($membresIds));
        $tolerance = (int) ($data['delai_tolerance_jours'] ?? 0);
        $dateDebut = Carbon::parse($data['date_debut']);
        $dateFin = $this->calculerDateFinAutomatique($dateDebut, $periodicite, $nbMembres, $tolerance, $periodiciteModele);

        $aboInfo = $this->getAbonnementInfo($cycle->association_id ?? Auth::user()?->effectiveAssociationId());
        $fraisGestion = $aboInfo['has_abonnement'] ? $aboInfo['frais_gestion'] : ($data['frais_gestion'] ?? 0);

        $anciennesValeurs = $cycle->getOriginal();

        // Lot 1 : la devise peut être choisie tant que le cycle est en brouillon.
        // Elle est ensuite figée (id + code + symbole) sur le cycle.
        $assocId = $cycle->association_id ?? Auth::user()?->effectiveAssociationId();

        if (array_key_exists('devise_id', $data) && $data['devise_id'] !== null) {
            $deviseChoisie = $this->resoudreDeviseCycle($assocId, $data['devise_id'], true);
        } else {
            $deviseChoisie = $cycle->devise_id
                ? Devise::find($cycle->devise_id)
                : Devise::defautPourAssociation($assocId);
        }

        if ($cautionVerrouillee
            && $deviseChoisie
            && (int) $deviseChoisie->id !== (int) $cycle->devise_id) {
            return back()->with('error', 'La devise ne peut plus être modifiée : un membre a déjà déposé une caution sur ce cycle.');
        }

        $cycle->update([
            'libelle' => $data['libelle'],
            'montant_cotisation' => $data['montant_cotisation'],
            'montant_caution' => $cautionVerrouillee ? $cycle->montant_caution : ($data['montant_caution'] ?? 0),
            'statuts_autorises' => $statutsAutorises,
            'periodicite' => $periodicite,
            'periodicite_id' => $periodiciteModele?->id,
            'devise_id' => $deviseChoisie?->id ?: $cycle->devise_id,
            'devise_code' => $deviseChoisie?->code_devise ?: $cycle->devise_code,
            'devise_symbole' => $deviseChoisie
                ? ($deviseChoisie->symbole ?: $deviseChoisie->code_devise)
                : $cycle->devise_symbole,
            'date_debut' => $dateDebut->toDateString(),
            'date_fin' => $dateFin->toDateString(),
            'delai_tolerance_jours' => $tolerance,
            'montant_penalite' => $data['montant_penalite'] ?? 0,
            'frais_gestion' => $fraisGestion,
        ]);

        AuditLog::create([
            'association_id' => $cycle->association_id,
            'user_id' => Auth::id(),
            'action' => 'modification_cycle',
            'model_type' => 'Cycle',
            'model_id' => $cycle->id,
            'anciennes_valeurs' => $anciennesValeurs,
            'nouvelles_valeurs' => [
                'libelle' => $data['libelle'],
                'montant_cotisation' => $data['montant_cotisation'],
                'statuts_autorises' => $statutsAutorises,
            ],
            'ip_address' => $request->ip(),
        ]);

        // Mise à jour des membres du cycle si fourni
        if ($request->has('membres')) {
            CycleMembers::where('cycle_id', $cycle->id)->delete();
            foreach ($request->input('membres') as $index => $memberId) {
                CycleMembers::create([
                    'cycle_id' => $cycle->id,
                    'member_id' => $memberId,
                    'rang' => $index + 1,
                ]);
            }
        }

        // Si la date de début est aujourd'hui ou passée, démarrer immédiatement le cycle
        $this->traiterDemarrageAutomatique();

        return redirect()->route('cycles.index')->with('success', 'Cycle modifié avec succès.');
    }

    /**
     * Ajouter des membres à un cycle
     */
    public function ajoutermembres(Request $request, Cycle $cycle)
    {
        $this->checkPermission('creer_cycle');

        $data = $request->validate([
            'member_id' => 'nullable|exists:members,id',
            'membres' => 'nullable|array',
        ]);

        $memberIds = $request->input('membres', []);
        if ($request->filled('member_id')) {
            $memberIds[] = $request->input('member_id');
        }

        [, $codesAutorises] = $this->resoudreStatutsAutorises(
            is_array($cycle->statuts_autorises) ? $cycle->statuts_autorises : null,
            $cycle->association_id ?? Auth::user()?->effectiveAssociationId()
        );

        $membresInterdits = $this->membresAvecStatutInterdit($memberIds, $codesAutorises);
        if (! empty($membresInterdits)) {
            $message = 'Ces membres ont un statut non autorisé pour ce cycle : '.implode(', ', $membresInterdits).'.';

            return $request->wantsJson()
                ? response()->json(['message' => $message], 422)
                : redirect()->back()->with('error', $message);
        }

        $currentMaxRang = CycleMembers::where('cycle_id', $cycle->id)->max('rang') ?? 0;
        $ajoutes = [];

        foreach (array_unique($memberIds) as $mid) {
            $exists = CycleMembers::where('cycle_id', $cycle->id)->where('member_id', $mid)->exists();
            if (! $exists) {
                $currentMaxRang++;
                CycleMembers::create([
                    'cycle_id' => $cycle->id,
                    'member_id' => $mid,
                    'rang' => $currentMaxRang,
                ]);
                $ajoutes[] = $mid;
            }
        }

        if (! empty($ajoutes)) {
            AuditLog::create([
                'association_id' => $cycle->association_id,
                'user_id' => Auth::id(),
                'action' => 'ajout_membres_cycle',
                'model_type' => 'Cycle',
                'model_id' => $cycle->id,
                'nouvelles_valeurs' => [
                    'cycle_id' => $cycle->id,
                    'membres' => $ajoutes,
                    'nb_ajoutes' => count($ajoutes),
                ],
                'ip_address' => request()->ip(),
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Membres ajoutés avec succès']);
        }

        return redirect()->back()->with('success', 'Membres ajoutés au cycle avec succès.');
    }

    /**
     * Modifier l'ordre des rangs des membres du cycle
     */
    public function modifierrangs(Request $request, Cycle $cycle)
    {
        $this->checkPermission('creer_cycle');

        $data = $request->validate([
            'rangs' => 'required|array',
        ]);

        foreach ($data['rangs'] as $item) {
            if (isset($item['member_id']) && isset($item['rang'])) {
                CycleMembers::where('cycle_id', $cycle->id)
                    ->where('member_id', $item['member_id'])
                    ->update(['rang' => $item['rang']]);
            }
        }

        AuditLog::create([
            'association_id' => $cycle->association_id,
            'user_id' => Auth::id(),
            'action' => 'modification_rangs_cycle',
            'model_type' => 'Cycle',
            'model_id' => $cycle->id,
            'nouvelles_valeurs' => [
                'cycle_id' => $cycle->id,
                'rangs' => $data['rangs'],
            ],
            'ip_address' => $request->ip(),
        ]);

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Rangs mis à jour avec succès']);
        }

        return redirect()->back()->with('success', 'Rangs mis à jour avec succès.');
    }

    /*
    |--------------------------------------------------------------------------
    | Traitements automatiques pour la commande cycles:update (Demande 13)
    |--------------------------------------------------------------------------
    | Aucune couche Service/Repository : toute la logique réside dans le contrôleur.
    */

    /**
     * 1. Démarrage automatique des cycles dont la date_debut est atteinte ou dépassée
     */
    public function traiterDemarrageAutomatique(): int
    {
        $today = Carbon::today()->toDateString();

        $cyclesADemarrer = Cycle::whereIn('statut', ['en_attente', 'brouillon'])
            ->where('date_debut', '<=', $today)
            ->get();

        $count = 0;
        $tourService = new TourService;

        foreach ($cyclesADemarrer as $cycle) {
            $participants = CycleMembers::where('cycle_id', $cycle->id)->orderBy('rang')->get();
            if ($participants->count() < 2) {
                $notifType = 'demarrage_bloque_min_membres_'.$cycle->id;
                if (! Notification::where('type', $notifType)->exists()) {
                    Notification::create([
                        'association_id' => $cycle->association_id,
                        'type' => $notifType,
                        'titre' => "Démarrage bloqué : {$cycle->libelle}",
                        'message' => "Le cycle « {$cycle->libelle} » ne peut pas démarrer car il faut au minimum 2 membres (actuellement {$participants->count()}).",
                        'cycle_id' => $cycle->id,
                        'lue' => false,
                    ]);
                }

                continue;
            }

            // Vérification des cautions avant démarrage automatique
            $unpaidMembers = $this->verifierCautionsCycle($cycle);
            if (! empty($unpaidMembers)) {
                $notifType = 'caution_manquante_demarrage_'.$cycle->id;
                if (! Notification::where('type', $notifType)->exists()) {
                    Notification::create([
                        'association_id' => $cycle->association_id,
                        'type' => $notifType,
                        'titre' => "Cautions incomplètes — {$cycle->libelle}",
                        'message' => "Le cycle « {$cycle->libelle} » n'a pas démarré automatiquement car ".count($unpaidMembers)." membre(s) n'ont pas encore réglé leur caution obligatoire.",
                        'cycle_id' => $cycle->id,
                        'lue' => false,
                    ]);
                }

                continue;
            }

            if ($cycle->tours()->count() == 0) {
                $tourService->genererTours($cycle);
            } else {
                $premierTour = $cycle->tours()->where('numero', 1)->first();
                if ($premierTour && in_array($premierTour->statut, ['en_attente', 'brouillon'])) {
                    $premierTour->update(['statut' => 'ouvert']);
                }
            }

            $cycle->update(['statut' => 'actif']);

            AuditLog::create([
                'association_id' => $cycle->association_id,
                'user_id' => Auth::id(),
                'action' => 'demarrage_cycle',
                'model_type' => 'Cycle',
                'model_id' => $cycle->id,
                'nouvelles_valeurs' => [
                    'libelle' => $cycle->libelle,
                    'automatique' => true,
                    'nb_participants' => $participants->count(),
                ],
            ]);

            foreach ($participants as $p) {
                Notification::create([
                    'association_id' => $cycle->association_id,
                    'member_id' => $p->member_id,
                    'type' => 'cycle_demarre',
                    'titre' => "Cycle démarré : {$cycle->libelle}",
                    'message' => "Le cycle {$cycle->libelle} a démarré.",
                    'cycle_id' => $cycle->id,
                    'lue' => false,
                ]);
            }

            Notification::create([
                'association_id' => $cycle->association_id,
                'type' => 'cycle_demarre',
                'titre' => "Cycle démarré automatiquement : {$cycle->libelle}",
                'message' => "Le cycle {$cycle->libelle} a démarré automatiquement.",
                'cycle_id' => $cycle->id,
                'lue' => false,
            ]);
            $count++;
        }

        // Exécuter également la vérification des échéances et tolérance
        $tourService->traiterToursAutomatique();

        return $count;
    }

    /**
     * 2. Gestion automatique des tours
     * Un seul tour ouvert à la fois. Lorsque la date_prevue (date de fin du tour) est atteinte,
     * le tour passe à 'ferme' et le tour suivant est automatiquement ouvert.
     */
    public function traiterAvancementToursAutomatique(): int
    {
        $today = Carbon::today()->toDateString();

        // Récupérer les tours 'ouvert' dont la date_prevue est atteinte ou dépassée
        $toursEchus = Tours::where('statut', 'ouvert')
            ->whereNotNull('date_prevue')
            ->where('date_prevue', '<=', $today)
            ->with(['cycle.devise', 'cotisations.membre'])
            ->get();

        $count = 0;
        $penaliteService = new PenaliteService;

        foreach ($toursEchus as $tour) {
            $cycle = $tour->cycle;

            // Avant clôture : marquer les impayés en retard et appliquer les pénalités automatiques.
            foreach ($tour->cotisations as $cotisation) {
                $reste = max(0, (float) $cotisation->montant_attendu - (float) $cotisation->montant_paye);
                if ($reste > 0 && ! in_array($cotisation->statut, ['paye', 'payee', 'couverte_par_caution'])) {
                    $cotisation->update(['statut' => 'en_retard']);
                    if ($cycle) {
                        $penaliteService->appliquerRetard($cotisation, $cycle, $tour);
                    }
                }
            }

            // Clôturer le tour courant
            $tour->update(['statut' => 'ferme']);

            // Vérifier s'il existe un tour suivant
            $prochainTour = Tours::where('cycle_id', $tour->cycle_id)
                ->where('numero', $tour->numero + 1)
                ->first();

            if ($prochainTour) {
                // S'assurer qu'aucun autre tour n'est ouvert et ouvrir le suivant
                $prochainTour->update(['statut' => 'ouvert']);
                $cycleNom = $tour->cycle ? $tour->cycle->libelle : 'inconnu';
                Notification::create([
                    'type' => 'tour_ouvert',
                    'titre' => "Tour {$prochainTour->numero} ouvert automatiquement",
                    'message' => "Le tour {$tour->numero} du cycle « {$cycleNom} » a été clôturé automatiquement. Le tour {$prochainTour->numero} est maintenant ouvert.",
                    'cycle_id' => $tour->cycle_id,
                    'tour_id' => $prochainTour->id,
                    'lue' => false,
                ]);
            } else {
                // Aucun tour suivant, clôture du cycle
                if ($tour->cycle) {
                    $tour->cycle->update(['statut' => 'termine']);
                    Notification::create([
                        'type' => 'cycle_termine',
                        'titre' => "Cycle terminé automatiquement : {$tour->cycle->libelle}",
                        'message' => "Tous les tours du cycle « {$tour->cycle->libelle} » ont été complétés. Le cycle est maintenant terminé.",
                        'cycle_id' => $tour->cycle_id,
                        'lue' => false,
                    ]);
                }
            }

            $count++;
        }

        return $count;
    }

    /**
     * 3. Clôture automatique du cycle
     * Si tous les tours sont clôturés ou si la date_fin du cycle est atteinte.
     */
    public function traiterClotureCyclesAutomatique(): int
    {
        $today = Carbon::today()->toDateString();
        $cyclesActifs = Cycle::where('statut', 'actif')->with('tours')->get();
        $count = 0;

        foreach ($cyclesActifs as $cycle) {
            $tousToursClotures = ($cycle->tours->count() > 0) &&
                $cycle->tours->every(fn ($t) => in_array($t->statut, ['ferme', 'cloture']));

            $dateFinAtteinte = $cycle->date_fin && ($cycle->date_fin <= $today);

            if ($tousToursClotures || $dateFinAtteinte) {
                $cycle->update(['statut' => 'termine']);
                TourService::restituerCautionsCycle($cycle);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Ouvrir le formulaire pré-rempli pour relancer un cycle terminé (sans relancer immédiatement)
     */
    public function relancerForm(Cycle $cycle)
    {
        $this->checkPermission('creer_cycle');

        if ($cycle->statut !== 'termine') {
            return redirect()->route('cycles.index')->with('error', 'Seul un cycle terminé peut être relancé.');
        }

        $cycle->load(['membres' => fn ($q) => $q->orderBy('cycle_member.rang')]);

        $relanceCount = Cycle::where('cycle_parent_id', $cycle->id)->count() + 1;
        $dateDebut = Carbon::today()->addDay()->toDateString();

        $membresDuCycle = $cycle->membres->map(fn ($m) => [
            'id' => $m->id,
            'nom' => $m->prenom.' '.$m->nom,
            'telephone' => $m->telephone,
            'statut_id' => $m->statut_id,
            'statut_code' => AccountStatus::memberCode($m),
            'statut_nom' => $m->statut_nom,
            'rang' => $m->pivot->rang,
        ]);

        $membresIds = $cycle->membres->pluck('id')->toArray();

        $assocId = $cycle->association_id ?? Auth::user()?->effectiveAssociationId();
        $statuts = $this->statutsMembresDisponibles($assocId);
        $statutsCycle = is_array($cycle->statuts_autorises) && ! empty($cycle->statuts_autorises)
            ? array_map('intval', $cycle->statuts_autorises)
            : $this->statutsAutorisesDefaut($statuts);

        $aboInfo = $this->getAbonnementInfo($assocId);
        $devisesDisponibles = Devise::actifsPourAssociation($assocId);
        $deviseSelectionnee = $cycle->devise_id
            ? $devisesDisponibles->firstWhere('id', (int) $cycle->devise_id)
            : null;
        $deviseChangee = ! $deviseSelectionnee;
        $deviseSelectionnee = $deviseSelectionnee ?: Devise::defautPourAssociation($assocId);

        $fraisGestion = $aboInfo['has_abonnement'] ? $aboInfo['frais_gestion'] : $cycle->frais_gestion;

        return Inertia::render('Cycles/Create', [
            'isRelance' => true,
            'categoriesDisponibles' => $this->categoriesMembresDisponibles($assocId),
            'fraisGestionAbonnement' => $aboInfo['frais_gestion'],
            'abonnementActifNom' => $aboInfo['abonnement_nom'],
            'deviseActive' => $this->formatDevise($deviseSelectionnee),
            'deviseDefaut' => $this->formatDevise(Devise::defautPourAssociation($assocId)),
            'devisesDisponibles' => $this->devisesDisponiblesPour($assocId),
            'periodicitesDisponibles' => $this->periodicitesDisponiblesPour($assocId),
            'deviseChangee' => $deviseChangee,
            'modelesCautions' => $this->modelesCautionsPour($assocId),
            'cautionVerrouillee' => false,
            'cycle' => [
                'id' => null,
                'cycle_parent_id' => $cycle->id,
                'devise_id' => $deviseSelectionnee?->id,
                'libelle' => "{$cycle->libelle} (Édition {$relanceCount})",
                'montant_cotisation' => $deviseChangee ? null : $cycle->montant_cotisation,
                'montant_caution' => $deviseChangee ? null : (float) ($cycle->montant_caution ?? 0),
                'statuts_autorises' => $statutsCycle,
                'periodicite' => $cycle->periodicite,
                'periodicite_id' => $cycle->periodicite_id,
                'date_debut' => $dateDebut,
                'delai_tolerance_jours' => (int) ($cycle->delai_tolerance_jours ?? 0),
                'montant_penalite' => $deviseChangee ? null : $cycle->montant_penalite,
                'frais_gestion' => $fraisGestion,
            ],
            'membresDuCycle' => $membresDuCycle,
            'membresDisponibles' => $this->membresDisponiblesPourCycle($membresIds),
            'statutsDisponibles' => $statuts,
            'categoriesDisponibles' => $this->categoriesMembresDisponibles($assocId),
            'statutsAutorisesDefaut' => $statutsCycle,
        ]);
    }

    /**
     * Relancer un cycle terminé (Crée un nouveau cycle complet en brouillon)
     */
    public function relancerCycle(Cycle $cycle)
    {
        $this->checkPermission('creer_cycle');

        if ($cycle->statut !== 'termine') {
            return redirect()->back()->with('error', 'Seul un cycle terminé peut être relancé.');
        }

        $membres = $cycle->membres()->orderBy('cycle_member.rang')->get();
        $nbMembres = max(1, $membres->count());

        $assocId = $cycle->association_id ?? Auth::user()?->effectiveAssociationId();
        $devisesDisponibles = Devise::actifsPourAssociation($assocId);
        $deviseSelectionnee = $cycle->devise_id
            ? $devisesDisponibles->firstWhere('id', (int) $cycle->devise_id)
            : null;

        // La devise du cycle précédent n'est plus active : on repasse par le
        // formulaire pour choisir une devise et ressaisir les montants.
        if (! $deviseSelectionnee) {
            return redirect()->route('cycles.relancer-form', $cycle->id)
                ->with('warning', "La devise du cycle précédent n'est plus active. Vérifiez et ressaisissez les montants avant de relancer.");
        }

        $aboInfo = $this->getAbonnementInfo($assocId);
        $fraisGestion = $aboInfo['has_abonnement'] ? $aboInfo['frais_gestion'] : ($cycle->frais_gestion ?? 0);

        $dateDebut = Carbon::today()->addDay();
        $dateFin = $this->calculerDateFinAutomatique($dateDebut, $cycle->periodicite, $nbMembres, (int) ($cycle->delai_tolerance_jours ?? 0), $cycle->periodiciteDetails);

        // Compter les relances existantes
        $relanceCount = Cycle::where('cycle_parent_id', $cycle->id)->count() + 1;
        $nouveauLibelle = "{$cycle->libelle} (Édition {$relanceCount})";

        DB::beginTransaction();
        try {
            $nouveauCycle = Cycle::create([
                'association_id' => $assocId,
                'cycle_parent_id' => $cycle->id,
                'libelle' => $nouveauLibelle,
                'montant_cotisation' => $cycle->montant_cotisation,
                'montant_caution' => $cycle->montant_caution ?? 0,
                'statuts_autorises' => is_array($cycle->statuts_autorises) ? $cycle->statuts_autorises : null,
                'periodicite' => $cycle->periodicite,
                'periodicite_id' => $cycle->periodicite_id,
                'devise_id' => $deviseSelectionnee->id,
                'devise_code' => $deviseSelectionnee->code_devise,
                'devise_symbole' => $deviseSelectionnee->symbole ?: $deviseSelectionnee->code_devise,
                'date_debut' => $dateDebut->toDateString(),
                'date_fin' => $dateFin->toDateString(),
                'delai_tolerance_jours' => $cycle->delai_tolerance_jours,
                'montant_penalite' => $cycle->montant_penalite,
                'frais_gestion' => $fraisGestion,
                'statut' => 'brouillon',
                'createur_id' => Auth::id() ?? $cycle->createur_id,
            ]);

            // Copier les membres avec leurs rangs
            foreach ($membres as $m) {
                CycleMembers::create([
                    'cycle_id' => $nouveauCycle->id,
                    'member_id' => $m->id,
                    'rang' => $m->pivot->rang,
                ]);
            }

            AuditLog::create([
                'association_id' => $nouveauCycle->association_id,
                'user_id' => Auth::id(),
                'action' => 'relance_cycle',
                'model_type' => 'Cycle',
                'model_id' => $nouveauCycle->id,
                'nouvelles_valeurs' => ['cycle_parent_id' => $cycle->id, 'libelle' => $nouveauLibelle],
            ]);

            DB::commit();

            return redirect()->route('cycles.show', $nouveauCycle->id)->with('success', "Le cycle a été relancé avec succès : {$nouveauLibelle}.");
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Erreur lors de la relance du cycle : '.$e->getMessage());
        }
    }

    /**
     * Retirer un membre d'un cycle (4 cas : passé non distribué / courant non distribué / futur => OK ; passé distribué => interdit)
     * + Restitution automatique de la caution restante + Notifications + Audit Log
     */
    public function retirerMembre(Request $request, Cycle $cycle, members $membre)
    {
        $this->checkPermission('modifier_membre');

        // CAS 4 : Le membre a déjà reçu l'argent d'un tour passé (ou du tour courant déjà distribué) -> Retrait interdit
        $aRecuArgent = Tours::where('cycle_id', $cycle->id)
            ->where('beneficiaire_id', $membre->id)
            ->where(function ($q) {
                $q->whereNotNull('distribue_le')
                    ->orWhereIn('statut', ['ferme', 'cloture', 'cloture_forcee', 'distribue']);
            })
            ->exists();

        if ($aRecuArgent) {
            return redirect()->back()->with('error', 'Retrait interdit : ce membre a déjà reçu les fonds d\'un tour.');
        }

        DB::beginTransaction();
        try {
            // 1. Retirer le membre du cycle
            CycleMembers::where('cycle_id', $cycle->id)->where('member_id', $membre->id)->delete();

            // 2. Supprimer ses cotisations non payées sur les tours non encore clôturés
            $toursNonClotures = Tours::where('cycle_id', $cycle->id)
                ->whereIn('statut', ['brouillon', 'en_attente', 'ouvert'])
                ->orderBy('numero')
                ->get();

            $toursNonCloturesIds = $toursNonClotures->pluck('id');

            Cotisation::whereIn('tour_id', $toursNonCloturesIds)
                ->where('membre_id', $membre->id)
                ->where('montant_paye', 0)
                ->delete();

            // 3. Réordonner les rangs des membres restants
            $restants = CycleMembers::where('cycle_id', $cycle->id)->orderBy('rang')->get();
            foreach ($restants as $idx => $cm) {
                $cm->update(['rang' => $idx + 1]);
            }

            // 4. Recalculer les bénéficiaires & tours futurs si nécessaire
            $tourDuMembre = Tours::where('cycle_id', $cycle->id)
                ->where('beneficiaire_id', $membre->id)
                ->whereIn('statut', ['brouillon', 'en_attente', 'ouvert'])
                ->whereNull('distribue_le')
                ->first();

            if ($tourDuMembre) {
                // Chercher un membre restant qui n'a pas encore été bénéficiaire d'un tour déjà passé/distribué
                $beneficiairesDejaServis = Tours::where('cycle_id', $cycle->id)
                    ->whereIn('statut', ['ferme', 'cloture', 'cloture_forcee', 'distribue'])
                    ->whereNotNull('beneficiaire_id')
                    ->pluck('beneficiaire_id')
                    ->toArray();

                $eligibles = $restants->pluck('member_id')
                    ->reject(fn ($id) => in_array($id, $beneficiairesDejaServis))
                    ->values();

                // Si le tour est un tour futur en brouillon et qu'on a plus de tours que de membres, on peut supprimer le dernier tour brouillon excédentaire
                $dernierTourBrouillon = Tours::where('cycle_id', $cycle->id)
                    ->where('statut', 'brouillon')
                    ->orderBy('numero', 'desc')
                    ->first();

                if ($tourDuMembre->statut === 'brouillon' && $tourDuMembre->id === $dernierTourBrouillon?->id) {
                    Cotisation::where('tour_id', $tourDuMembre->id)->delete();
                    $tourDuMembre->delete();
                } else {
                    // Réaffecter le tour courant/futur et supprimer le dernier tour brouillon excédentaire
                    $nouveauBenef = $eligibles->first();
                    $tourDuMembre->update(['beneficiaire_id' => $nouveauBenef]);
                    if ($dernierTourBrouillon && $dernierTourBrouillon->id !== $tourDuMembre->id) {
                        Cotisation::where('tour_id', $dernierTourBrouillon->id)->delete();
                        $dernierTourBrouillon->delete();
                    }
                }
            }

            // 5. Recalculer la date de fin du cycle selon le nouveau nombre de membres
            $nouveauNbMembres = max(1, $restants->count());
            $nouvelleDateFin = $this->calculerDateFinAutomatique(
                Carbon::parse($cycle->date_debut),
                $cycle->periodicite,
                $nouveauNbMembres,
                (int) ($cycle->delai_tolerance_jours ?? 0),
                $cycle->periodiciteDetails
            );
            $cycle->update(['date_fin' => $nouvelleDateFin->toDateString()]);

            // 6. Restitution de caution après retrait si montant_restant > 0
            $caution = Caution::withoutGlobalScopes()
                ->where('cycle_id', $cycle->id)
                ->where('member_id', $membre->id)
                ->where('montant_restant', '>', 0)
                ->where('statut', '!=', 'restituee')
                ->first();

            if ($caution) {
                $montantRestitue = (float) $caution->montant_restant;
                $caution->update([
                    'statut' => 'restituee',
                    'date_restitution' => now(),
                ]);

                Notification::create([
                    'association_id' => $cycle->association_id,
                    'member_id' => $membre->id,
                    'type' => 'restitution_caution',
                    'titre' => "Caution restituée — {$cycle->libelle}",
                    'message' => "Suite à votre retrait du cycle {$cycle->libelle}, le solde restant de votre caution vous a été restitué.",
                    'cycle_id' => $cycle->id,
                    'lue' => false,
                ]);

                AuditLog::create([
                    'association_id' => $cycle->association_id,
                    'user_id' => Auth::id(),
                    'action' => 'restitution_caution_retrait',
                    'model_type' => 'Caution',
                    'model_id' => $caution->id,
                    'nouvelles_valeurs' => ['member_id' => $membre->id, 'montant_restitue' => $montantRestitue],
                    'ip_address' => $request->ip(),
                ]);
            }

            // 7. Notification de retrait + Audit Log
            Notification::create([
                'association_id' => $cycle->association_id,
                'member_id' => $membre->id,
                'type' => 'retrait_cycle',
                'titre' => "Retrait du cycle : {$cycle->libelle}",
                'message' => "Vous avez été retiré du cycle {$cycle->libelle}.",
                'cycle_id' => $cycle->id,
                'lue' => false,
            ]);

            AuditLog::create([
                'association_id' => $cycle->association_id,
                'user_id' => Auth::id(),
                'action' => 'retrait_membre_cycle',
                'model_type' => 'Cycle',
                'model_id' => $cycle->id,
                'nouvelles_valeurs' => ['member_id' => $membre->id, 'nom' => "{$membre->prenom} {$membre->nom}"],
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            return redirect()->back()->with('success', "Le membre {$membre->prenom} {$membre->nom} a été retiré du cycle avec succès.");
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Erreur lors du retrait du membre : '.$e->getMessage());
        }
    }

    /**
     * Calcul automatique de la date de fin (Jamais saisie manuellement)
     * Durée réelle du tour = Périodicité + Délai de tolérance
     */
    public function calculerDateFinAutomatique(Carbon $dateDebut, string $periodicite, int $nbMembres, int $delaiToleranceJours = 0, ?Periodicite $periodiciteModele = null): Carbon
    {
        return (new TourService)->calculerDateFinCycle(
            $dateDebut,
            $periodicite,
            $nbMembres,
            $delaiToleranceJours,
            $periodiciteModele?->duree_mois,
            $periodiciteModele?->duree_jours
        );
    }
}
