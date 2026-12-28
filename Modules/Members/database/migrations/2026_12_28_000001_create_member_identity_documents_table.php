<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MEMBER_PERMISSIONS = [
        'membres.documents.televerser' => 'Téléverser les pièces d’identité d’un membre',
        'membres.documents.voir' => 'Consulter les pièces d’identité d’un membre',
        'membres.documents.modifier' => 'Modifier ou remplacer les pièces d’identité d’un membre',
        'membres.documents.verifier' => 'Lancer la vérification OCR des pièces d’identité',
        'membres.documents.statut' => 'Consulter le statut de vérification documentaire des membres',
    ];

    private const PLATFORM_PERMISSIONS = [
        'plateforme.documents.statuts.voir' => 'Consulter les statuts documentaires des membres (plateforme)',
        'plateforme.documents.voir' => 'Consulter les pièces d’identité des membres (plateforme)',
        'plateforme.documents.audit' => 'Consulter l’audit documentaire (plateforme)',
    ];

    public function up(): void
    {
        if (Schema::hasTable('members') && ! Schema::hasColumn('members', 'verification_documentaire_statut')) {
            Schema::table('members', function (Blueprint $table) {
                $table->string('verification_documentaire_statut', 40)
                    ->nullable()
                    ->index('members_verification_doc_statut_idx')
                    ->after('numero_piece_identite');
            });
        }

        if (! Schema::hasTable('member_identity_documents')) {
            Schema::create('member_identity_documents', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('member_id')->index();
                $table->unsignedBigInteger('association_id')->index();
                $table->unsignedBigInteger('type_piece_identite_id')->nullable()->index();
                $table->string('code_piece_declare', 60)->nullable();
                $table->string('numero_piece', 120)->nullable();
                $table->string('recto_path')->nullable();
                $table->string('verso_path')->nullable();
                $table->string('verification_status', 40)->default('en_attente_document')->index();
                $table->json('ocr_result')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->unsignedBigInteger('verified_by')->nullable();
                $table->timestamps();
            });
        }

        $this->seedPermissions();
    }

    public function down(): void
    {
        if (Schema::hasTable('member_identity_documents')) {
            Schema::dropIfExists('member_identity_documents');
        }

        if (Schema::hasTable('members') && Schema::hasColumn('members', 'verification_documentaire_statut')) {
            Schema::table('members', function (Blueprint $table) {
                $table->dropIndex('members_verification_doc_statut_idx');
                $table->dropColumn('verification_documentaire_statut');
            });
        }
    }

    private function seedPermissions(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        $columns = Schema::getColumnListing('permissions');

        $all = [
            'membres' => self::MEMBER_PERMISSIONS,
            'plateforme' => self::PLATFORM_PERMISSIONS,
        ];

        foreach ($all as $groupe => $perms) {
            foreach ($perms as $nom => $description) {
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
                    $row['groupe'] = $groupe;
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
    }
};
