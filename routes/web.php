<?php

use App\Http\Controllers\user;
use App\Http\Controllers\PublicController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Modules\Association\Http\Controllers\AssociationRegistrationController;
use Modules\Members\Http\Controllers\MembrePortalController;
use Modules\Administration\Http\Controllers\PlatformAdminController;
use Modules\Administration\Http\Controllers\AssociationAdminController;
use Modules\Cycle\Http\Controllers\CycleController;
use Modules\Cotisation\Http\Controllers\PaiementController;
use Modules\Cotisation\Http\Controllers\OnlinePaymentController;

/*
|--------------------------------------------------------------------------
| 1. Page d'Accueil Publique (Landing Page) & Authentification
|--------------------------------------------------------------------------
*/
Route::get('/', [PublicController::class, 'index'])->name('landing');

Route::get('/login', function () {
    return Inertia::render('Auth/Login');
})->name('login');

Route::post('/login', [user::class, 'login']);
Route::post('/logout', [user::class, 'logout'])->name('logout');
Route::post('/update', [user::class, 'update'])->name('password.update');
Route::post('/users/{user}/updateall', [user::class, 'updateall'])->name('users.updateall');

Route::get('/utilisateurs', [user::class, 'index'])->name('utilisateurs.index');
Route::post('/utilisateurs', [user::class, 'store'])->name('utilisateurs.store');

Route::post('/password/forgot', [\App\Http\Controllers\PasswordResetController::class, 'forgotPassword'])->name('password.forgot');
Route::get('/mot-de-passe-obligatoire', [\App\Http\Controllers\PasswordResetController::class, 'showChangeRequired'])->name('password.change-required');
Route::post('/mot-de-passe-obligatoire', [\App\Http\Controllers\PasswordResetController::class, 'updateChangeRequired'])->name('password.change-required.update');

/*
|--------------------------------------------------------------------------
| 2. Workflow de Création d'Association (3 étapes)
|--------------------------------------------------------------------------
*/
Route::get('/creer-association', [AssociationRegistrationController::class, 'showStep1'])->name('association.step1');
Route::post('/creer-association', [AssociationRegistrationController::class, 'postStep1']);

Route::get('/creer-association/{association}/administrateur', [AssociationRegistrationController::class, 'showStep2'])->name('association.step2');
Route::post('/creer-association/{association}/administrateur', [AssociationRegistrationController::class, 'postStep2']);

Route::get('/creer-association/{association}/charte', [AssociationRegistrationController::class, 'showStep3'])->name('association.step3');
Route::post('/creer-association/{association}/charte', [AssociationRegistrationController::class, 'postStep3']);

/*
|--------------------------------------------------------------------------
| 3. Espace Membre (Guard 'member')
|--------------------------------------------------------------------------
*/
Route::prefix('membre')->middleware('web')->group(function () {
    Route::get('/dashboard', [MembrePortalController::class, 'dashboard'])->name('membre.dashboard');
    Route::get('/cycles', [MembrePortalController::class, 'cycles'])->name('membre.cycles');
    Route::get('/cycles/{id}', [MembrePortalController::class, 'showCycle'])->name('membre.cycles.show');
    Route::get('/paiements', [MembrePortalController::class, 'paiements'])->name('membre.paiements');
    Route::get('/cautions', [MembrePortalController::class, 'cautions'])->name('membre.cautions');
    Route::get('/penalites', [MembrePortalController::class, 'penalites'])->name('membre.penalites');
    Route::post('/payer', [MembrePortalController::class, 'payer'])->name('membre.payer');
    Route::post('/paiement-en-ligne/initier', [OnlinePaymentController::class, 'initier'])->name('membre.paiement-en-ligne.initier');
    Route::post('/profil', [MembrePortalController::class, 'updateProfil'])->name('membre.profil.update');
});

// Retour & simulation passerelle en ligne (CinetPay)
Route::get('/paiement-en-ligne/retour', [OnlinePaymentController::class, 'retour'])->name('online-payment.retour');
Route::get('/paiement-en-ligne/simulate/{transactionId}', [OnlinePaymentController::class, 'simulate'])->name('online-payment.simulate');
Route::post('/paiement-en-ligne/simulate/{transactionId}', [OnlinePaymentController::class, 'confirmSimulation'])->name('online-payment.simulate.confirm');

/*
|--------------------------------------------------------------------------
| 4. Espace Super Administrateur (Plateforme SaaS)
|--------------------------------------------------------------------------
*/
Route::prefix('super-admin')->middleware(['web', 'auth:web'])->group(function () {
    Route::get('/dashboard', [PlatformAdminController::class, 'dashboard'])->name('superadmin.dashboard');
    Route::get('/associations', [PlatformAdminController::class, 'associations'])->name('superadmin.associations');
    Route::post('/associations/{association}/statut', [PlatformAdminController::class, 'updateAssociationStatut'])->name('superadmin.associations.statut');
    Route::get('/cles-acces', [PlatformAdminController::class, 'clesAcces'])->name('superadmin.cles-acces');
    Route::post('/cles-acces', [PlatformAdminController::class, 'storeCleAcces'])->name('superadmin.cles-acces.store');
    Route::post('/cles-acces/{cle}/revoquer', [PlatformAdminController::class, 'revokeCleAcces'])->name('superadmin.cles-acces.revoke');
    Route::get('/utilisateurs', [PlatformAdminController::class, 'utilisateurs'])->name('superadmin.utilisateurs');
    Route::get('/membres', [PlatformAdminController::class, 'membres'])->name('superadmin.membres');
    Route::get('/cycles', [PlatformAdminController::class, 'cycles'])->name('superadmin.cycles');
    Route::get('/paiements', [PlatformAdminController::class, 'paiements'])->name('superadmin.paiements');
    Route::get('/parametres', [PlatformAdminController::class, 'parametres'])->name('superadmin.parametres');
    Route::get('/types-pieces', [PlatformAdminController::class, 'typesPieces'])->name('superadmin.types-pieces');
    Route::post('/types-pieces', [PlatformAdminController::class, 'storeTypePiece'])->name('superadmin.types-pieces.store');
    Route::post('/types-pieces/{id}', [PlatformAdminController::class, 'updateTypePiece'])->name('superadmin.types-pieces.update');
    Route::get('/moyens-paiement', [PlatformAdminController::class, 'moyensPaiement'])->name('superadmin.moyens-paiement');
    Route::post('/moyens-paiement', [PlatformAdminController::class, 'storeMoyenPaiement'])->name('superadmin.moyens-paiement.store');
    Route::post('/moyens-paiement/{moyen}', [PlatformAdminController::class, 'updateMoyenPaiement'])->name('superadmin.moyens-paiement.update');
    Route::post('/moyens-paiement/{moyen}/toggle', [PlatformAdminController::class, 'toggleMoyenPaiement'])->name('superadmin.moyens-paiement.toggle');
    Route::get('/audit-logs', [PlatformAdminController::class, 'auditLogs'])->name('superadmin.audit-logs');
});

/*
|--------------------------------------------------------------------------
| 5. Administration Association (Rôles, Statuts, Périodicités, Devises, etc.)
|--------------------------------------------------------------------------
*/
Route::prefix('administration')->middleware(['web', 'auth:web'])->group(function () {
    Route::get('/roles', [AssociationAdminController::class, 'roles'])->name('admin.roles');
    Route::post('/roles', [AssociationAdminController::class, 'storeRole'])->name('admin.roles.store');
    Route::post('/roles/{role}/permissions', [AssociationAdminController::class, 'updateRolePermissions'])->name('admin.roles.permissions');

    Route::get('/statuts-membres', [AssociationAdminController::class, 'statutsMembres'])->name('admin.statuts-membres');
    Route::post('/statuts-membres', [AssociationAdminController::class, 'storeStatutMembre'])->name('admin.statuts-membres.store');

    Route::get('/types-pieces', [AssociationAdminController::class, 'typesPieces'])->name('admin.types-pieces');
    Route::post('/types-pieces', [AssociationAdminController::class, 'storeTypePiece'])->name('admin.types-pieces.store');
    Route::post('/types-pieces/{id}', [AssociationAdminController::class, 'updateTypePiece'])->name('admin.types-pieces.update');

    Route::get('/moyens-paiement', [AssociationAdminController::class, 'moyensPaiement'])->name('admin.moyens-paiement');
    Route::post('/moyens-paiement', [AssociationAdminController::class, 'storeMoyenPaiement'])->name('admin.moyens-paiement.store');
    Route::post('/moyens-paiement/{moyen}', [AssociationAdminController::class, 'updateMoyenPaiement'])->name('admin.moyens-paiement.update');
    Route::post('/moyens-paiement/{moyen}/toggle', [AssociationAdminController::class, 'toggleMoyenPaiement'])->name('admin.moyens-paiement.toggle');

    Route::post('/statuts-utilisateurs', [AssociationAdminController::class, 'storeStatutUser'])->name('admin.statuts-utilisateurs.store');

    Route::get('/periodicites', [AssociationAdminController::class, 'periodicites'])->name('admin.periodicites');
    Route::post('/periodicites', [AssociationAdminController::class, 'storePeriodicite'])->name('admin.periodicites.store');

    Route::get('/devises', [AssociationAdminController::class, 'devises'])->name('admin.devises');
    Route::post('/devises', [AssociationAdminController::class, 'storeDevise'])->name('admin.devises.store');

    Route::get('/penalites-regles', [AssociationAdminController::class, 'penalitesRegles'])->name('admin.penalites-regles');
    Route::post('/penalites-regles', [AssociationAdminController::class, 'storePenaliteRegle'])->name('admin.penalites-regles.store');

    Route::get('/charte', [AssociationAdminController::class, 'charte'])->name('admin.charte');
    Route::post('/charte', [AssociationAdminController::class, 'updateCharte'])->name('admin.charte.update');

    Route::get('/utilisateurs/{user}/permissions', [AssociationAdminController::class, 'userPermissions'])->name('admin.user-permissions');
    Route::post('/utilisateurs/{user}/permissions', [AssociationAdminController::class, 'updateUserPermission'])->name('admin.user-permissions.update');
});

/*
|--------------------------------------------------------------------------
| 6. Évolution Cycles & Cotisations (Relance, Retrait, Paiement Anticipé)
|--------------------------------------------------------------------------
*/
Route::middleware(['web', 'auth:web'])->group(function () {
    Route::post('/cycles/{cycle}/relancer', [CycleController::class, 'relancerCycle'])->name('cycles.relancer');
    Route::post('/cycles/{cycle}/membres/{membre}/retirer', [CycleController::class, 'retirerMembre'])->name('cycles.membres.retirer');
    Route::post('/cycles/{cycle}/caution', [CycleController::class, 'enregistrerCaution'])->name('cycles.caution.store');
    Route::post('/paiements/anticipe', [PaiementController::class, 'payerAnticipe'])->name('paiements.anticipe');
    Route::get('/paiements/manuel', [PaiementController::class, 'manuelForm'])->name('paiements.manuel');
    Route::post('/paiements/manuel', [PaiementController::class, 'storeManuel'])->name('paiements.manuel.store');
    Route::post('/cotisations/{cotisation}/utiliser-caution', [PaiementController::class, 'utiliserCaution'])->name('cotisations.utiliser-caution');
});
