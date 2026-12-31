<?php

namespace App\Services;

use Modules\Association\Models\ParametrePlateforme;

/**
 * Reglage centralise (Super Admin) des durees de validite et des modeles
 * d'e-mails de securite. Les bornes sont imposees cote serveur : une valeur
 * hors limites est toujours ramenee dans l'intervalle autorise.
 *
 * Aucun secret SMTP/API n'est lu ni expose par ce service.
 */
class PlatformSecuritySettingsService
{
    public const PREFIXE_DUREE = 'securite.duree.';

    public const PREFIXE_LIMITE = 'securite.limite.';

    public const PREFIXE_MODELE = 'securite.modele.';

    public const CLE_ENVOI_ACTIF = 'securite.envoi_email_actif';

    /** @var array<string, array{label: string, description: string, unite: string, defaut: int, min: int, max: int}> */
    public const LIMITES = [
        'login_max_attempts' => [
            'label' => 'Tentatives de connexion',
            'description' => 'Nombre maximal de tentatives de connexion par minute avant blocage temporaire.',
            'unite' => 'tentatives / min',
            'defaut' => 10,
            'min' => 3,
            'max' => 30,
        ],
        'password_forgot_max_attempts' => [
            'label' => 'Demandes de réinitialisation mot de passe',
            'description' => 'Nombre maximal de demandes de mot de passe oublié par compte et par fenêtre de 15 minutes.',
            'unite' => 'demandes / 15 min',
            'defaut' => 3,
            'min' => 1,
            'max' => 15,
        ],
        'mfa_verify_max_attempts' => [
            'label' => 'Saisies du code MFA',
            'description' => 'Nombre maximal d’essais de saisie du code de double authentification par session et par 10 minutes.',
            'unite' => 'essais / 10 min',
            'defaut' => 5,
            'min' => 3,
            'max' => 15,
        ],
        'mfa_resend_max_attempts' => [
            'label' => 'Renvois de code MFA',
            'description' => 'Nombre maximal de demandes de nouveau code MFA par 10 minutes.',
            'unite' => 'renvois / 10 min',
            'defaut' => 3,
            'min' => 1,
            'max' => 10,
        ],
    ];

    /** @var array<string, array{label: string, description: string, unite: string, defaut: int, min: int, max: int}> */
    public const DUREES = [
        'mfa_challenge_ttl_minutes' => [
            'label' => 'Code MFA (double authentification)',
            'description' => 'Durée de validité du code aléatoire envoyé par e-mail pour la double authentification.',
            'unite' => 'minutes',
            'defaut' => 10,
            'min' => 2,
            'max' => 60,
        ],
        'temporary_password_ttl_hours' => [
            'label' => 'Mot de passe temporaire / reinitialisation',
            'description' => 'Duree de validite du mot de passe temporaire emis apres une reinitialisation ou une creation de compte.',
            'unite' => 'heures',
            'defaut' => 24,
            'min' => 1,
            'max' => 168,
        ],
        'rattachement_code_ttl_minutes' => [
            'label' => 'Code de rattachement volontaire',
            'description' => 'Duree de validite d\'un code de rattachement de compte a une fiche membre d\'une autre association.',
            'unite' => 'minutes',
            'defaut' => 5,
            'min' => 1,
            'max' => 30,
        ],
        'rattachement_confirmation_ttl_minutes' => [
            'label' => 'Invitation / lien de confirmation',
            'description' => 'Duree de validite des liens de confirmation (regroupement de comptes, changement d\'e-mail de connexion).',
            'unite' => 'minutes',
            'defaut' => 15,
            'min' => 2,
            'max' => 120,
        ],
    ];

    /** @var array<string, array{label: string, variables: list<string>, sujet_defaut: string, corps_defaut: string}> */
    public const MODELES = [
        'mfa_login_approval' => [
            'label' => 'Code de double authentification MFA',
            'variables' => ['nom', 'email', 'code', 'duree_minutes', 'ip', 'date'],
            'sujet_defaut' => 'Votre code de vérification - GestTontine',
            'corps_defaut' => "Bonjour {{nom}},\n\nVotre code de double authentification pour le compte {{email}} est : {{code}}\n\nCe code expire dans {{duree_minutes}} minutes.\n\nSi vous n'êtes pas à l'origine de cette connexion, ignorez cet e-mail et modifiez votre mot de passe.",
        ],
        'temporary_password' => [
            'label' => 'Mot de passe temporaire',
            'variables' => ['nom', 'mot_de_passe_temporaire', 'url_connexion'],
            'sujet_defaut' => 'Votre mot de passe temporaire - Tontine',
            'corps_defaut' => "Bonjour {{nom}},\n\nUn mot de passe temporaire a ete genere pour votre compte : {{mot_de_passe_temporaire}}\n\nConnectez-vous via {{url_connexion}} et choisissez immediatement un nouveau mot de passe. Ce mot de passe temporaire expire apres la duree definie par l'administration de la plateforme.",
        ],
        'identity_confirmation' => [
            'label' => 'Confirmation d\'identite (rattachement / fusion / e-mail)',
            'variables' => ['message', 'libelle_action', 'lien_confirmation'],
            'sujet_defaut' => 'Confirmation de votre demande - Tontine',
            'corps_defaut' => "{{message}}\n\nAction : {{libelle_action}}\nLien : {{lien_confirmation}}\n\nSi vous n'etes pas a l'origine de cette demande, ignorez cet e-mail.",
        ],
    ];

    public function duree(string $cle): int
    {
        $regle = self::DUREES[$cle] ?? null;
        if ($regle === null) {
            throw new \InvalidArgumentException("Duree inconnue : {$cle}");
        }

        $brut = ParametrePlateforme::valeur(self::PREFIXE_DUREE.$cle, $regle['defaut']);

        return $this->borner($cle, (int) $brut);
    }

    public function borner(string $cle, int $valeur): int
    {
        $regle = self::DUREES[$cle] ?? null;
        if ($regle === null) {
            throw new \InvalidArgumentException("Duree inconnue : {$cle}");
        }

        return max($regle['min'], min($regle['max'], $valeur));
    }

    public function definirDuree(string $cle, int $valeur): int
    {
        $normalisee = $this->borner($cle, $valeur);
        ParametrePlateforme::definir(self::PREFIXE_DUREE.$cle, $normalisee);

        return $normalisee;
    }

    /** @return array<string, int> */
    public function toutesLesDurees(): array
    {
        $resultat = [];
        foreach (array_keys(self::DUREES) as $cle) {
            $resultat[$cle] = $this->duree($cle);
        }

        return $resultat;
    }

    public function limite(string $cle): int
    {
        $regle = self::LIMITES[$cle] ?? null;
        if ($regle === null) {
            throw new \InvalidArgumentException("Limite inconnue : {$cle}");
        }

        $brut = ParametrePlateforme::valeur(self::PREFIXE_LIMITE.$cle, $regle['defaut']);

        return $this->bornerLimite($cle, (int) $brut);
    }

    public function bornerLimite(string $cle, int $valeur): int
    {
        $regle = self::LIMITES[$cle] ?? null;
        if ($regle === null) {
            throw new \InvalidArgumentException("Limite inconnue : {$cle}");
        }

        return max($regle['min'], min($regle['max'], $valeur));
    }

    public function definirLimite(string $cle, int $valeur): int
    {
        $normalisee = $this->bornerLimite($cle, $valeur);
        ParametrePlateforme::definir(self::PREFIXE_LIMITE.$cle, $normalisee);

        return $normalisee;
    }

    /** @return array<string, int> */
    public function toutesLesLimites(): array
    {
        $resultat = [];
        foreach (array_keys(self::LIMITES) as $cle) {
            $resultat[$cle] = $this->limite($cle);
        }

        return $resultat;
    }

    /** @return array{sujet: string, corps: string, variables: list<string>, personnalise: bool} */
    public function modele(string $cle): array
    {
        $regle = self::MODELES[$cle] ?? null;
        if ($regle === null) {
            throw new \InvalidArgumentException("Modele inconnu : {$cle}");
        }

        $brut = ParametrePlateforme::valeur(self::PREFIXE_MODELE.$cle);
        $decode = is_string($brut) ? json_decode($brut, true) : null;

        return [
            'sujet' => is_array($decode) && is_string($decode['sujet'] ?? null) ? $decode['sujet'] : $regle['sujet_defaut'],
            'corps' => is_array($decode) && is_string($decode['corps'] ?? null) ? $decode['corps'] : $regle['corps_defaut'],
            'variables' => $regle['variables'],
            'personnalise' => is_array($decode),
        ];
    }

    /** @return array<string, array{sujet: string, corps: string, variables: list<string>, personnalise: bool}> */
    public function tousLesModeles(): array
    {
        $resultat = [];
        foreach (array_keys(self::MODELES) as $cle) {
            $resultat[$cle] = $this->modele($cle);
        }

        return $resultat;
    }

    /**
     * Valide et enregistre un modele : seules les variables declarees sont
     * autorisees et aucun balisage HTML/XML n'est accepte (pas d'execution
     * arbitraire ni d'injection dans les e-mails).
     *
     * @throws \InvalidArgumentException
     */
    public function enregistrerModele(string $cle, string $sujet, string $corps): void
    {
        [$sujet, $corps] = $this->validerModele($cle, $sujet, $corps);

        ParametrePlateforme::definir(self::PREFIXE_MODELE.$cle, json_encode([
            'sujet' => $sujet,
            'corps' => $corps,
        ], JSON_UNESCAPED_UNICODE));
    }

    /** @return array{0: string, 1: string} */
    public function validerModele(string $cle, string $sujet, string $corps): array
    {
        $regle = self::MODELES[$cle] ?? null;
        if ($regle === null) {
            throw new \InvalidArgumentException("Modele inconnu : {$cle}");
        }

        $sujet = trim($sujet);
        $corps = trim($corps);

        if ($sujet === '' || $corps === '' || mb_strlen($sujet) > 200 || mb_strlen($corps) > 6000) {
            throw new \InvalidArgumentException('Le sujet et le corps sont obligatoires et doivent rester dans les limites autorisees.');
        }

        foreach ([$sujet, $corps] as $texte) {
            if (preg_match('/<\/?[a-z!\/][^>]*>|<\?/i', $texte)) {
                throw new \InvalidArgumentException('Le modele ne peut contenir ni balisage ni expression arbitraire.');
            }

            preg_match_all('/\{\{([^}]*)\}\}/', $texte, $correspondances);
            foreach ($correspondances[1] as $variable) {
                $variable = trim($variable);
                if (! in_array($variable, $regle['variables'], true)) {
                    throw new \InvalidArgumentException("Variable non autorisee dans ce modele : {{ {$variable} }}.");
                }
            }
        }

        return [$sujet, $corps];
    }

    /** @param array<string, string|int|float|null> $valeurs */
    public function validerEtRendre(string $cle, string $sujet, string $corps, array $valeurs = []): array
    {
        [$sujet, $corps] = $this->validerModele($cle, $sujet, $corps);
        $substitutions = [];
        foreach (self::MODELES[$cle]['variables'] as $variable) {
            $valeur = $valeurs[$variable] ?? '';
            $substitutions['{{'.$variable.'}}'] = is_scalar($valeur) ? (string) $valeur : '';
        }

        return [
            'sujet' => strtr($sujet, $substitutions),
            'corps' => strtr($corps, $substitutions),
        ];
    }

    public function restaurerModele(string $cle): void
    {
        $regle = self::MODELES[$cle] ?? null;
        if ($regle === null) {
            throw new \InvalidArgumentException("Modele inconnu : {$cle}");
        }

        ParametrePlateforme::query()
            ->where('cle', self::PREFIXE_MODELE.$cle)
            ->delete();
    }

    /**
     * Rendu deterministe sans evaluation : remplacement exact des variables
     * autorisees, valeurs nettoyees de tout balisage.
     *
     * @param  array<string, string|int|float|null>  $valeurs
     * @return array{sujet: string, corps: string}
     */
    public function rendreModele(string $cle, array $valeurs = []): array
    {
        $modele = $this->modele($cle);
        $substitutions = [];

        foreach ($modele['variables'] as $variable) {
            $valeur = $valeurs[$variable] ?? '';
            // Remplacement unique et non evalue : les caracteres speciaux des
            // mots de passe temporaires sont preserves tels quels (echappement
            // effectue par la couche MailMessage lors du rendu HTML).
            $substitutions['{{'.$variable.'}}'] = is_scalar($valeur) ? (string) $valeur : '';
        }

        return [
            'sujet' => strtr($modele['sujet'], $substitutions),
            'corps' => strtr($modele['corps'], $substitutions),
        ];
    }

    public function envoiEmailActif(): bool
    {
        $valeur = ParametrePlateforme::valeur(self::CLE_ENVOI_ACTIF, '1');

        return ! in_array((string) $valeur, ['0', 'false', 'non'], true);
    }

    public function definirEnvoiEmailActif(bool $actif): void
    {
        ParametrePlateforme::definir(self::CLE_ENVOI_ACTIF, $actif ? '1' : '0');
    }

    /**
     * Parametres d'envoi non sensibles uniquement : jamais de mot de passe,
     * de cle API, d'hote ou de jeton.
     *
     * @return array{mailer: string, from_address: string, from_name: string, envoi_actif: bool, secrets_exposes: false}
     */
    public function parametresEnvoi(): array
    {
        return [
            'mailer' => (string) config('mail.default', 'log'),
            'from_address' => (string) config('mail.from.address', ''),
            'from_name' => (string) config('mail.from.name', ''),
            'envoi_actif' => $this->envoiEmailActif(),
            'secrets_exposes' => false,
        ];
    }
}
