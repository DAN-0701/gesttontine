<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Table moyens_paiement (Module Association)
        if (!Schema::hasTable('moyens_paiement')) {
            Schema::create('moyens_paiement', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->string('code_paiement', 80)->unique();
                $table->string('nom_paiement', 120);
                $table->text('description')->nullable();
                $table->enum('type_paiement', ['en_ligne', 'manuel'])->default('manuel');
                $table->boolean('est_global')->default(false);
                $table->enum('statut', ['actif', 'inactif'])->default('actif');
                $table->timestamps();
            });

            // Moyens de paiement de base de la plateforme (Super Admin)
            DB::table('moyens_paiement')->insert([
                [
                    'association_id' => null,
                    'code_paiement'  => 'ORANGE_MONEY',
                    'nom_paiement'   => 'Orange Money',
                    'description'    => 'Paiement mobile via Orange Money',
                    'type_paiement'  => 'en_ligne',
                    'est_global'     => true,
                    'statut'         => 'actif',
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
                [
                    'association_id' => null,
                    'code_paiement'  => 'MTN_MOMO',
                    'nom_paiement'   => 'MTN Mobile Money',
                    'description'    => 'Paiement mobile via MTN MoMo',
                    'type_paiement'  => 'en_ligne',
                    'est_global'     => true,
                    'statut'         => 'actif',
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
                [
                    'association_id' => null,
                    'code_paiement'  => 'WAVE',
                    'nom_paiement'   => 'Wave',
                    'description'    => 'Paiement mobile via Wave',
                    'type_paiement'  => 'en_ligne',
                    'est_global'     => true,
                    'statut'         => 'actif',
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
                [
                    'association_id' => null,
                    'code_paiement'  => 'PAYPAL',
                    'nom_paiement'   => 'PayPal',
                    'description'    => 'Paiement en ligne via PayPal',
                    'type_paiement'  => 'en_ligne',
                    'est_global'     => true,
                    'statut'         => 'actif',
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
                [
                    'association_id' => null,
                    'code_paiement'  => 'CARTE_BANCAIRE',
                    'nom_paiement'   => 'Carte Bancaire',
                    'description'    => 'Paiement en ligne par carte Visa / Mastercard',
                    'type_paiement'  => 'en_ligne',
                    'est_global'     => true,
                    'statut'         => 'actif',
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
                [
                    'association_id' => null,
                    'code_paiement'  => 'VIREMENT_BANCAIRE',
                    'nom_paiement'   => 'Virement Bancaire',
                    'description'    => 'Virement bancaire sur le compte de l\'association',
                    'type_paiement'  => 'manuel',
                    'est_global'     => true,
                    'statut'         => 'actif',
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
                [
                    'association_id' => null,
                    'code_paiement'  => 'ESPECES',
                    'nom_paiement'   => 'Espèces',
                    'description'    => 'Paiement physique en espèces auprès du trésorier',
                    'type_paiement'  => 'manuel',
                    'est_global'     => true,
                    'statut'         => 'actif',
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
            ]);
        }

        // 2. Table pivot association_moyens_paiement (activation/désactivation par association des moyens globaux)
        if (!Schema::hasTable('association_moyens_paiement')) {
            Schema::create('association_moyens_paiement', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->constrained('associations')->cascadeOnDelete();
                $table->foreignId('moyen_paiement_id')->constrained('moyens_paiement')->cascadeOnDelete();
                $table->enum('statut', ['actif', 'inactif'])->default('actif');
                $table->timestamps();

                $table->unique(['association_id', 'moyen_paiement_id'], 'assoc_moyen_paiement_unique');
            });
        }

        // 3. Ajouter montant_caution sur cycles
        if (Schema::hasTable('cycles') && !Schema::hasColumn('cycles', 'montant_caution')) {
            Schema::table('cycles', function (Blueprint $table) {
                $table->decimal('montant_caution', 15, 2)->default(0)->after('montant_cotisation');
            });
        }

        // 4. Modifier cotisations.statut en VARCHAR(50) pour supporter 'couverte_par_caution'
        if (Schema::hasTable('cotisations')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE cotisations MODIFY COLUMN statut VARCHAR(50) NOT NULL DEFAULT 'en_attente'");
            } else {
                Schema::table('cotisations', function (Blueprint $table) {
                    $table->string('statut', 50)->default('en_attente')->change();
                });
            }
        }

        // 5. Table utilisations_caution (Module Cotisation)
        if (!Schema::hasTable('utilisations_caution')) {
            Schema::create('utilisations_caution', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->foreignId('caution_id')->constrained('cautions')->cascadeOnDelete();
                $table->foreignId('cotisation_id')->constrained('cotisations')->cascadeOnDelete();
                $table->decimal('montant_utilise', 15, 2);
                $table->text('motif')->nullable();
                $table->foreignId('valide_par')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('date_utilisation')->useCurrent();
                $table->timestamps();
            });
        }

        // 6. Mettre à jour la table paiements (moyen_paiement_id, commentaire, enregistre_par nullable)
        if (Schema::hasTable('paiements')) {
            Schema::table('paiements', function (Blueprint $table) {
                if (!Schema::hasColumn('paiements', 'moyen_paiement_id')) {
                    $table->foreignId('moyen_paiement_id')->nullable()->after('mode')->constrained('moyens_paiement')->nullOnDelete();
                }
                if (!Schema::hasColumn('paiements', 'commentaire')) {
                    $table->text('commentaire')->nullable()->after('reference');
                }
            });
            // Rendre enregistre_par nullable pour les paiements en ligne effectués par le membre
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE paiements MODIFY COLUMN enregistre_par BIGINT UNSIGNED NULL");
            } else {
                Schema::table('paiements', function (Blueprint $table) {
                    $table->unsignedBigInteger('enregistre_par')->nullable()->change();
                });
            }
        }

        // 7. Table transactions_en_ligne pour tracer CinetPay et futures passerelles
        if (!Schema::hasTable('transactions_en_ligne')) {
            Schema::create('transactions_en_ligne', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->string('transaction_id', 100)->unique();
                $table->string('gateway', 50)->default('cinetpay');
                $table->foreignId('moyen_paiement_id')->nullable()->constrained('moyens_paiement')->nullOnDelete();
                $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
                $table->foreignId('cycle_id')->nullable()->constrained('cycles')->cascadeOnDelete();
                $table->enum('type_objet', ['cotisation', 'caution'])->default('cotisation');
                $table->json('cotisation_ids')->nullable();
                $table->decimal('montant', 15, 2);
                $table->string('devise', 10)->default('XOF');
                $table->enum('statut', ['en_attente', 'accepte', 'echoue', 'annule'])->default('en_attente');
                $table->text('payment_url')->nullable();
                $table->string('payment_token')->nullable();
                $table->json('metadata')->nullable();
                $table->json('payload_retour')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamps();
            });
        }

        // 8. Ajouter association_id, user_id, member_id sur notifications
        if (Schema::hasTable('notifications')) {
            Schema::table('notifications', function (Blueprint $table) {
                if (!Schema::hasColumn('notifications', 'association_id')) {
                    $table->foreignId('association_id')->nullable()->after('id')->constrained('associations')->cascadeOnDelete();
                }
                if (!Schema::hasColumn('notifications', 'user_id')) {
                    $table->unsignedBigInteger('user_id')->nullable()->after('association_id');
                }
                if (!Schema::hasColumn('notifications', 'member_id')) {
                    $table->unsignedBigInteger('member_id')->nullable()->after('user_id');
                }
            });
        }

        // 9. Insérer les 7 nouvelles permissions (globales + pour chaque association existante)
        $newPerms = [
            ['nom' => 'utiliser_caution',           'description' => 'Utiliser la caution d\'un membre pour couvrir un impayé', 'groupe' => 'cautions'],
            ['nom' => 'consulter_moyens_paiement',  'description' => 'Consulter les moyens de paiement',                        'groupe' => 'moyens_paiement'],
            ['nom' => 'creer_moyen_paiement',       'description' => 'Créer un moyen de paiement personnalisé',                 'groupe' => 'moyens_paiement'],
            ['nom' => 'modifier_moyen_paiement',    'description' => 'Modifier un moyen de paiement personnalisé',              'groupe' => 'moyens_paiement'],
            ['nom' => 'activer_moyen_paiement',     'description' => 'Activer un moyen de paiement',                            'groupe' => 'moyens_paiement'],
            ['nom' => 'desactiver_moyen_paiement',  'description' => 'Désactiver un moyen de paiement',                         'groupe' => 'moyens_paiement'],
            ['nom' => 'enregistrer_paiement_manuel','description' => 'Enregistrer un paiement manuel (espèces, virement...)',   'groupe' => 'paiements'],
        ];

        $tresorierPerms = ['utiliser_caution', 'consulter_moyens_paiement', 'enregistrer_paiement_manuel'];
        $gestionnairePerms = ['consulter_moyens_paiement'];

        // Créer les permissions globales (association_id = null)
        foreach ($newPerms as $p) {
            $exists = DB::table('permissions')->whereNull('association_id')->where('nom', $p['nom'])->exists();
            if (!$exists) {
                $permId = DB::table('permissions')->insertGetId([
                    'association_id' => null,
                    'nom'            => $p['nom'],
                    'description'    => $p['description'],
                    'groupe'         => $p['groupe'],
                    'est_defaut'     => true,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);

                // Lier aux rôles globaux (association_id = null)
                $globalRoles = DB::table('roles')->whereNull('association_id')->get();
                foreach ($globalRoles as $role) {
                    $shouldAttach = ($role->nom === 'administrateur')
                        || ($role->nom === 'tresorier' && in_array($p['nom'], $tresorierPerms))
                        || ($role->nom === 'gestionnaire' && in_array($p['nom'], $gestionnairePerms));

                    if ($shouldAttach) {
                        DB::table('roles_permissions')->insertOrIgnore([
                            'role_id'       => $role->id,
                            'permission_id' => $permId,
                            'created_at'    => now(),
                            'updated_at'    => now(),
                        ]);
                    }
                }
            }
        }

        // Cloner ces permissions pour toutes les associations existantes
        $associations = DB::table('associations')->pluck('id');
        foreach ($associations as $assocId) {
            $assocRoles = DB::table('roles')->where('association_id', $assocId)->get();

            foreach ($newPerms as $p) {
                $permRow = DB::table('permissions')
                    ->where('association_id', $assocId)
                    ->where('nom', $p['nom'])
                    ->first();

                if (!$permRow) {
                    $permId = DB::table('permissions')->insertGetId([
                        'association_id' => $assocId,
                        'nom'            => $p['nom'],
                        'description'    => $p['description'],
                        'groupe'         => $p['groupe'],
                        'est_defaut'     => false,
                        'created_at'     => now(),
                        'updated_at'     => now(),
                    ]);
                } else {
                    $permId = $permRow->id;
                }

                foreach ($assocRoles as $role) {
                    $shouldAttach = ($role->nom === 'administrateur')
                        || ($role->nom === 'tresorier' && in_array($p['nom'], $tresorierPerms))
                        || ($role->nom === 'gestionnaire' && in_array($p['nom'], $gestionnairePerms));

                    if ($shouldAttach) {
                        $rpExists = DB::table('roles_permissions')
                            ->where('role_id', $role->id)
                            ->where('permission_id', $permId)
                            ->exists();
                        if (!$rpExists) {
                            DB::table('roles_permissions')->insert([
                                'role_id'       => $role->id,
                                'permission_id' => $permId,
                                'created_at'    => now(),
                                'updated_at'    => now(),
                            ]);
                        }
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions_en_ligne');
        Schema::dropIfExists('utilisations_caution');
        Schema::dropIfExists('association_moyens_paiement');
        Schema::dropIfExists('moyens_paiement');
    }
};
