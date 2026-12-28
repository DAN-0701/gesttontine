<?php

namespace App\Support;

use App\Models\Users;

/**
 * Navigation commune Super Admin / Administrateur Plateforme, calculee
 * cote serveur a partir des autorisations effectives de l'utilisateur.
 *
 * Le frontend ne fait que refleter cette liste : aucune entree non autorisee
 * n'est transmise via Inertia.
 */
class PlatformNavigation
{
    /** @return list<array{key: string, label: string, items: list<array{href: string, label: string, superAdminOnly?: bool, permissions?: list<string>}>}> */
    public static function definition(): array
    {
        return [
            [
                'key' => 'tableau-de-bord',
                'label' => 'Tableau de bord',
                'items' => [
                    ['href' => '/super-admin/dashboard', 'label' => 'Tableau de bord', 'permissions' => ['consulter_statistiques_plateforme']],
                ],
            ],
            [
                'key' => 'pilotage',
                'label' => 'Pilotage',
                'items' => [
                    ['href' => '/super-admin/associations', 'label' => 'Associations', 'permissions' => ['gerer_associations_plateforme']],
                    ['href' => '/super-admin/administration-association', 'label' => 'Administration des associations', 'permissions' => ['administrer_associations_plateforme', 'gerer_associations_plateforme']],
                    ['href' => '/super-admin/abonnements', 'label' => 'Abonnements', 'permissions' => ['gerer_abonnements_plateforme']],
                    ['href' => '/super-admin/souscriptions', 'label' => 'Souscriptions', 'permissions' => ['gerer_souscriptions_plateforme', 'gerer_abonnements_plateforme']],
                ],
            ],
            [
                'key' => 'acces-utilisateurs',
                'label' => 'Accès utilisateurs',
                'items' => [
                    ['href' => '/super-admin/utilisateurs', 'label' => 'Utilisateurs des associations', 'permissions' => ['gerer_comptes_plateforme']],
                    ['href' => '/super-admin/membres', 'label' => 'Membres des associations', 'permissions' => ['consulter_membres_plateforme', 'gerer_associations_plateforme', 'consulter_statistiques_plateforme']],
                    ['href' => '/super-admin/cles-acces', 'label' => "Clés d'accès", 'permissions' => ['gerer_cles_acces_plateforme', 'gerer_associations_plateforme']],
                    ['href' => '/super-admin/super-admins', 'label' => 'Super administrateurs', 'superAdminOnly' => true],
                    ['href' => '/super-admin/platform-admins', 'label' => 'Administrateurs plateforme', 'permissions' => ['creer_administrateur_plateforme', 'modifier_administrateur_plateforme', 'activer_desactiver_administrateur_plateforme', 'gerer_permissions_administrateur_plateforme']],
                ],
            ],
            [
                'key' => 'activites',
                'label' => 'Activités',
                'items' => [
                    ['href' => '/super-admin/cycles', 'label' => 'Cycles et tours', 'permissions' => ['consulter_cycles_plateforme', 'gerer_associations_plateforme', 'consulter_statistiques_plateforme']],
                    ['href' => '/super-admin/paiements', 'label' => 'Cotisations', 'permissions' => ['consulter_cotisations_plateforme', 'gerer_associations_plateforme', 'consulter_statistiques_plateforme']],
                    ['href' => '/super-admin/cautions-penalites', 'label' => 'Cautions et pénalités', 'permissions' => ['consulter_cautions_penalites_plateforme', 'gerer_associations_plateforme', 'consulter_statistiques_plateforme']],
                ],
            ],
            [
                'key' => 'configuration',
                'label' => 'Configuration',
                'items' => [
                    ['href' => '/super-admin/moyens-paiement', 'label' => 'Moyens de paiement', 'permissions' => ['gerer_moyens_paiement_plateforme']],
                    ['href' => '/super-admin/devises', 'label' => 'Devises', 'permissions' => ['gerer_devises_plateforme']],
                    ['href' => '/super-admin/types-pieces', 'label' => 'Types de pièces', 'permissions' => ['gerer_types_pieces_plateforme']],
                    ['href' => '/super-admin/roles', 'label' => 'Rôles utilisateurs', 'permissions' => ['gerer_roles_plateforme']],
                    ['href' => '/super-admin/parametres/penalites', 'label' => 'Pénalités', 'permissions' => ['gerer_penalites_config_plateforme']],
                    ['href' => '/super-admin/parametres/statuts-membres', 'label' => 'Statuts des membres', 'permissions' => ['gerer_statuts_membres_plateforme']],
                    ['href' => '/super-admin/parametres/statuts-utilisateurs', 'label' => 'Statuts des utilisateurs', 'permissions' => ['gerer_statuts_utilisateurs_plateforme']],
                    ['href' => '/super-admin/parametres/periodicites', 'label' => 'Périodicités', 'permissions' => ['gerer_periodicites_plateforme']],
                    ['href' => '/super-admin/parametres', 'label' => 'Paramètres plateforme', 'permissions' => ['gerer_parametres_plateforme']],
                    ['href' => '/super-admin/configuration-app', 'label' => "Configuration de l'application", 'permissions' => ['gerer_configuration_app_plateforme']],
                    ['href' => '/super-admin/securite-comptes-emails', 'label' => 'Sécurité des comptes et emails', 'permissions' => ['gerer_securite_emails_plateforme']],
                ],
            ],
            [
                'key' => 'securite-audit',
                'label' => 'Sécurité et audit',
                'items' => [
                    ['href' => '/super-admin/audit-logs', 'label' => "Journal d'audit", 'permissions' => ['consulter_audit_plateforme']],
                    ['href' => '/super-admin/historique-interventions', 'label' => 'Historique des interventions', 'permissions' => ['consulter_interventions_plateforme', 'consulter_audit_plateforme']],
                    ['href' => '/super-admin/restrictions-securite', 'label' => 'Restrictions de sécurité', 'permissions' => ['consulter_restrictions_securite_plateforme', 'consulter_audit_plateforme']],
                ],
            ],
        ];
    }

    /** @return list<array{key: string, label: string, items: list<array{href: string, label: string}>}> */
    public static function groups(Users $user): array
    {
        if (! $user->isSuperAdmin() && ! $user->isPlatformAdmin()) {
            return [];
        }

        $resultat = [];
        foreach (self::definition() as $groupe) {
            $items = [];
            foreach ($groupe['items'] as $item) {
                if (! empty($item['superAdminOnly']) && ! $user->isSuperAdmin()) {
                    continue;
                }
                if (! empty($item['permissions']) && ! $user->isSuperAdmin()) {
                    $autorise = false;
                    foreach ($item['permissions'] as $permission) {
                        if ($user->hasPermission($permission)) {
                            $autorise = true;
                            break;
                        }
                    }
                    if (! $autorise) {
                        continue;
                    }
                }
                $items[] = ['href' => $item['href'], 'label' => $item['label']];
            }

            if ($items !== []) {
                $resultat[] = [
                    'key' => $groupe['key'],
                    'label' => $groupe['label'],
                    'items' => $items,
                ];
            }
        }

        return $resultat;
    }
}
