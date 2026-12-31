<?php

namespace Modules\Members\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Users;
use App\Services\ActiveMemberResolver;
use App\Services\TemporaryPasswordService;
use App\Support\AccountStatus;
use App\Support\LoginIdentity;
use App\Support\MemberPhone;
use App\Support\PhoneNumberFormatter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\CategorieMembre;
use Modules\Association\Models\MemberAccount;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\TypePieceIdentite;
use Modules\Members\Models\MemberIdentityDocument;
use Modules\Members\Models\members;
use Modules\Members\Services\MemberIdentityVerificationService;
use Modules\Members\Services\Ocr\OcrUnavailableException;

class MembersController extends Controller
{
    private function associationIdCourante(): ?int
    {
        $user = Auth::guard('web')->user() ?? request()->user();

        return $user instanceof Users ? $user->effectiveAssociationId() : null;
    }

    private function checkPermission(string $permission)
    {
        $user = Auth::guard('web')->user() ?? request()->user();
        if ($user && method_exists($user, 'hasPermission')) {
            if (! $user->hasPermission($permission)) {
                abort(403, "Action non autorisée : permission '{$permission}' requise.");
            }

            return;
        }

        if ($user && $user->role === 'tresorier') {
            abort(403, 'Action non autorisée pour le trésorier.');
        }
    }

    private function checkGestionnaire()
    {
        $this->checkPermission('creer_membre');
    }

    /**
     * Statuts disponibles pour l'association : statuts globaux (association_id null)
     * + statuts personnalisés de l'association.
     */
    private function statutsDisponibles(?int $assocId)
    {
        $statuts = StatutMembre::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->whereNull('association_id');
                if ($assocId !== null) {
                    $q->orWhere('association_id', $assocId);
                }
            })
            ->orderByRaw('association_id IS NULL')
            ->orderBy('id')
            ->get();
        $codesGlobalementDesactives = $statuts
            ->whereNull('association_id')
            ->where('actif', false)
            ->pluck('code_statut');

        return $statuts
            ->reject(fn (StatutMembre $statut) => $codesGlobalementDesactives->contains($statut->code_statut))
            ->unique('code_statut')
            ->where('actif', true)
            ->values();
    }

    private function categoriesDisponibles(?int $assocId)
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

    private function typesPiecesDisponibles(?int $assocId)
    {
        return TypePieceIdentite::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->where('association_id', $assocId)->orWhereNull('association_id');
            })
            ->where('statut', true)
            ->orderByRaw('association_id IS NULL')
            ->orderBy('id', 'asc')
            ->get()
            ->unique('code_piece')
            ->values();
    }

    /**
     * Liste des membres (Image 03)
     */
    public function index(Request $request)
    {
        $this->checkPermission('voir_membres');

        $assocId = $this->associationIdCourante();
        $query = members::with(['categorieModel' => fn ($q) => $q->withoutGlobalScopes()]);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                    ->orWhere('prenom', 'like', "%{$search}%")
                    ->orWhere('telephone', 'like', "%{$search}%");
            });
        }

        if ($statut = $request->input('statut')) {
            if ($statut !== 'tous') {
                $statutIds = StatutMembre::withoutGlobalScopes()
                    ->where('code_statut', $statut)
                    ->where(function ($q) use ($assocId) {
                        $q->whereNull('association_id');
                        if ($assocId !== null) {
                            $q->orWhere('association_id', $assocId);
                        }
                    })
                    ->pluck('id');

                $query->where(function ($q) use ($statut, $statutIds) {
                    $q->where('statut', $statut)
                        ->orWhereIn('statut_id', $statutIds);
                });
            }
        }

        if ($categorie = $request->input('categorie')) {
            if ($categorie !== 'tous') {
                if ($categorie === 'sans') {
                    $query->whereNull('categorie_membre_id');
                } else {
                    $catIds = CategorieMembre::withoutGlobalScopes()
                        ->where('code_categorie', $categorie)
                        ->where(function ($q) use ($assocId) {
                            $q->whereNull('association_id');
                            if ($assocId !== null) {
                                $q->orWhere('association_id', $assocId);
                            }
                        })
                        ->pluck('id');

                    if ($catIds->isNotEmpty()) {
                        $query->whereIn('categorie_membre_id', $catIds);
                    } elseif (is_numeric($categorie)) {
                        $query->where('categorie_membre_id', (int) $categorie);
                    }
                }
            }
        }

        if ($docStatut = $request->input('verification_documentaire_statut')) {
            if ($docStatut !== 'tous') {
                if ($docStatut === 'en_attente_document') {
                    $query->where(function ($q) {
                        $q->where('verification_documentaire_statut', 'en_attente_document')
                            ->orWhereNull('verification_documentaire_statut');
                    });
                } else {
                    $query->where('verification_documentaire_statut', $docStatut);
                }
            }
        }

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $membres = $query
            ->orderBy('id', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render('Membres/Index', [
            'membres' => $membres,
            'statuts' => $this->statutsDisponibles($assocId),
            'categories' => $this->categoriesDisponibles($assocId),
            'filters' => [
                'search' => $search,
                'statut' => $statut ?? 'tous',
                'categorie' => $categorie ?? 'tous',
                'verification_documentaire_statut' => $docStatut ?? 'tous',
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Formulaire création d'un membre (Image 04)
     */
    public function create()
    {
        $this->checkGestionnaire();

        $assocId = $this->associationIdCourante();
        $statuts = $this->statutsDisponibles($assocId);
        $categories = $this->categoriesDisponibles($assocId);
        $typesPieces = $this->typesPiecesDisponibles($assocId);

        return Inertia::render('Membres/Create', [
            'statuts' => $statuts,
            'categories' => $categories,
            'typesPieces' => $typesPieces,
        ]);
    }

    private function phoneValidationRule(?string $countryField = 'pays_residence', bool $required = true): array
    {
        return MemberPhone::validationRule($countryField, $required);
    }

    private function normalizePhoneOrFail(?string $phone, ?string $country = null): ?string
    {
        return MemberPhone::normalize($phone, $country);
    }

    /**
     * Enregistrer un nouveau membre
     */
    public function store(
        Request $request,
        TemporaryPasswordService $temporaryPasswords,
        MemberIdentityVerificationService $verification
    ) {
        $this->checkGestionnaire();

        $assocId = $this->associationIdCourante();
        $statutIdsDisponibles = $this->statutsDisponibles($assocId)->pluck('id')->all();
        $categorieIdsDisponibles = $this->categoriesDisponibles($assocId)->pluck('id')->all();

        $request->merge([
            'pays_residence' => PhoneNumberFormatter::normalizeCountry($request->input('pays_residence')),
            'telephone' => PhoneNumberFormatter::trim($request->input('telephone')),
        ]);

        $maxKb = (int) config('ocr.max_file_size_kb', 5120);
        $allowedExt = implode(',', (array) config('ocr.allowed_extensions', ['jpg', 'jpeg', 'png', 'pdf']));
        $requireOcrOnCreate = (bool) config('ocr.required_on_create', true);
        $hasDocumentUpload = $request->hasFile('recto') || $request->hasFile('verso');

        $rules = [
            'nom' => 'required|string|max:100',
            'prenom' => 'required|string|max:100',
            'email' => [
                'required',
                'email',
                Rule::unique('members', 'email')->where(fn ($q) => $q->where('association_id', $assocId)),
            ],
            'telephone' => array_merge(
                $this->phoneValidationRule('pays_residence', true),
                [Rule::unique('members', 'telephone')->where(fn ($q) => $q->where('association_id', $assocId))]
            ),
            'pays_residence' => 'nullable|string|size:2',
            'adresse' => 'required|string',
            'date_adhesion' => 'required|date',
            'statut_id' => ['required', 'integer', Rule::in($statutIdsDisponibles)],
            'categorie_membre_id' => ['nullable', 'integer', Rule::in($categorieIdsDisponibles)],
            'statut' => 'nullable|in:actif,desactive,radie,suspendu',
            'type_piece_identite' => $requireOcrOnCreate ? 'required|string' : 'nullable|string',
            'numero_piece_identite' => $requireOcrOnCreate ? 'required|string' : 'nullable|string',
            'recto' => [$requireOcrOnCreate ? 'required' : 'nullable', 'file', "mimes:{$allowedExt}", "max:{$maxKb}"],
            'verso' => ['nullable', 'file', "mimes:{$allowedExt}", "max:{$maxKb}"],
        ];

        $data = $request->validate($rules, [
            'email.required' => 'L\'adresse email est obligatoire pour créer le compte membre.',
            'email.unique' => 'Cette adresse email est déjà utilisée par un autre membre dans cette association.',
            'telephone.unique' => 'Ce numéro de téléphone est déjà utilisé par un autre membre dans cette association.',
            'pays_residence.size' => 'Le code pays de résidence est invalide.',
            'type_piece_identite.required' => 'Le type de pièce d’identité est obligatoire.',
            'numero_piece_identite.required' => 'Le numéro de pièce d’identité est obligatoire.',
            'recto.required' => 'Veuillez téléverser le recto de la pièce d’identité pour la vérification OCR.',
            'recto.mimes' => 'Le document recto doit être au format JPG, JPEG, PNG ou PDF.',
            'verso.mimes' => 'Le document verso doit être au format JPG, JPEG, PNG ou PDF.',
        ]);

        $statutCode = $data['statut'] ?? 'actif';
        if (! empty($data['statut_id'])) {
            $sm = StatutMembre::withoutGlobalScopes()->find($data['statut_id']);
            if ($sm) {
                $statutCode = $sm->code_statut;
            }
        }

        $telephone = $this->normalizePhoneOrFail($data['telephone'], $data['pays_residence'] ?? null);
        if (members::withoutGlobalScopes()
            ->where('association_id', $assocId)
            ->where('telephone', $telephone)
            ->exists()
        ) {
            throw ValidationException::withMessages([
                'telephone' => 'Ce numéro de téléphone est déjà utilisé par un autre membre dans cette association.',
            ]);
        }

        $ocrResult = null;
        $tmpRecto = null;
        $tmpVerso = null;
        $typePieceModel = ! empty($data['type_piece_identite'])
            ? $this->typesPiecesDisponibles($assocId)->firstWhere('code_piece', $data['type_piece_identite'])
            : null;

        if ($requireOcrOnCreate || $hasDocumentUpload) {
            if (! $request->hasFile('recto')) {
                throw ValidationException::withMessages([
                    'recto' => 'Veuillez téléverser le recto de la pièce d’identité.',
                ]);
            }
            if (empty($data['type_piece_identite']) || empty($data['numero_piece_identite'])) {
                throw ValidationException::withMessages([
                    'numero_piece_identite' => 'Le type et le numéro de pièce d’identité sont requis pour la vérification OCR.',
                ]);
            }
            if ($verification->requiresVerso($data['type_piece_identite']) && ! $request->hasFile('verso')) {
                throw ValidationException::withMessages([
                    'verso' => 'Le verso du document est obligatoire pour ce type de pièce.',
                ]);
            }

            $tmpRecto = $verification->storeTemporary($request->file('recto'), (int) $assocId);
            if ($request->hasFile('verso')) {
                $tmpVerso = $verification->storeTemporary($request->file('verso'), (int) $assocId);
            }

            try {
                $ocrResult = $verification->verify($tmpRecto, $tmpVerso, [
                    'nom' => $data['nom'],
                    'prenom' => $data['prenom'],
                    'numero_piece' => $data['numero_piece_identite'],
                    'code_piece' => $data['type_piece_identite'],
                    'nom_piece' => $typePieceModel?->nom_piece,
                ]);
            } catch (OcrUnavailableException $e) {
                $verification->cleanup([$tmpRecto, $tmpVerso]);

                throw ValidationException::withMessages([
                    'recto' => $e->getMessage(),
                ]);
            }

            if ($ocrResult['status'] !== MemberIdentityVerificationService::STATUS_CONFIRMEE) {
                $verification->cleanup([$tmpRecto, $tmpVerso]);

                throw ValidationException::withMessages(
                    ! empty($ocrResult['mismatches']) ? $ocrResult['mismatches'] : ['recto' => $ocrResult['message']]
                );
            }
        }

        $emailNormalized = strtolower(trim($data['email']));
        $existingAccount = MemberAccount::whereRaw('LOWER(login) = ?', [$emailNormalized])->exists();
        $createdAccount = null;

        $member = DB::transaction(function () use (
            $data,
            $assocId,
            $telephone,
            $statutCode,
            $ocrResult,
            $tmpRecto,
            $tmpVerso,
            $typePieceModel,
            $verification,
            $existingAccount,
            $emailNormalized,
            &$createdAccount
        ) {
            $member = members::create([
                'association_id' => $assocId,
                'nom' => $data['nom'],
                'prenom' => $data['prenom'],
                'email' => $emailNormalized,
                'telephone' => $telephone,
                'pays_residence' => $data['pays_residence'] ?? null,
                'adresse' => $data['adresse'],
                'date_adhesion' => $data['date_adhesion'],
                'statut' => in_array($statutCode, ['actif', 'desactive']) ? $statutCode : 'actif',
                'statut_id' => $data['statut_id'] ?? null,
                'categorie_membre_id' => $data['categorie_membre_id'] ?? null,
                'type_piece_identite' => $data['type_piece_identite'] ?? null,
                'numero_piece_identite' => $data['numero_piece_identite'] ?? null,
                'verification_documentaire_statut' => $ocrResult
                    ? MemberIdentityVerificationService::STATUS_CONFIRMEE
                    : null,
                'user_id' => Auth::id(),
                'en_attente_rattachement' => $existingAccount,
            ]);

            if ($ocrResult && $tmpRecto) {
                $rectoPath = $verification->promoteToPermanent($tmpRecto, (int) $assocId, (int) $member->id, 'recto');
                $versoPath = $tmpVerso
                    ? $verification->promoteToPermanent($tmpVerso, (int) $assocId, (int) $member->id, 'verso')
                    : null;

                MemberIdentityDocument::create([
                    'member_id' => $member->id,
                    'association_id' => $assocId,
                    'type_piece_identite_id' => $typePieceModel?->id,
                    'code_piece_declare' => $data['type_piece_identite'] ?? null,
                    'numero_piece' => $data['numero_piece_identite'] ?? null,
                    'recto_path' => $rectoPath,
                    'verso_path' => $versoPath,
                    'verification_status' => MemberIdentityVerificationService::STATUS_CONFIRMEE,
                    'ocr_result' => $ocrResult['summary'],
                    'verified_at' => now(),
                    'verified_by' => Auth::id(),
                ]);
            }

            if (! $existingAccount) {
                $createdAccount = MemberAccount::create([
                    'member_id' => $member->id,
                    'login' => $member->email,
                    'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
                    'actif' => true,
                    'force_password_change' => true,
                    'mfa_enabled' => true,
                ]);

                app(ActiveMemberResolver::class)->link(
                    (int) $member->id,
                    LoginIdentity::fromMemberAccount($createdAccount)
                );
            }

            return $member;
        });

        // L'envoi d'email intervient uniquement après validation de la création en base.
        $emailSent = false;
        if ($createdAccount) {
            try {
                $temporaryPasswords->issue($createdAccount);
                $emailSent = true;
            } catch (\Throwable) {
                $emailSent = false;
            }
        }

        // Journal d'audit
        AuditLog::create([
            'association_id' => $assocId,
            'user_id' => Auth::id(),
            'action' => 'creation_membre',
            'model_type' => 'Member',
            'model_id' => $member->id,
            'nouvelles_valeurs' => [
                'nom' => $member->nom,
                'prenom' => $member->prenom,
                'email' => $member->email,
                'verification_documentaire_statut' => $member->verification_documentaire_statut,
                'email_envoye' => $emailSent,
            ],
            'ip_address' => $request->ip(),
        ]);

        $successMessage = $ocrResult
            ? 'Membre créé avec succès. Les informations correspondent au document fourni.'
            : 'Membre créé avec succès.';

        if ($request->wantsJson()) {
            $member->load(['categorieModel' => fn ($q) => $q->withoutGlobalScopes()]);

            return response()->json([
                'success' => true,
                'member' => $member,
                'message' => $successMessage,
                'email_envoye' => $emailSent,
            ]);
        }

        return redirect()->route('members.index')->with('success', $successMessage);
    }

    /**
     * Afficher ou éditer un membre avec les anciennes valeurs pré-remplies
     */
    public function edit(members $member)
    {
        $this->checkPermission('modifier_membre');

        return $this->renderMember($member);
    }

    public function show(members $member)
    {
        // La fiche est consultable avec « voir_membres » ; la modification
        // reste réservée à « modifier_membre » (vérifiée sur update).
        $user = Auth::user();
        $canView = $user && method_exists($user, 'hasPermission')
            && ($user->hasPermission('voir_membres') || $user->hasPermission('modifier_membre'));

        if (! $canView) {
            abort(403, "Action non autorisée : permission 'voir_membres' requise.");
        }

        return $this->renderMember($member);
    }

    private function renderMember(members $member)
    {
        $assocId = $this->associationIdCourante();
        $statuts = $this->statutsDisponibles($assocId);
        $categories = $this->categoriesDisponibles($assocId);
        $typesPieces = $this->typesPiecesDisponibles($assocId);
        $user = Auth::user();
        $canViewDocs = $user && method_exists($user, 'hasPermission')
            && ($user->hasPermission('membres.documents.voir') || $user->hasPermission('plateforme.documents.voir') || $user->isSuperAdmin() || $user->isGestionnaire());

        $documents = $member->identityDocuments()
            ->get(['id', 'code_piece_declare', 'numero_piece', 'verification_status', 'ocr_result', 'verified_at', 'recto_path', 'verso_path', 'created_at'])
            ->map(fn (MemberIdentityDocument $doc) => [
                'id' => $doc->id,
                'code_piece_declare' => $doc->code_piece_declare,
                'numero_piece' => $doc->numero_piece,
                'verification_status' => $doc->verification_status,
                'ocr_result' => $doc->ocr_result,
                'verified_at' => $doc->verified_at?->toIso8601String(),
                'has_recto' => $canViewDocs && ! empty($doc->recto_path),
                'has_verso' => $canViewDocs && ! empty($doc->verso_path),
                'recto_url' => ($canViewDocs && ! empty($doc->recto_path)) ? route('members.documents.download', [$member->id, $doc->id, 'recto']) : null,
                'verso_url' => ($canViewDocs && ! empty($doc->verso_path)) ? route('members.documents.download', [$member->id, $doc->id, 'verso']) : null,
                'created_at' => $doc->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Membres/Edit', [
            'member' => $member,
            'statuts' => $statuts,
            'categories' => $categories,
            'typesPieces' => $typesPieces,
            'identityDocuments' => $documents,
            'canViewDocuments' => $canViewDocs,
        ]);
    }

    /**
     * Mettre à jour un membre
     */
    public function update(Request $request, members $member, TemporaryPasswordService $temporaryPasswords)
    {
        $this->checkPermission('modifier_membre');
        $assocId = $this->associationIdCourante();
        $categorieIdsDisponibles = $this->categoriesDisponibles($assocId)->pluck('id')->all();

        if ($request->exists('pays_residence')) {
            $request->merge([
                'pays_residence' => PhoneNumberFormatter::normalizeCountry($request->input('pays_residence')),
            ]);
        }

        $telephoneInchange = MemberPhone::sameAsStored($request->input('telephone'), $member->telephone);

        $data = $request->validate([
            'nom' => 'required|string',
            'prenom' => 'required|string',
            'telephone' => $telephoneInchange
                ? ['required', 'string', 'max:30']
                : array_merge(
                    $this->phoneValidationRule('pays_residence', true),
                    [Rule::unique('members', 'telephone')->where(fn ($q) => $q->where('association_id', $assocId))->ignore($member->id)]
                ),
            'pays_residence' => 'nullable|string|size:2',
            'email' => [
                'nullable',
                'email',
                Rule::unique('members', 'email')->where(fn ($q) => $q->where('association_id', $assocId))->ignore($member->id),
            ],
            'adresse' => 'required|string',
            'date_adhesion' => 'required|date',
            'statut_id' => 'nullable|exists:statuts_membres,id',
            'motif_suspension' => 'nullable|string|max:500',
            'desactivation_fin' => 'nullable|date|after:now',
            'categorie_membre_id' => ['nullable', 'integer', Rule::in($categorieIdsDisponibles)],
            'statut' => 'nullable|in:actif,desactive,radie,suspendu',
            'type_piece_identite' => 'nullable|string',
            'numero_piece_identite' => 'nullable|string',
        ], [
            'email.unique' => 'Cette adresse email est déjà utilisée par un autre membre dans cette association.',
            'telephone.unique' => 'Ce numéro de téléphone est déjà utilisé par un autre membre dans cette association.',
            'pays_residence.size' => 'Le code pays de résidence est invalide.',
        ]);

        $statutCode = $data['statut'] ?? $member->statut ?? 'actif';
        if (! empty($data['statut_id'])) {
            $sm = StatutMembre::withoutGlobalScopes()->find($data['statut_id']);
            if ($sm) {
                $statutCode = $sm->code_statut;
            }
        }

        $telephone = $telephoneInchange
            ? $member->telephone
            : $this->normalizePhoneOrFail($data['telephone'], $data['pays_residence'] ?? null);

        if (! $telephoneInchange && members::withoutGlobalScopes()
            ->where('association_id', $assocId)
            ->where('telephone', $telephone)
            ->where('id', '!=', $member->id)
            ->exists()
        ) {
            throw ValidationException::withMessages([
                'telephone' => 'Ce numéro de téléphone est déjà utilisé par un autre membre dans cette association.',
            ]);
        }

        $sensitiveChanged = (
            trim((string) $data['nom']) !== trim((string) $member->nom)
            || trim((string) $data['prenom']) !== trim((string) $member->prenom)
            || trim((string) ($data['type_piece_identite'] ?? '')) !== trim((string) ($member->type_piece_identite ?? ''))
            || trim((string) ($data['numero_piece_identite'] ?? '')) !== trim((string) ($member->numero_piece_identite ?? ''))
        );

        if ($sensitiveChanged && $member->verification_documentaire_statut === MemberIdentityVerificationService::STATUS_CONFIRMEE) {
            throw ValidationException::withMessages([
                'nom' => 'La modification du nom, prénom, type ou numéro de pièce exige une nouvelle vérification documentaire OCR depuis la section « Pièce d’identité & Vérification OCR ».',
            ]);
        }

        $normalizedCode = AccountStatus::normalize($statutCode);
        $ancienNormalized = AccountStatus::normalize($member->statut_code);

        $isSuspended = str_contains($normalizedCode, 'suspend');
        $isTempDisabled = $normalizedCode === 'desactive' || str_contains($normalizedCode, 'temporair') || str_contains($normalizedCode, 'temp_');

        if ($isSuspended && trim((string) ($data['motif_suspension'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'motif_suspension' => 'Un motif est obligatoire pour suspendre un membre.',
            ]);
        }

        if ($isTempDisabled && empty($data['desactivation_fin'])) {
            throw ValidationException::withMessages([
                'desactivation_fin' => 'Une date/heure de fin est obligatoire pour désactiver temporairement un membre.',
            ]);
        }

        $payload = [
            'nom' => $data['nom'],
            'prenom' => $data['prenom'],
            'telephone' => $telephone,
            'pays_residence' => array_key_exists('pays_residence', $data) ? ($data['pays_residence'] ?? null) : $member->pays_residence,
            'email' => $data['email'] ?? null,
            'adresse' => $data['adresse'],
            'date_adhesion' => $data['date_adhesion'],
            'type_piece_identite' => $data['type_piece_identite'] ?? null,
            'numero_piece_identite' => $data['numero_piece_identite'] ?? null,
            // La colonne historique n'accepte que actif / desactive.
            'statut' => in_array($statutCode, ['actif', 'desactive'], true) ? $statutCode : 'actif',
            'statut_id' => $data['statut_id'] ?? $member->statut_id,
            // Un membre suspendu n'a JAMAIS de date de fin : il reste suspendu jusqu'à réactivation manuelle.
            'motif_suspension' => $isSuspended ? trim((string) $data['motif_suspension']) : null,
            'desactivation_fin' => $isTempDisabled ? $data['desactivation_fin'] : null,
            'statut_modifie_par' => $normalizedCode !== $ancienNormalized ? Auth::id() : $member->statut_modifie_par,
            'categorie_membre_id' => array_key_exists('categorie_membre_id', $data) ? $data['categorie_membre_id'] : $member->categorie_membre_id,
        ];

        $member->update($payload);

        if ($normalizedCode === 'actif' && $ancienNormalized !== 'actif') {
            $acteurNom = Auth::user()?->name ?? 'Un administrateur';
            AccountStatus::notifyMemberStatusManagers(
                $member,
                'Statut membre passé à actif',
                "Le statut de {$member->prenom} {$member->nom} est passé à « Actif » (modifié par {$acteurNom})."
            );
        }

        // Synchroniser le login du compte d'accès membre avec l'email (ou téléphone) mis à jour
        $nouveauLogin = trim((string) ($member->email ?: $member->telephone));
        if ($nouveauLogin !== '') {
            $account = MemberAccount::where('member_id', $member->id)->first();
            if ($account) {
                if ($account->login !== $nouveauLogin
                    && ! MemberAccount::where('login', $nouveauLogin)->where('id', '!=', $account->id)->exists()
                ) {
                    $account->update(['login' => $nouveauLogin]);
                }
            } elseif (filter_var($member->email, FILTER_VALIDATE_EMAIL)
                && ! MemberAccount::where('login', $nouveauLogin)->exists()
            ) {
                $memberAccount = MemberAccount::create([
                    'member_id' => $member->id,
                    'login' => $nouveauLogin,
                    'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
                    'actif' => true,
                    'force_password_change' => true,
                    'mfa_enabled' => true,
                ]);
                $temporaryPasswords->issue($memberAccount);
            }
        }

        AuditLog::create([
            'association_id' => $member->association_id,
            'user_id' => Auth::id(),
            'action' => 'modification_membre',
            'model_type' => 'members',
            'model_id' => $member->id,
            'nouvelles_valeurs' => [
                'nom' => $member->nom,
                'prenom' => $member->prenom,
                'telephone' => $member->telephone,
                'statut' => $member->statut,
            ],
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('members.index')->with('success', 'Membre modifié avec succès.');
    }

    /**
     * Changer la catégorie d'un membre depuis la liste (select rapide).
     */
    public function updateCategorie(Request $request, members $member)
    {
        $this->checkPermission('modifier_membre');
        $assocId = $this->associationIdCourante();
        $categorieIdsDisponibles = $this->categoriesDisponibles($assocId)->pluck('id')->all();

        $data = $request->validate([
            'categorie_membre_id' => ['nullable', 'integer', Rule::in($categorieIdsDisponibles)],
        ]);

        $ancienneCategorieId = $member->categorie_membre_id;
        $nouvelleCategorieId = ! empty($data['categorie_membre_id']) ? (int) $data['categorie_membre_id'] : null;

        $member->update([
            'categorie_membre_id' => $nouvelleCategorieId,
        ]);

        AuditLog::create([
            'association_id' => $member->association_id,
            'user_id' => Auth::id(),
            'action' => 'changement_categorie_membre',
            'model_type' => 'Member',
            'model_id' => $member->id,
            'anciennes_valeurs' => ['categorie_membre_id' => $ancienneCategorieId],
            'nouvelles_valeurs' => ['categorie_membre_id' => $nouvelleCategorieId],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Catégorie de {$member->prenom} {$member->nom} mise à jour.");
    }

    /**
     * Supprimer un membre
     */
    public function destroy(members $member)
    {
        $this->checkPermission('supprimer_membre');

        $donnees = [
            'nom' => $member->nom,
            'prenom' => $member->prenom,
            'telephone' => $member->telephone,
        ];
        $memberId = $member->id;
        $assocId = $member->association_id;

        $member->delete();

        AuditLog::create([
            'association_id' => $assocId,
            'user_id' => Auth::id(),
            'action' => 'suppression_membre',
            'model_type' => 'members',
            'model_id' => $memberId,
            'anciennes_valeurs' => $donnees,
            'ip_address' => request()->ip(),
        ]);

        return redirect()->route('members.index')->with('success', 'Membre supprimé avec succès.');
    }

    /**
     * Raccourci pour basculer le statut d'un membre (actif <-> desactive) sans ouvrir le formulaire
     */
    public function toggleStatut(members $member)
    {
        $this->checkPermission('modifier_membre');

        $nouveauStatut = $member->statut === 'actif' ? 'desactive' : 'actif';

        $statut = StatutMembre::withoutGlobalScopes()
            ->where('code_statut', $nouveauStatut)
            ->where(function ($q) use ($member) {
                $q->whereNull('association_id');
                if ($member->association_id !== null) {
                    $q->orWhere('association_id', $member->association_id);
                }
            })
            ->orderByRaw('association_id IS NULL')
            ->first();

        $member->update([
            'statut' => $nouveauStatut,
            'statut_id' => $statut?->id ?? $member->statut_id,
        ]);

        AuditLog::create([
            'association_id' => $member->association_id,
            'user_id' => Auth::id(),
            'action' => 'changement_statut_membre',
            'model_type' => 'members',
            'model_id' => $member->id,
            'nouvelles_valeurs' => [
                'statut' => $nouveauStatut,
                'statut_id' => $member->statut_id,
            ],
            'ip_address' => request()->ip(),
        ]);

        $message = $nouveauStatut === 'desactive' ? 'Membre désactivé avec succès.' : 'Membre réactivé avec succès.';

        return redirect()->back()->with('success', $message);
    }

    /**
     * Changer le statut d'un membre depuis la liste (select rapide).
     *
     * Remplace l'ancien bouton Activer/Désactiver : l'administrateur choisit
     * directement le statut souhaité dans la liste déroulante.
     */
    public function updateStatut(Request $request, members $member)
    {
        $this->checkPermission('modifier_membre');

        $data = $request->validate([
            'statut_id' => 'required|integer',
            'motif_suspension' => 'nullable|string|max:500',
            'desactivation_fin' => 'nullable|date|after:now',
        ]);

        // Le statut doit être actif et appartenir à l'association du membre
        // (ou être un statut global).
        $statut = StatutMembre::withoutGlobalScopes()
            ->where('id', $data['statut_id'])
            ->where('actif', true)
            ->where(function ($q) use ($member) {
                $q->whereNull('association_id');
                if ($member->association_id !== null) {
                    $q->orWhere('association_id', $member->association_id);
                }
            })
            ->first();

        if (! $statut) {
            return back()->with('error', 'Ce statut n\'est pas disponible pour ce membre.');
        }

        $code = AccountStatus::normalize($statut->code_statut);
        $ancienCode = AccountStatus::normalize($member->statut_code);

        $isSuspended = str_contains($code, 'suspend');
        $isTempDisabled = $code === 'desactive' || str_contains($code, 'temporair') || str_contains($code, 'temp_');

        if ($isSuspended && trim((string) ($data['motif_suspension'] ?? '')) === '') {
            return back()->withErrors([
                'motif_suspension' => 'Un motif est obligatoire pour suspendre un membre.',
            ]);
        }

        if ($isTempDisabled && empty($data['desactivation_fin'])) {
            return back()->withErrors([
                'desactivation_fin' => 'Une date/heure de fin est obligatoire pour désactiver temporairement un membre.',
            ]);
        }

        $member->update([
            // La colonne historique n'accepte que actif / desactive.
            'statut' => in_array($code, ['actif', 'desactive'], true) ? $code : 'actif',
            'statut_id' => $statut->id,
            // Un membre suspendu n'a JAMAIS de date de fin : il reste suspendu jusqu'à réactivation manuelle.
            'motif_suspension' => $isSuspended ? trim((string) $data['motif_suspension']) : null,
            'desactivation_fin' => $isTempDisabled ? $data['desactivation_fin'] : null,
            'statut_modifie_par' => Auth::id(),
        ]);

        if ($code === 'actif' && $ancienCode !== 'actif') {
            $acteurNom = Auth::user()?->name ?? 'Un administrateur';
            AccountStatus::notifyMemberStatusManagers(
                $member,
                'Statut membre passé à actif',
                "Le statut de {$member->prenom} {$member->nom} est passé à « Actif » (modifié par {$acteurNom})."
            );
        }

        AuditLog::create([
            'association_id' => $member->association_id,
            'user_id' => Auth::id(),
            'action' => 'changement_statut_membre',
            'model_type' => 'Member',
            'model_id' => $member->id,
            'anciennes_valeurs' => ['statut' => $ancienCode],
            'nouvelles_valeurs' => [
                'statut' => $code,
                'statut_id' => $statut->id,
                'motif_suspension' => $member->motif_suspension,
                'desactivation_fin' => $member->desactivation_fin?->toIso8601String(),
            ],
            'ip_address' => $request->ip(),
        ]);

        $libelle = $statut->description_statut ?: $statut->code_statut;

        return back()->with('success', "Statut du membre mis à jour : {$libelle}.");
    }

    /**
     * Télécharger un modèle Excel d'exemple pour l'import des membres
     */
    public function template()
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('L’extension PHP ZipArchive est nécessaire pour générer le modèle Excel.');
        }

        // Ordre aligné sur le formulaire membre (pays de résidence à côté du téléphone).
        $columns = [
            'nom', 'prenom', 'telephone', 'pays_residence', 'email', 'adresse', 'date_adhesion',
            'statut', 'categorie_membre', 'type_piece_identite', 'numero_piece_identite',
        ];
        // Les numéros sont écrits en texte (inlineStr) pour préserver le "+" et les zéros initiaux.
        $examples = [
            ['Kouassi', 'Jean', '+2250701992231', 'CI', 'jean.kouassi@email.com', 'Abidjan Cocody', '2026-01-15', 'actif', 'standard', 'CNI', 'CI0012345678'],
            ['Konan', 'Amoin Estelle', '+33612345678', 'FR', 'estelle.konan@email.com', 'Yopougon Selmer', '2026-02-01', 'actif', 'vip', 'PASSEPORT', 'P1234567'],
            ['Diallo', 'Mamadou', '+221771234567', 'SN', '', 'Treichville Arras', '2026-02-10', 'actif', '', '', ''],
        ];

        $columnName = static function (int $index): string {
            $name = '';
            while ($index > 0) {
                $index--;
                $name = chr(65 + ($index % 26)).$name;
                $index = intdiv($index, 26);
            }

            return $name;
        };
        $cellXml = static function (string $reference, string $value): string {
            $value = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');

            return '<c r="'.$reference.'" s="1" t="inlineStr"><is><t xml:space="preserve">'.$value.'</t></is></c>';
        };

        $colsXml = '<cols>';
        foreach ($columns as $idx => $_) {
            $colNum = $idx + 1;
            $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="22" style="1" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $rows = [];
        foreach (array_merge([$columns], $examples) as $rowIndex => $values) {
            $cells = [];
            foreach ($values as $columnIndex => $value) {
                $cells[] = $cellXml($columnName($columnIndex + 1).($rowIndex + 1), (string) $value);
            }
            $rows[] = '<row r="'.($rowIndex + 1).'">'.implode('', $cells).'</row>';
        }

        // Format texte (@ = numFmtId 49) appliqué à toutes les colonnes et cellules
        // afin que les nouveaux ajouts (ex: +225...) restent au format texte.
        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            .'<sheetData>'.implode('', $rows).'</sheetData></worksheet>';
        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Membres" sheetId="1" r:id="rId1"/></sheets></workbook>';

        $temporaryFile = tempnam(sys_get_temp_dir(), 'modele_membres_');
        if ($temporaryFile === false) {
            throw new \RuntimeException('Impossible de créer le fichier temporaire du modèle Excel.');
        }

        $archive = new \ZipArchive;
        $opened = $archive->open($temporaryFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        if ($opened !== true) {
            unlink($temporaryFile);
            throw new \RuntimeException('Impossible de créer l’archive du modèle Excel.');
        }

        $entries = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
            'xl/workbook.xml' => $workbookXml,
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                .'</Relationships>',
            'xl/styles.xml' => $stylesXml,
            'xl/worksheets/sheet1.xml' => $sheetXml,
        ];

        foreach ($entries as $name => $contents) {
            if (! $archive->addFromString($name, $contents)) {
                $archive->close();
                unlink($temporaryFile);
                throw new \RuntimeException('Impossible de préparer le contenu du modèle Excel.');
            }
        }

        if (! $archive->close()) {
            unlink($temporaryFile);
            throw new \RuntimeException('Impossible de finaliser le modèle Excel.');
        }

        return response()->download(
            $temporaryFile,
            'modele_import_membres.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    /**
     * Importer des membres depuis un fichier Excel (.xlsx, .xls) ou CSV
     */
    public function import(Request $request, TemporaryPasswordService $temporaryPasswords)
    {
        $this->checkPermission('creer_membre');

        $request->validate([
            'fichier' => 'required|file|mimes:xlsx,xls,csv,txt|max:5120',
        ]);

        $file = $request->file('fichier');
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();

        $rows = [];

        // Helper pour convertir une lettre de colonne Excel (A, B, C, ... AA) en index 0-based
        $colLetterToIndex = function ($cellRef) {
            $colLetters = preg_replace('/[0-9]/', '', (string) $cellRef);
            $colLetters = strtoupper($colLetters);
            $len = strlen($colLetters);
            $index = 0;
            for ($i = 0; $i < $len; $i++) {
                $index = $index * 26 + (ord($colLetters[$i]) - ord('A') + 1);
            }

            return max(0, $index - 1);
        };

        if ($extension === 'csv' || $extension === 'txt') {
            // Lecture du fichier CSV
            if (($handle = fopen($path, 'r')) !== false) {
                // Détecter délimiteur (, ou ;)
                $firstLine = fgets($handle);
                $delimiter = strpos($firstLine, ';') !== false ? ';' : ',';
                rewind($handle);

                while (($data = fgetcsv($handle, 1000, $delimiter)) !== false) {
                    $rows[] = array_map('trim', $data);
                }
                fclose($handle);
            }
        } elseif ($extension === 'xlsx' && class_exists('ZipArchive')) {
            // Parser XML direct pour .xlsx avec protections anti-ZIP-bomb et anti-XXE
            $zip = new \ZipArchive;
            if ($zip->open($path) === true) {
                $maxEntries = 100;
                $maxUncompressedBytes = 20 * 1024 * 1024; // 20 Mo max décompressé
                $maxRows = 5000;

                if ($zip->numFiles > $maxEntries) {
                    $zip->close();

                    return redirect()->back()->with('error', 'Le fichier Excel contient trop de composants internes.');
                }

                $totalUncompressed = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    $totalUncompressed += (int) ($stat['size'] ?? 0);
                    if ($totalUncompressed > $maxUncompressedBytes) {
                        $zip->close();

                        return redirect()->back()->with('error', 'Le fichier Excel dépasse la taille maximale décompressée autorisée (20 Mo).');
                    }
                }

                $xmlFlags = LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING;

                // 1. Lire sharedStrings
                $strings = [];
                if ($xmlStrings = $zip->getFromName('xl/sharedStrings.xml')) {
                    $sXml = simplexml_load_string($xmlStrings, 'SimpleXMLElement', $xmlFlags);
                    if ($sXml && isset($sXml->si)) {
                        foreach ($sXml->si as $val) {
                            $strings[] = (string) ($val->t ?? ($val->r ? $val->r->t : ''));
                        }
                    }
                }

                // 2. Lire la première feuille sheet1.xml
                if ($sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml')) {
                    $sXml = simplexml_load_string($sheetXml, 'SimpleXMLElement', $xmlFlags);
                    if ($sXml && isset($sXml->sheetData->row)) {
                        foreach ($sXml->sheetData->row as $r) {
                            if (count($rows) >= $maxRows) {
                                $zip->close();

                                return redirect()->back()->with('error', "Le fichier Excel dépasse la limite de {$maxRows} lignes.");
                            }

                            $row = [];
                            $maxIdx = 0;
                            foreach ($r->c as $c) {
                                $cellRef = (string) $c['r'];
                                $colIdx = $colLetterToIndex($cellRef);
                                if ($colIdx > $maxIdx) {
                                    $maxIdx = $colIdx;
                                }

                                $type = (string) $c['t'];
                                $val = (string) $c->v;
                                if ($type === 's' && isset($strings[(int) $val])) {
                                    $val = $strings[(int) $val];
                                } elseif ($type === 'inlineStr' && isset($c->is->t)) {
                                    $val = (string) $c->is->t;
                                }
                                $row[$colIdx] = trim($val);
                            }

                            // Combler les cellules vides intermédiaires pour préserver les positions de colonnes
                            $normalizedRow = [];
                            for ($k = 0; $k <= $maxIdx; $k++) {
                                $normalizedRow[$k] = $row[$k] ?? '';
                            }

                            if (! empty(array_filter($normalizedRow, fn ($v) => $v !== ''))) {
                                $rows[] = $normalizedRow;
                            }
                        }
                    }
                }
                $zip->close();
            }
        }

        if (count($rows) <= 1) {
            return redirect()->back()->with('error', 'Le fichier ne contient aucune donnée ou est vide.');
        }

        // Helpers de conversion
        $parseDate = function ($value) {
            if (! $value) {
                return now()->toDateString();
            }
            $value = trim($value);

            // Numéro de série de date Excel (ex: 45248)
            if (is_numeric($value) && (int) $value > 1000 && (int) $value < 90000) {
                return Carbon::create(1899, 12, 30)->addDays((int) $value)->toDateString();
            }

            // Formats textuels courants (DD/MM/YYYY, YYYY-MM-DD, etc.)
            $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'd.m.Y', 'm/d/Y'];
            foreach ($formats as $f) {
                try {
                    $parsed = Carbon::createFromFormat($f, $value);
                    if ($parsed && $parsed->format($f) === $value) {
                        return $parsed->toDateString();
                    }
                } catch (\Throwable $e) {
                }
            }

            try {
                return Carbon::parse($value)->toDateString();
            } catch (\Throwable $e) {
                return now()->toDateString();
            }
        };

        /**
         * Retourne [?string $e164, ?string $erreur] pour un numéro de téléphone importé.
         * Les indicatifs internationaux priment toujours ; un numéro local sans indicatif
         * n'est accepté que dans le format historique ivoirien non ambigu (10 chiffres
         * commençant par 0, sans pays ou avec pays_residence = CI), sinon une erreur
         * explicite est renvoyée.
         *
         * @return array{0: ?string, 1: ?string}
         */
        $resolvePhone = function (?string $tel, ?string $paysResidence): array {
            $clean = PhoneNumberFormatter::trim($tel);
            if ($clean === null) {
                return [null, 'numéro de téléphone manquant'];
            }

            $international = str_starts_with($clean, '+') || str_starts_with($clean, '00');
            if ($international) {
                $candidate = str_starts_with($clean, '00') ? '+'.substr($clean, 2) : $clean;
                if (! PhoneNumberFormatter::isValid($candidate, null)) {
                    return [null, "numéro international « {$tel} » invalide"];
                }

                return [PhoneNumberFormatter::normalize($candidate, null), null];
            }

            // Compatibilité historique non ambiguë : ancien format local ivoirien
            // (10 chiffres commençant par 0) sans pays de résidence ou avec CI.
            if (($paysResidence === null || $paysResidence === 'CI') && preg_match('/^0\d{9}$/', $clean)) {
                $candidate = '+225'.$clean;
                if (PhoneNumberFormatter::isValid($candidate, null)) {
                    return [$candidate, null];
                }
            }

            // Récupération Excel : un "+" saisi peut être supprimé si la cellule est en format nombre.
            // On n'accepte que si les chiffres, préfixés de "+", forment un numéro international valide.
            if (preg_match('/^\d{8,15}$/', $clean) && ! str_starts_with($clean, '0')) {
                $candidate = '+'.$clean;
                if (PhoneNumberFormatter::isValid($candidate, null)) {
                    return [PhoneNumberFormatter::normalize($candidate, null), null];
                }
            }

            return [null, "numéro « {$tel} » sans indicatif international (ex: +225...). Dans Excel, mettez la cellule en format Texte pour conserver le « + »."];
        };

        // Ligne 1 = En-têtes normalisés
        $headers = array_map(function ($h) {
            $h = strtolower(trim((string) $h));

            // Retirer les accents
            return iconv('UTF-8', 'ASCII//TRANSLIT', $h) ?: $h;
        }, $rows[0]);

        $findCol = function (array $patterns, array $headers) {
            foreach ($headers as $idx => $header) {
                foreach ($patterns as $pattern) {
                    if (str_contains($header, $pattern)) {
                        return $idx;
                    }
                }
            }

            return false;
        };

        $nomIdx = $findCol(['nom'], $headers);
        $prenomIdx = $findCol(['prenom'], $headers);
        $telIdx = $findCol(['telephone', 'tel', 'contact', 'cellulaire', 'phone'], $headers);
        $emailIdx = $findCol(['email', 'mail', 'courriel'], $headers);
        $adresseIdx = $findCol(['adresse', 'domicile', 'ville', 'commune'], $headers);
        $dateAdhIdx = $findCol(['adhesion', 'date'], $headers);
        $statutIdx = $findCol(['statut', 'etat'], $headers);
        $categorieIdx = $findCol(['categorie_membre', 'categorie'], $headers);
        $typePieceIdx = $findCol(['type_piece', 'type de piece', 'typepiece'], $headers);
        $numeroPieceIdx = $findCol(['numero_piece', 'numero de piece', 'num_piece', 'n_piece'], $headers);
        $paysResidenceIdx = $findCol(['pays_residence', 'pays de residence', 'pays residence'], $headers);

        if ($nomIdx === false || $prenomIdx === false || $telIdx === false) {
            // Si pas d'en-tête explicite détecté, assumer l'ordre du modèle (aligné formulaire) :
            // 0: nom, 1: prenom, 2: telephone, 3: pays_residence, 4: email, 5: adresse,
            // 6: date_adhesion, 7: statut, 8: categorie_membre, 9: type_piece_identite, 10: numero_piece_identite
            $nomIdx = 0;
            $prenomIdx = 1;
            $telIdx = 2;
            $paysResidenceIdx = 3;
            $emailIdx = 4;
            $adresseIdx = 5;
            $dateAdhIdx = 6;
            $statutIdx = 7;
            $categorieIdx = 8;
            $typePieceIdx = 9;
            $numeroPieceIdx = 10;
        }

        $assocId = $this->associationIdCourante();

        // Normalisation commune pour comparer les statuts / types de pièce saisis
        // sans tenir compte de la casse, des accents ni des espaces superflus.
        $normalizeText = function ($value) {
            $value = strtolower(trim((string) $value));
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $value);

            return $ascii !== false ? strtolower($ascii) : $value;
        };

        // Statuts autorisés (uniquement les statuts actifs de l'association + globaux).
        $statutsAutorises = $this->statutsDisponibles($assocId);
        $statutMap = [];
        foreach ($statutsAutorises as $statutModele) {
            $statutMap[$normalizeText($statutModele->code_statut)] = $statutModele;
            if (! empty($statutModele->description_statut)) {
                $statutMap[$normalizeText($statutModele->description_statut)] = $statutModele;
            }
        }
        $statutDefaut = $statutsAutorises->firstWhere('est_defaut', true)
            ?? $statutsAutorises->firstWhere('code_statut', 'actif')
            ?? $statutsAutorises->first();

        $libellesStatuts = $statutsAutorises
            ->map(fn ($s) => $s->description_statut ?: $s->code_statut)
            ->filter()
            ->unique()
            ->values()
            ->implode(', ');

        $categoriesAutorisees = $this->categoriesDisponibles($assocId);
        $categorieMap = [];
        foreach ($categoriesAutorisees as $catModele) {
            $categorieMap[$normalizeText($catModele->code_categorie)] = $catModele;
            if (! empty($catModele->nom)) {
                $categorieMap[$normalizeText($catModele->nom)] = $catModele;
            }
        }

        // Types de pièce autorisés (globaux + ceux de l'association, actifs uniquement).
        $typesPiecesAutorises = TypePieceIdentite::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->whereNull('association_id');
                if ($assocId !== null) {
                    $q->orWhere('association_id', $assocId);
                }
            })
            ->where('statut', true)
            ->get();

        $typePieceMap = [];
        foreach ($typesPiecesAutorises as $typePieceModele) {
            $typePieceMap[$normalizeText($typePieceModele->code_piece)] = $typePieceModele;
            if (! empty($typePieceModele->nom_piece)) {
                $typePieceMap[$normalizeText($typePieceModele->nom_piece)] = $typePieceModele;
            }
        }

        $libellesTypesPieces = $typesPiecesAutorises
            ->pluck('code_piece')
            ->filter()
            ->unique()
            ->values()
            ->implode(', ');

        $imported = 0;
        $ignoredDb = 0;
        $ignoredFileDuplicates = 0;
        $missingInfo = 0;
        $statutsInvalides = 0;
        $categoriesInvalides = 0;
        $typesPiecesInvalides = 0;
        $paysInvalides = 0;
        $telephonesInvalides = 0;
        $lignesRejetees = [];
        $seenInFile = [];

        for ($i = 1; $i < count($rows); $i++) {
            $row = $rows[$i];
            if (empty(array_filter($row, fn ($v) => $v !== '' && $v !== null))) {
                continue;
            }

            $nom = isset($row[$nomIdx]) ? trim((string) $row[$nomIdx]) : null;
            $prenom = isset($row[$prenomIdx]) ? trim((string) $row[$prenomIdx]) : null;
            $telRaw = isset($row[$telIdx]) ? trim((string) $row[$telIdx]) : null;
            $paysResidenceRaw = ($paysResidenceIdx !== false && isset($row[$paysResidenceIdx])) ? trim((string) $row[$paysResidenceIdx]) : '';
            $paysResidence = null;
            if ($paysResidenceRaw !== '') {
                $paysResidence = PhoneNumberFormatter::normalizeCountry($paysResidenceRaw);
                if ($paysResidence === null) {
                    $paysInvalides++;
                    if (count($lignesRejetees) < 5) {
                        $lignesRejetees[] = 'ligne '.($i + 1)." : code pays de résidence « {$paysResidenceRaw} » invalide (code ISO 2 lettres attendu, ex: CI, FR)";
                    }

                    continue;
                }
            }
            [$telephone, $erreurTelephone] = $resolvePhone($telRaw, $paysResidence);
            if ($erreurTelephone !== null) {
                $telephonesInvalides++;
                if (count($lignesRejetees) < 5) {
                    $lignesRejetees[] = 'ligne '.($i + 1).' : '.$erreurTelephone;
                }

                continue;
            }

            $email = ($emailIdx !== false && isset($row[$emailIdx]) && trim((string) $row[$emailIdx]) !== '') ? trim((string) $row[$emailIdx]) : null;
            $adresse = ($adresseIdx !== false && isset($row[$adresseIdx]) && trim((string) $row[$adresseIdx]) !== '') ? trim((string) $row[$adresseIdx]) : 'Non renseignée';
            $dateAdh = ($dateAdhIdx !== false && isset($row[$dateAdhIdx])) ? $parseDate($row[$dateAdhIdx]) : now()->toDateString();
            $typePieceRaw = ($typePieceIdx !== false && isset($row[$typePieceIdx])) ? trim((string) $row[$typePieceIdx]) : '';
            $numeroPiece = ($numeroPieceIdx !== false && isset($row[$numeroPieceIdx])) ? trim((string) $row[$numeroPieceIdx]) : '';
            $statutRaw = ($statutIdx !== false && isset($row[$statutIdx])) ? trim((string) $row[$statutIdx]) : '';
            $categorieRaw = ($categorieIdx !== false && isset($row[$categorieIdx])) ? trim((string) $row[$categorieIdx]) : '';

            if (! $nom || ! $prenom || ! $telephone) {
                $missingInfo++;

                continue;
            }

            // Validation du statut : refuser un code inconnu ou un statut désactivé
            // au lieu de l'importer silencieusement (ex. « actf »).
            if ($statutRaw !== '') {
                $statutKey = $normalizeText($statutRaw);
                if (! isset($statutMap[$statutKey])) {
                    $statutsInvalides++;
                    if (count($lignesRejetees) < 5) {
                        $lignesRejetees[] = 'ligne '.($i + 1)." : statut « {$statutRaw} » inconnu ou inactif";
                    }

                    continue;
                }
                $statutRef = $statutMap[$statutKey];
            } else {
                $statutRef = $statutDefaut;
            }

            $statutId = $statutRef?->id;
            $statutCode = strtolower($statutRef?->code_statut ?? 'actif');
            // La colonne `statut` n'accepte que actif/desactive : les autres codes
            // (suspendu, radie...) bloquent l'accès mais restent identifiés par statut_id.
            $statutEnum = $statutCode === 'actif' ? 'actif' : 'desactive';

            $categorieId = null;
            if ($categorieRaw !== '') {
                $catKey = $normalizeText($categorieRaw);
                if (! isset($categorieMap[$catKey])) {
                    $categoriesInvalides++;
                    if (count($lignesRejetees) < 5) {
                        $lignesRejetees[] = 'ligne '.($i + 1)." : catégorie « {$categorieRaw} » inconnue ou inactive";
                    }

                    continue;
                }
                $categorieId = $categorieMap[$catKey]->id;
            }

            // Validation du type de pièce fourni (facultatif, mais cohérent si présent).
            $typePieceCode = null;
            if ($typePieceRaw !== '') {
                $typePieceKey = $normalizeText($typePieceRaw);
                if (! isset($typePieceMap[$typePieceKey])) {
                    $typesPiecesInvalides++;
                    if (count($lignesRejetees) < 5) {
                        $lignesRejetees[] = 'ligne '.($i + 1)." : type de pièce « {$typePieceRaw} » inconnu";
                    }

                    continue;
                }
                $typePieceCode = $typePieceMap[$typePieceKey]->code_piece;
            }

            // Détecter doublon dans le fichier lui-même
            if (isset($seenInFile[$telephone])) {
                $ignoredFileDuplicates++;

                continue;
            }
            $seenInFile[$telephone] = true;

            // Éviter les doublons déjà présents en base de données
            $exists = members::where('telephone', $telephone)->exists();
            if ($exists) {
                $ignoredDb++;

                continue;
            }

            $member = members::create([
                'association_id' => $assocId,
                'nom' => $nom,
                'prenom' => $prenom,
                'telephone' => $telephone,
                'pays_residence' => $paysResidence,
                'email' => $email,
                'adresse' => $adresse,
                'date_adhesion' => $dateAdh,
                'statut' => $statutEnum,
                'statut_id' => $statutId,
                'categorie_membre_id' => $categorieId,
                'type_piece_identite' => $typePieceCode,
                'numero_piece_identite' => $numeroPiece !== '' ? $numeroPiece : null,
                // Fiche administrative provisoire : pas de compte actif ni d'email avant vérification OCR
                'verification_documentaire_statut' => MemberIdentityVerificationService::STATUS_EN_ATTENTE,
            ]);

            $imported++;
        }

        $details = [];
        $details[] = "{$imported} membre(s) créé(s)";
        if ($imported > 0) {
            $details[] = "{$imported} en attente de vérification documentaire (compte personnel non activé, aucun mot de passe envoyé)";
        }
        if ($ignoredFileDuplicates > 0) {
            $details[] = "{$ignoredFileDuplicates} doublon(s) dans le fichier (enregistré une seule fois)";
        }
        if ($ignoredDb > 0) {
            $details[] = "{$ignoredDb} déjà existant(s) en base (ignorés)";
        }
        if ($missingInfo > 0) {
            $details[] = "{$missingInfo} ligne(s) avec informations incomplètes";
        }
        if ($statutsInvalides > 0) {
            $details[] = "{$statutsInvalides} ligne(s) rejetée(s) pour statut inconnu ou inactif"
                .($libellesStatuts !== '' ? " (statuts acceptés : {$libellesStatuts})" : '');
        }
        if ($categoriesInvalides > 0) {
            $details[] = "{$categoriesInvalides} ligne(s) rejetée(s) pour catégorie inconnue ou inactive";
        }
        if ($typesPiecesInvalides > 0) {
            $details[] = "{$typesPiecesInvalides} ligne(s) rejetée(s) pour type de pièce inconnu"
                .($libellesTypesPieces !== '' ? " (types acceptés : {$libellesTypesPieces})" : '');
        }
        if ($paysInvalides > 0) {
            $details[] = "{$paysInvalides} ligne(s) rejetée(s) pour code pays de résidence invalide";
        }
        if ($telephonesInvalides > 0) {
            $details[] = "{$telephonesInvalides} ligne(s) rejetée(s) pour numéro de téléphone invalide";
        }

        $message = "Résultat de l'import : ".implode(', ', $details).'.';
        if (! empty($lignesRejetees)) {
            $message .= ' Détails : '.implode(' ; ', $lignesRejetees).'.';
        }

        if ($imported > 0) {
            AuditLog::create([
                'association_id' => $this->associationIdCourante(),
                'user_id' => Auth::id(),
                'action' => 'import_membres',
                'model_type' => 'members',
                'model_id' => null,
                'nouvelles_valeurs' => [
                    'importes' => $imported,
                    'doublons_fichier' => $ignoredFileDuplicates,
                    'deja_en_base' => $ignoredDb,
                    'incomplets' => $missingInfo,
                    'statuts_invalides' => $statutsInvalides,
                    'types_pieces_invalides' => $typesPiecesInvalides,
                    'pays_invalides' => $paysInvalides,
                    'telephones_invalides' => $telephonesInvalides,
                ],
                'ip_address' => request()->ip(),
            ]);
        }

        $flashType = ($imported === 0 && ($statutsInvalides > 0 || $typesPiecesInvalides > 0 || $paysInvalides > 0 || $telephonesInvalides > 0))
            ? 'error'
            : 'success';

        return redirect()->back()->with($flashType, $message);
    }

    /**
     * Vérifier (ou remplacer) la pièce d'identité d'un membre existant
     * (notamment après un import Excel provisoire).
     */
    public function verifyDocument(
        Request $request,
        members $member,
        MemberIdentityVerificationService $verification,
        TemporaryPasswordService $temporaryPasswords
    ) {
        $user = Auth::guard('web')->user() ?? $request->user();
        $canVerify = $user && method_exists($user, 'hasPermission') && (
            $user->hasPermission('membres.documents.verifier')
            || $user->hasPermission('modifier_membre')
            || $user->isGestionnaire()
            || $user->isSuperAdmin()
        );
        if (! $canVerify) {
            abort(403, 'Action non autorisée : permission de vérification documentaire requise.');
        }

        $assocId = $this->associationIdCourante();
        if ($assocId !== null && (int) $member->association_id !== (int) $assocId) {
            abort(403, 'Ce membre appartient à une autre association.');
        }

        $maxKb = (int) config('ocr.max_file_size_kb', 5120);
        $allowedExt = implode(',', (array) config('ocr.allowed_extensions', ['jpg', 'jpeg', 'png', 'pdf']));

        $data = $request->validate([
            'nom' => 'nullable|string|max:100',
            'prenom' => 'nullable|string|max:100',
            'type_piece_identite' => 'required|string|max:60',
            'numero_piece_identite' => 'required|string|max:120',
            'recto' => ['required', 'file', "mimes:{$allowedExt}", "max:{$maxKb}"],
            'verso' => ['nullable', 'file', "mimes:{$allowedExt}", "max:{$maxKb}"],
        ], [
            'recto.required' => 'Veuillez téléverser le recto de la pièce d’identité.',
            'type_piece_identite.required' => 'Le type de pièce d’identité est obligatoire.',
            'numero_piece_identite.required' => 'Le numéro de pièce d’identité est obligatoire.',
        ]);

        if ($verification->requiresVerso($data['type_piece_identite']) && ! $request->hasFile('verso')) {
            throw ValidationException::withMessages([
                'verso' => 'Le verso du document est obligatoire pour ce type de pièce.',
            ]);
        }

        $nomDeclare = trim((string) ($data['nom'] ?? $member->nom));
        $prenomDeclare = trim((string) ($data['prenom'] ?? $member->prenom));
        $typePieceModel = $this->typesPiecesDisponibles((int) $member->association_id)
            ->firstWhere('code_piece', $data['type_piece_identite']);

        $tmpRecto = $verification->storeTemporary($request->file('recto'), (int) $member->association_id);
        $tmpVerso = $request->hasFile('verso')
            ? $verification->storeTemporary($request->file('verso'), (int) $member->association_id)
            : null;

        try {
            $ocrResult = $verification->verify($tmpRecto, $tmpVerso, [
                'nom' => $nomDeclare,
                'prenom' => $prenomDeclare,
                'numero_piece' => $data['numero_piece_identite'],
                'code_piece' => $data['type_piece_identite'],
                'nom_piece' => $typePieceModel?->nom_piece,
            ]);
        } catch (OcrUnavailableException $e) {
            $verification->cleanup([$tmpRecto, $tmpVerso]);

            return back()->withErrors(['recto' => $e->getMessage()]);
        }

        if ($ocrResult['status'] !== MemberIdentityVerificationService::STATUS_CONFIRMEE) {
            $verification->cleanup([$tmpRecto, $tmpVerso]);

            // Conserver la fiche provisoire et enregistrer le statut d'échec/illisible
            $member->update([
                'verification_documentaire_statut' => $ocrResult['status'],
            ]);

            MemberIdentityDocument::create([
                'member_id' => $member->id,
                'association_id' => $member->association_id,
                'type_piece_identite_id' => $typePieceModel?->id,
                'code_piece_declare' => $data['type_piece_identite'],
                'numero_piece' => $data['numero_piece_identite'],
                'verification_status' => $ocrResult['status'],
                'ocr_result' => $ocrResult['summary'],
                'verified_at' => now(),
                'verified_by' => Auth::id(),
            ]);

            return back()->withErrors(
                ! empty($ocrResult['mismatches']) ? $ocrResult['mismatches'] : ['recto' => $ocrResult['message']]
            );
        }

        $createdAccount = null;
        DB::transaction(function () use (
            $member,
            $data,
            $nomDeclare,
            $prenomDeclare,
            $typePieceModel,
            $tmpRecto,
            $tmpVerso,
            $ocrResult,
            $verification,
            &$createdAccount
        ) {
            $rectoPath = $verification->promoteToPermanent($tmpRecto, (int) $member->association_id, (int) $member->id, 'recto');
            $versoPath = $tmpVerso
                ? $verification->promoteToPermanent($tmpVerso, (int) $member->association_id, (int) $member->id, 'verso')
                : null;

            $member->update([
                'nom' => $nomDeclare,
                'prenom' => $prenomDeclare,
                'type_piece_identite' => $data['type_piece_identite'],
                'numero_piece_identite' => $data['numero_piece_identite'],
                'verification_documentaire_statut' => MemberIdentityVerificationService::STATUS_CONFIRMEE,
            ]);

            MemberIdentityDocument::create([
                'member_id' => $member->id,
                'association_id' => $member->association_id,
                'type_piece_identite_id' => $typePieceModel?->id,
                'code_piece_declare' => $data['type_piece_identite'],
                'numero_piece' => $data['numero_piece_identite'],
                'recto_path' => $rectoPath,
                'verso_path' => $versoPath,
                'verification_status' => MemberIdentityVerificationService::STATUS_CONFIRMEE,
                'ocr_result' => $ocrResult['summary'],
                'verified_at' => now(),
                'verified_by' => Auth::id(),
            ]);

            $email = strtolower(trim((string) $member->email));
            if (filter_var($email, FILTER_VALIDATE_EMAIL)
                && ! MemberAccount::where('member_id', $member->id)->exists()
                && ! MemberAccount::whereRaw('LOWER(login) = ?', [$email])->exists()
            ) {
                $createdAccount = MemberAccount::create([
                    'member_id' => $member->id,
                    'login' => $email,
                    'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
                    'actif' => true,
                    'force_password_change' => true,
                    'mfa_enabled' => true,
                ]);
            }
        });

        $emailSent = false;
        if ($createdAccount) {
            try {
                $temporaryPasswords->issue($createdAccount);
                $emailSent = true;
            } catch (\Throwable) {
                $emailSent = false;
            }
        }

        AuditLog::create([
            'association_id' => $member->association_id,
            'user_id' => Auth::id(),
            'action' => 'verification_documentaire_membre',
            'model_type' => 'members',
            'model_id' => $member->id,
            'nouvelles_valeurs' => [
                'statut' => MemberIdentityVerificationService::STATUS_CONFIRMEE,
                'code_piece' => $data['type_piece_identite'],
                'email_envoye' => $emailSent,
            ],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Correspondance documentaire confirmée. Les informations correspondent au document fourni.');
    }

    /**
     * Téléchargement / prévisualisation privée sécurisée d'une pièce d'identité.
     */
    public function downloadDocument(Request $request, members $member, MemberIdentityDocument $document, string $side)
    {
        $user = Auth::guard('web')->user() ?? $request->user();
        $canView = $user && method_exists($user, 'hasPermission') && (
            $user->hasPermission('membres.documents.voir')
            || $user->hasPermission('plateforme.documents.voir')
            || $user->isSuperAdmin()
            || $user->isGestionnaire()
        );
        if (! $canView) {
            abort(403, 'Accès non autorisé aux documents d’identité.');
        }

        if ((int) $document->member_id !== (int) $member->id) {
            abort(404);
        }

        $assocId = $this->associationIdCourante();
        if (! $user->isSuperAdmin() && $assocId !== null && (int) $document->association_id !== (int) $assocId) {
            abort(403, 'Ce document appartient à une autre association.');
        }

        $path = $side === 'verso' ? $document->verso_path : $document->recto_path;
        $disk = Storage::disk((string) config('ocr.disk', 'local'));

        if (! $path || ! $disk->exists($path)) {
            abort(404, 'Document introuvable.');
        }

        AuditLog::create([
            'association_id' => $document->association_id,
            'user_id' => Auth::id(),
            'action' => 'consultation_document_identite',
            'model_type' => 'MemberIdentityDocument',
            'model_id' => $document->id,
            'nouvelles_valeurs' => [
                'member_id' => $member->id,
                'face' => $side,
            ],
            'ip_address' => $request->ip(),
        ]);

        return $disk->response($path);
    }
}
