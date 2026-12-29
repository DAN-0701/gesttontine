<?php

namespace Modules\Members\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Members\Services\Ocr\OcrEngineInterface;

/**
 * Service métier centralisé de stockage privé et de vérification documentaire
 * OCR des pièces d'identité des membres.
 *
 * IMPORTANT : une correspondance OCR ne constitue pas une authentification
 * officielle d'un document. Ne jamais afficher "Document authentifié" :
 * utiliser "Correspondance documentaire confirmée".
 */
class MemberIdentityVerificationService
{
    public const STATUS_EN_ATTENTE = 'en_attente_document';

    public const STATUS_EN_COURS = 'verification_en_cours';

    public const STATUS_CONFIRMEE = 'correspondance_confirmee';

    public const STATUS_ECHOUEE = 'verification_echouee';

    public const STATUS_ILLISIBLE = 'document_illisible';

    /** @var array<string, list<string>> */
    private const TYPE_PATTERNS = [
        'CNI' => [
            'carte nationale d identite',
            'carte d identite nationale',
            'carte d identite',
            'carte d identification',
            'carte nationale',
            'national identity card',
            'national id card',
            'identity card',
            'indentity card',
            'identification card',
            'id card',
            'national id',
            'documento nacional de identidad',
            'carta de identidad',
            'documento de identidade',
            'carteira de identidade',
            'cni',
            'dni',
        ],
        'PASSEPORT' => [
            'passeport',
            'passport',
            'pasaporte',
            'passaporte',
        ],
        'PASSPORT' => [
            'passeport',
            'passport',
            'pasaporte',
            'passaporte',
        ],
        'PERMIS' => [
            'permis de conduire',
            'driving licence',
            'driver license',
            'drivers license',
            'driving license',
            'driving permit',
            'driver s license',
            'driver licence',
            'permiso de conducir',
            'licencia de conducir',
            'carteira de habilitacao',
        ],
        'CARTE_SEJOUR' => [
            'carte de sejour',
            'titre de sejour',
            'carte de resident',
            'residence permit',
            'residence card',
            'resident card',
            'permanent resident card',
            'tarjeta de residencia',
            'cartao de residencia',
        ],
        'CARTE_RESIDENT' => [
            'carte de resident',
            'carte de sejour',
            'titre de sejour',
            'residence permit',
            'residence card',
            'resident card',
            'permanent resident card',
            'tarjeta de residencia',
            'cartao de residencia',
        ],
        'CARTE_CONSULAIRE' => [
            'carte consulaire',
            'consular card',
            'consular id',
            'tarjeta consular',
        ],
        'ATTESTATION' => [
            'attestation d identite',
            'identity certificate',
            'identity attestation',
            'attestation',
        ],
    ];

    public function __construct(private readonly OcrEngineInterface $engine) {}

    public function disk(): string
    {
        return (string) config('ocr.disk', 'local');
    }

    public function requiresVerso(?string $codePiece): bool
    {
        $code = strtoupper(trim((string) $codePiece));
        if ($code === '') {
            return false;
        }

        return ! in_array($code, ['PASSEPORT', 'PASSPORT'], true);
    }

    /**
     * Stocke un fichier téléversé dans un répertoire temporaire privé.
     */
    public function storeTemporary(UploadedFile $file, int $associationId): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $filename = Str::uuid()->toString().'.'.$ext;

        return $file->storeAs("identity-documents/tmp/{$associationId}", $filename, $this->disk());
    }

    /**
     * Déplace un fichier temporaire validé vers le stockage privé permanent du membre.
     */
    public function promoteToPermanent(string $tempPath, int $associationId, int $memberId, string $side): string
    {
        $disk = Storage::disk($this->disk());
        $ext = strtolower(pathinfo($tempPath, PATHINFO_EXTENSION) ?: 'bin');
        $destination = "identity-documents/{$associationId}/{$memberId}/{$side}_".Str::uuid()->toString().'.'.$ext;

        if ($disk->exists($tempPath)) {
            $disk->move($tempPath, $destination);
        }

        return $destination;
    }

    /**
     * @param  list<string|null>  $paths
     */
    public function cleanup(array $paths): void
    {
        $disk = Storage::disk($this->disk());
        foreach ($paths as $path) {
            if ($path && $disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }

    /**
     * Exécute l'OCR sur le recto (et le verso si présent) et compare les 4
     * informations déclarées : nom, prénom, numéro de pièce et type de pièce.
     *
     * @param  array{nom: string, prenom: string, numero_piece: string, code_piece: string, nom_piece?: string|null}  $declared
     * @return array{
     *   status: string,
     *   message: string,
     *   checks: array{nom: bool, prenom: bool, numero_piece: bool, type_piece: bool},
     *   mismatches: array<string, string>,
     *   summary: array<string, mixed>
     * }
     */
    public function verify(string $rectoPath, ?string $versoPath, array $declared): array
    {
        $disk = Storage::disk($this->disk());
        $rectoAbs = $disk->path($rectoPath);
        $texts = [];

        $rectoResult = $this->engine->extractText($rectoAbs);
        $texts[] = $rectoResult->rawText;

        if ($versoPath) {
            $versoResult = $this->engine->extractText($disk->path($versoPath));
            $texts[] = $versoResult->rawText;
        }

        $combinedRaw = trim(implode("\n", $texts));
        $normalizedText = $this->normalizeText($combinedRaw);

        // Document vide ou trop pauvre => illisible
        if (mb_strlen($normalizedText) < 8) {
            return [
                'status' => self::STATUS_ILLISIBLE,
                'message' => 'Le document n’a pas pu être lu correctement. Veuillez fournir une image plus nette.',
                'checks' => [
                    'nom' => false,
                    'prenom' => false,
                    'numero_piece' => false,
                    'type_piece' => false,
                ],
                'mismatches' => [
                    'recto' => 'Le document n’a pas pu être lu correctement. Veuillez fournir une image plus nette.',
                ],
                'summary' => [
                    'engine' => $rectoResult->engine,
                    'readable' => false,
                    'matched_fields' => 0,
                    'verified_label' => 'Document illisible',
                ],
            ];
        }

        $nomDeclared = $this->normalizeName($declared['nom']);
        $prenomDeclared = $this->normalizeName($declared['prenom']);
        $numeroDeclared = $this->normalizeIdNumber($declared['numero_piece']);
        $codePiece = strtoupper(trim($declared['code_piece']));
        $nomPiece = $declared['nom_piece'] ?? null;

        $nomOk = $nomDeclared !== '' && $this->containsWholePhrase($normalizedText, $nomDeclared);
        $prenomOk = $prenomDeclared !== '' && $this->containsWholePhrase($normalizedText, $prenomDeclared);
        $numeroOk = $numeroDeclared !== '' && $this->matchesIdNumber($combinedRaw, $numeroDeclared);
        $typeOk = $this->matchesDocumentType($normalizedText, $codePiece, $nomPiece);

        $checks = [
            'nom' => $nomOk,
            'prenom' => $prenomOk,
            'numero_piece' => $numeroOk,
            'type_piece' => $typeOk,
        ];

        $mismatches = [];
        if (! $nomOk) {
            $mismatches['nom'] = 'Le nom renseigné ne correspond pas au document.';
        }
        if (! $prenomOk) {
            $mismatches['prenom'] = 'Le prénom renseigné ne correspond pas au document.';
        }
        if (! $numeroOk) {
            $mismatches['numero_piece_identite'] = 'Le numéro de pièce renseigné ne correspond pas au document.';
        }
        if (! $typeOk) {
            $mismatches['type_piece_identite'] = 'Le type de pièce sélectionné ne correspond pas au document.';
        }

        $allMatched = empty($mismatches);

        return [
            'status' => $allMatched ? self::STATUS_CONFIRMEE : self::STATUS_ECHOUEE,
            'message' => $allMatched
                ? 'Correspondance documentaire confirmée.'
                : 'Les informations saisies ne correspondent pas intégralement au document fourni.',
            'checks' => $checks,
            'mismatches' => $mismatches,
            'summary' => [
                'engine' => $rectoResult->engine,
                'readable' => true,
                'checks' => $checks,
                'matched_fields' => count(array_filter($checks)),
                'total_fields' => 4,
                'verified_label' => $allMatched ? 'Correspondance documentaire confirmée' : 'Vérification échouée',
            ],
        ];
    }

    public function normalizeText(string $value): string
    {
        $ascii = Str::ascii($value);
        $lower = strtolower($ascii);
        $clean = preg_replace('/[^a-z0-9]+/i', ' ', $lower) ?? '';

        return trim(preg_replace('/\s+/', ' ', $clean) ?? '');
    }

    public function normalizeName(string $value): string
    {
        return $this->normalizeText($value);
    }

    /**
     * Normalisation du numéro de pièce : conserve la casse (sensible aux
     * majuscules/minuscules) et supprime uniquement les séparateurs de
     * présentation autorisés (espaces, tirets, slashes, points).
     */
    public function normalizeIdNumber(string $value): string
    {
        $trimmed = trim(Str::ascii($value));

        return preg_replace('/[\s\-\/\.]+/', '', $trimmed) ?? '';
    }

    private function containsWholePhrase(string $haystack, string $needle): bool
    {
        if ($needle === '') {
            return false;
        }

        $pattern = '/(?<![a-z0-9])'.preg_quote($needle, '/').'(?![a-z0-9])/i';

        return (bool) preg_match($pattern, $haystack);
    }

    /**
     * Extrait les candidats alphanumériques du texte OCR et compare de façon
     * stricte en respectant la casse (jamais une simple sous-chaîne).
     */
    private function matchesIdNumber(string $rawText, string $normalizedDeclared): bool
    {
        $asciiRaw = Str::ascii($rawText);
        // Extrait les jetons pouvant représenter un numéro de pièce (y compris avec espaces/tirets)
        preg_match_all('/[A-Za-z0-9][A-Za-z0-9\-\/\.]{4,}/', $asciiRaw, $matches);

        foreach ($matches[0] ?? [] as $candidate) {
            if ($this->normalizeIdNumber($candidate) === $normalizedDeclared) {
                return true;
            }
        }

        // Fallback sur des jetons séparés par un seul espace (ex: "CI 0029 3849")
        if (str_contains($asciiRaw, ' ')) {
            preg_match_all('/\b[A-Za-z0-9]{2,6}[\s\-\/\.][A-Za-z0-9]{2,6}(?:[\s\-\/\.][A-Za-z0-9]{2,6})?\b/', $asciiRaw, $spacedMatches);
            foreach ($spacedMatches[0] ?? [] as $candidate) {
                if ($this->normalizeIdNumber($candidate) === $normalizedDeclared) {
                    return true;
                }
            }
        }

        return false;
    }

    private function matchesDocumentType(string $normalizedText, string $codePiece, ?string $nomPiece = null): bool
    {
        if ($codePiece === '') {
            return false;
        }

        // « AUTRE » est une catégorie générique : le mot « AUTRE » n'apparaît pas
        // sur les documents. On accepte le type dès lors que le document est lisible
        // (nom, prénom et numéro de pièce restent strictement contrôlés).
        if ($codePiece === 'AUTRE') {
            return true;
        }

        $patterns = self::TYPE_PATTERNS[$codePiece] ?? [];

        if (empty($patterns)) {
            // Pour un type personnalisé, exiger le libellé complet du type
            if ($nomPiece) {
                $normalizedNom = $this->normalizeText($nomPiece);
                if (mb_strlen($normalizedNom) >= 5 && $this->containsWholePhrase($normalizedText, $normalizedNom)) {
                    return true;
                }
            }

            return false;
        }

        foreach ($patterns as $pattern) {
            if ($this->containsWholePhrase($normalizedText, $pattern)) {
                return true;
            }
        }

        return false;
    }
}
