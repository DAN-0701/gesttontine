<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ajoute les permissions granulaires *_plateforme pour permettre au Super
 * Administrateur de deleguer precisement chaque sous-menu (y compris les
 * ecrans de Configuration) a un Administrateur Plateforme.
 *
 * Aucune permission n'est accordee automatiquement aux roles associatifs
 * ni au role platform_admin (le Super Admin accorde explicitement chaque droit).
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private const PERMISSIONS = [
        // Pilotage
        'administrer_associations_plateforme' => 'Entrer dans l’administration des associations',
        'gerer_souscriptions_plateforme' => 'Gérer les souscriptions aux abonnements',

        // Accès utilisateurs
        'consulter_membres_plateforme' => 'Consulter les membres de toutes les associations',
        'gerer_cles_acces_plateforme' => 'Gérer les clés d’accès des associations',

        // Activités
        'consulter_cycles_plateforme' => 'Consulter les cycles et tours des associations',
        'consulter_cotisations_plateforme' => 'Consulter les cotisations et paiements',
        'consulter_cautions_penalites_plateforme' => 'Consulter les cautions et pénalités',

        // Configuration
        'gerer_moyens_paiement_plateforme' => 'Gérer les moyens de paiement globaux',
        'gerer_devises_plateforme' => 'Gérer les devises globales',
        'gerer_types_pieces_plateforme' => 'Gérer les types de pièces d’identité globaux',
        'gerer_penalites_config_plateforme' => 'Gérer les pénalités de référence',
        'gerer_statuts_membres_plateforme' => 'Gérer les statuts des membres globaux',
        'gerer_statuts_utilisateurs_plateforme' => 'Gérer les statuts des utilisateurs globaux',
        'gerer_periodicites_plateforme' => 'Gérer les périodicités globales',
        'gerer_parametres_plateforme' => 'Gérer les paramètres généraux de la plateforme',
        'gerer_configuration_app_plateforme' => 'Gérer la configuration de l’application (nom, logo, paiements)',
        'gerer_securite_emails_plateforme' => 'Gérer la sécurité des comptes et les modèles d’e-mails',

        // Sécurité et audit
        'consulter_interventions_plateforme' => 'Consulter l’historique des interventions',
        'consulter_restrictions_securite_plateforme' => 'Consulter les restrictions de sécurité',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        $columns = Schema::getColumnListing('permissions');

        foreach (self::PERMISSIONS as $nom => $description) {
            $exists = DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', $nom)
                ->exists();

            if ($exists) {
                continue;
            }

            $row = [
                'association_id' => null,
                'nom' => $nom,
                'description' => $description,
            ];

            if (in_array('groupe', $columns, true)) {
                $row['groupe'] = 'plateforme';
            }
            if (in_array('est_defaut', $columns, true)) {
                $row['est_defaut'] = false;
            }
            if (in_array('created_at', $columns, true)) {
                $row['created_at'] = $now;
            }
            if (in_array('updated_at', $columns, true)) {
                $row['updated_at'] = $now;
            }

            DB::table('permissions')->insert($row);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $ids = DB::table('permissions')
            ->whereNull('association_id')
            ->whereIn('nom', array_keys(self::PERMISSIONS))
            ->pluck('id')
            ->all();

        if (empty($ids)) {
            return;
        }

        if (Schema::hasTable('user_permissions')) {
            DB::table('user_permissions')->whereIn('permission_id', $ids)->delete();
        }
        if (Schema::hasTable('roles_permissions')) {
            DB::table('roles_permissions')->whereIn('permission_id', $ids)->delete();
        }

        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
