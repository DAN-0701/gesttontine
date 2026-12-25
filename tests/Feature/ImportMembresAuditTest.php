<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ImportMembresAuditTest extends TestCase
{
    use RefreshDatabase;

    private int $associationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Import & Audit',
            'statut' => 'en_activite',
        ]);
    }

    private function createUserWithRole(string $roleName, array $permissionNames, int $associationId): Users
    {
        $roleId = DB::table('roles')->insertGetId([
            'association_id' => $associationId,
            'nom' => $roleName,
            'statut' => true,
            'est_defaut' => false,
        ]);

        foreach ($permissionNames as $permissionName) {
            $permissionId = (int) DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', $permissionName)
                ->value('id');

            if ($permissionId) {
                DB::table('roles_permissions')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }

        return Users::create([
            'association_id' => $associationId,
            'role_id' => $roleId,
            'name' => ucfirst($roleName),
            'email' => $roleName.'@import-audit.test',
            'password' => bcrypt('secret'),
            'role' => $roleName,
        ]);
    }

    private function createStatut(string $code, string $description, bool $actif, ?int $associationId = null): int
    {
        return DB::table('statuts_membres')->insertGetId([
            'association_id' => $associationId,
            'code_statut' => $code,
            'description_statut' => $description,
            'est_defaut' => $code === 'actif',
            'actif' => $actif,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function csv(array $rows): string
    {
        $lines = [
            'nom;prenom;telephone;email;adresse;date_adhesion;statut;type_piece_identite;numero_piece_identite',
        ];

        foreach ($rows as $row) {
            $lines[] = implode(';', $row);
        }

        return implode("\n", $lines);
    }

    public function test_un_statut_inconnu_est_refuse_et_aucun_membre_n_est_importe(): void
    {
        $admin = $this->createUserWithRole('administrateur', [], $this->associationId);
        $this->createStatut('actif', 'Actif', true);
        $this->createStatut('desactive', 'Désactivé', false);

        $file = UploadedFile::fake()->createWithContent('membres.csv', $this->csv([
            ['Kouassi', 'Jean', '0701992231', 'jean@example.test', 'Abidjan', '2026-01-15', 'actf', 'CNI', 'CI001'],
        ]));

        $response = $this->actingAs($admin, 'web')->post('/members/import', ['fichier' => $file]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertStringContainsString('actf', (string) session('error'));
        $this->assertDatabaseCount('members', 0);
    }

    public function test_un_statut_desactive_est_refuse_a_l_import(): void
    {
        $admin = $this->createUserWithRole('administrateur', [], $this->associationId);
        $this->createStatut('actif', 'Actif', true);
        $this->createStatut('desactive', 'Désactivé', false);

        $file = UploadedFile::fake()->createWithContent('membres.csv', $this->csv([
            ['Konan', 'Estelle', '0502334455', 'estelle@example.test', 'Yopougon', '2026-02-01', 'desactive', '', ''],
        ]));

        $response = $this->actingAs($admin, 'web')->post('/members/import', ['fichier' => $file]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseCount('members', 0);
    }

    public function test_l_import_enregistre_le_statut_et_les_informations_de_piece(): void
    {
        $admin = $this->createUserWithRole('administrateur', [], $this->associationId);
        $statutId = $this->createStatut('actif', 'Actif', true);

        $file = UploadedFile::fake()->createWithContent('membres.csv', $this->csv([
            ['Diallo', 'Mamadou', '0103445566', 'mamadou@example.test', 'Treichville', '2026-02-10', 'actif', 'CNI', 'CI987654'],
        ]));

        $this->actingAs($admin, 'web')
            ->post('/members/import', ['fichier' => $file])
            ->assertRedirect()
            ->assertSessionHas('success');

        $membre = DB::table('members')->where('telephone', '+2250103445566')->first();

        $this->assertNotNull($membre);
        $this->assertSame($this->associationId, (int) $membre->association_id);
        $this->assertSame('actif', $membre->statut);
        $this->assertSame($statutId, (int) $membre->statut_id);
        $this->assertSame('CNI', $membre->type_piece_identite);
        $this->assertSame('CI987654', $membre->numero_piece_identite);
    }

    public function test_le_modele_contient_les_colonnes_de_piece(): void
    {
        $admin = $this->createUserWithRole('administrateur', [], $this->associationId);

        $response = $this->actingAs($admin, 'web')->get('/members/template');

        $response->assertSuccessful();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->assertHeader('content-disposition', 'attachment; filename=modele_import_membres.xlsx');

        $temporaryFile = $response->baseResponse->getFile()->getPathname();
        $archive = new \ZipArchive;
        $opened = $archive->open($temporaryFile);

        try {
            $this->assertSame(true, $opened);
            $worksheet = $archive->getFromName('xl/worksheets/sheet1.xml');
            $this->assertNotFalse($worksheet);
            $this->assertStringContainsString('<t xml:space="preserve">type_piece_identite</t>', $worksheet);
            $this->assertStringContainsString('<t xml:space="preserve">numero_piece_identite</t>', $worksheet);
        } finally {
            if ($opened === true) {
                $archive->close();
            }
            if (is_file($temporaryFile)) {
                unlink($temporaryFile);
            }
        }
    }

    public function test_le_journal_association_ne_montre_que_les_modifications_de_son_association(): void
    {
        $admin = $this->createUserWithRole('administrateur', [], $this->associationId);

        $autreAssociationId = DB::table('associations')->insertGetId([
            'nom' => 'Autre association',
            'statut' => 'en_activite',
        ]);

        DB::table('audit_logs')->insert([
            [
                'association_id' => $this->associationId,
                'user_id' => $admin->id,
                'action' => 'changement_statut_membre',
                'model_type' => 'Member',
                'model_id' => 10,
                'nouvelles_valeurs' => json_encode(['statut' => 'suspendu']),
                'ip_address' => '127.0.0.1',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'association_id' => $autreAssociationId,
                'user_id' => null,
                'action' => 'creation_membre',
                'model_type' => 'Member',
                'model_id' => 99,
                'nouvelles_valeurs' => json_encode(['nom' => 'Intrus']),
                'ip_address' => '127.0.0.2',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->actingAs($admin, 'web')->get('/administration/audit-logs');

        $response->assertSuccessful();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Administration/AuditLogs/Index')
            ->has('logs.data', 1)
            ->where('logs.data.0.action', 'changement_statut_membre')
        );
    }

    public function test_le_journal_association_est_refuse_sans_la_permission_voir_journal_audit(): void
    {
        $auditeur = $this->createUserWithRole('auditeur', ['voir_membres'], $this->associationId);

        $this->actingAs($auditeur, 'web')
            ->get('/administration/audit-logs')
            ->assertForbidden();
    }

    public function test_le_journal_association_est_accessible_avec_la_permission_voir_journal_audit(): void
    {
        $auditeur = $this->createUserWithRole('auditeur', ['voir_journal_audit'], $this->associationId);

        $this->actingAs($auditeur, 'web')
            ->get('/administration/audit-logs')
            ->assertSuccessful();
    }
}
