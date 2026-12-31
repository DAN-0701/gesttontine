<?php

use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\IdentitySpaceController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PlatformConsultationController;
use App\Http\Controllers\PlatformSecuritySettingsController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\user;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Modules\Abonnement\Http\Controllers\AbonnementController;
use Modules\Association\Http\Controllers\AssociationRegistrationController;
use Modules\Cotisation\Http\Controllers\OnlinePaymentController;
use Modules\Cotisation\Http\Controllers\PaiementController;
use Modules\Cycle\Http\Controllers\CycleController;
use Modules\Gestionnaire\Http\Controllers\AssociationAdminController;
use Modules\Gestionnaire\Http\Controllers\NotificationController;
use Modules\Gestionnaire\Http\Controllers\ParametrePenaliteController;
use Modules\Gestionnaire\Http\Controllers\PlatformAdminController;
use Modules\Members\Http\Controllers\MembrePortalController;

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
Route::get('/mfa/verify', [AccountSecurityController::class, 'challenge'])->name('mfa.challenge');
Route::post('/mfa/verify', [AccountSecurityController::class, 'verifyCode'])->name('mfa.verify');
Route::get('/mfa/status', [AccountSecurityController::class, 'status'])->name('mfa.status');
Route::post('/mfa/complete', [AccountSecurityController::class, 'complete'])->middleware('throttle:5,1')->name('mfa.complete');
Route::post('/mfa/resend', [AccountSecurityController::class, 'resend'])->name('mfa.resend');
Route::get('/mfa/decision/{token}', [AccountSecurityController::class, 'decision'])->name('mfa.decision');
Route::post('/mfa/decision/{token}', [AccountSecurityController::class, 'decide'])->middleware('throttle:5,1')->name('mfa.decision.submit');

Route::middleware(['auth:web', 'assistance.audit'])->group(function () {
    Route::get('/profil', [user::class, 'profil'])->name('profil.index');
    Route::post('/profil', [user::class, 'updateProfil'])->name('profil.update');
    Route::post('/profil/password', [user::class, 'updatePassword'])->name('profil.password');
    Route::post('/profil/mfa', [AccountSecurityController::class, 'updateMfaPreference'])->name('profil.mfa');
});

Route::middleware(['auth.identity'])->group(function () {
    Route::get('/mes-associations', [IdentitySpaceController::class, 'index'])->name('identity.spaces');
    Route::post('/mes-associations/selectionner', [IdentitySpaceController::class, 'select'])->name('identity.spaces.select');
    Route::post('/mes-associations/code', [IdentitySpaceController::class, 'issueCode'])->middleware('throttle:5,1')->name('identity.code.issue');
    Route::post('/mes-associations/code/revoquer', [IdentitySpaceController::class, 'revokeCode'])->name('identity.code.revoke');
    Route::post('/mes-associations/rattacher', [IdentitySpaceController::class, 'rattacher'])->middleware('throttle:5,1')->name('identity.rattacher');
    Route::post('/mes-associations/fusion', [IdentitySpaceController::class, 'startMerge'])->middleware('throttle:5,1')->name('identity.merge.start');
    Route::post('/mes-associations/email', [IdentitySpaceController::class, 'startEmailChange'])->middleware('throttle:5,1')->name('identity.email.start');
});

Route::get('/mes-associations/fusion/confirmer/{token}', [IdentitySpaceController::class, 'confirmMerge'])->name('identite.merge.confirm');
Route::get('/mes-associations/email/confirmer/{token}', [IdentitySpaceController::class, 'confirmEmailChange'])->name('identite.email.confirm');

Route::middleware(['auth:web', 'association.context', 'assistance.audit'])->group(function () {
    Route::post('/update', [user::class, 'update'])->name('password.update');
    Route::post('/users/{user}/updateall', [user::class, 'updateall'])->name('users.updateall');

    Route::get('/utilisateurs', [user::class, 'index'])->name('utilisateurs.index');
    Route::post('/utilisateurs', [user::class, 'store'])->name('utilisateurs.store');
    Route::post('/utilisateurs/{user}/role', [user::class, 'assignRole'])->name('utilisateurs.assign-role');
    Route::post('/utilisateurs/{user}/toggle-statut', [user::class, 'toggleStatut'])->name('utilisateurs.toggle-statut');
    Route::post('/utilisateurs/{user}/statut', [user::class, 'updateStatut'])->name('utilisateurs.update-statut');
});

Route::post('/password/forgot', [PasswordResetController::class, 'forgotPassword'])
    ->name('password.forgot');
Route::get('/reinitialiser-mot-de-passe/{token}', [PasswordResetController::class, 'showResetForm'])
    ->name('password.reset');
Route::post('/reinitialiser-mot-de-passe', [PasswordResetController::class, 'resetPassword'])
    ->middleware('throttle:5,1')
    ->name('password.reset.update');
Route::get('/mot-de-passe-obligatoire', [PasswordResetController::class, 'showChangeRequired'])->name('password.change-required');
Route::post('/mot-de-passe-obligatoire', [PasswordResetController::class, 'updateChangeRequired'])->name('password.change-required.update');

/*
|--------------------------------------------------------------------------
| 2. Workflow de CrÃƒÂ©ation d'Association (4 ÃƒÂ©tapes)
|--------------------------------------------------------------------------
*/
Route::get('/demarrer', [AssociationRegistrationController::class, 'showAbonnement'])->name('association.abonnement');
Route::get('/creer-association', [AssociationRegistrationController::class, 'showStep1'])->name('association.step1');
Route::post('/creer-association', [AssociationRegistrationController::class, 'postStep1']);

Route::get('/creer-association/{association}/administrateur', [AssociationRegistrationController::class, 'showStep2'])->name('association.step2');
Route::post('/creer-association/{association}/administrateur', [AssociationRegistrationController::class, 'postStep2']);

Route::get('/creer-association/{association}/charte', [AssociationRegistrationController::class, 'showStep3'])->name('association.step3');
Route::post('/creer-association/{association}/charte', [AssociationRegistrationController::class, 'postStep3']);

/*
|--------------------------------------------------------------------------
| 2b. Souscription Publique aux Abonnements (CinetPay)
|--------------------------------------------------------------------------
*/
Route::post('/abonnements/souscrire', [AbonnementController::class, 'souscrire'])->middleware('throttle:10,1')->name('abonnements.souscrire');
Route::get('/abonnements/retour', [AbonnementController::class, 'retour'])->name('abonnements.retour');
Route::get('/abonnements/simulate/{reference}', [AbonnementController::class, 'simulate'])->middleware('payment.simulation')->name('abonnements.simulate');
Route::post('/abonnements/simulate/{reference}', [AbonnementController::class, 'confirmSimulation'])->middleware('payment.simulation')->name('abonnements.simulate.confirm');
Route::get('/abonnements/resultat/{reference}', [AbonnementController::class, 'resultat'])->name('abonnements.resultat');

/*
|--------------------------------------------------------------------------
| 3. Espace Membre (Guard 'member')
|--------------------------------------------------------------------------
*/
Route::prefix('membre')->middleware(['web', 'auth:member'])->group(function () {
    Route::get('/dashboard', [MembrePortalController::class, 'dashboard'])->name('membre.dashboard');
    Route::get('/cycles', [MembrePortalController::class, 'cycles'])->name('membre.cycles');
    Route::get('/cycles/{id}', [MembrePortalController::class, 'showCycle'])->name('membre.cycles.show');
    Route::get('/paiements', [MembrePortalController::class, 'paiements'])->name('membre.paiements');
    Route::get('/paiements/{paiement}/recu', [PaiementController::class, 'recu'])->name('membre.paiements.recu');
    Route::get('/cautions', [MembrePortalController::class, 'cautions'])->name('membre.cautions');
    Route::get('/penalites', [MembrePortalController::class, 'penalites'])->name('membre.penalites');
    Route::get('/documents/{type}', [MembrePortalController::class, 'document'])->name('membre.documents.show');
    Route::post('/paiement-en-ligne/initier', [OnlinePaymentController::class, 'initier'])->name('membre.paiement-en-ligne.initier');
    Route::post('/cotisations/{cotisation}/utiliser-caution', [MembrePortalController::class, 'utiliserCaution'])->name('membre.cotisations.utiliser-caution');
    Route::post('/paiements/caution', [MembrePortalController::class, 'payerParCaution'])->name('membre.paiements.caution');
    Route::get('/profil', [MembrePortalController::class, 'profil'])->name('membre.profil');
    Route::post('/profil', [MembrePortalController::class, 'updateProfil'])->name('membre.profil.update');
    Route::post('/profil/password', [MembrePortalController::class, 'updatePassword'])->name('membre.profil.password');
    Route::post('/profil/mfa', [AccountSecurityController::class, 'updateMfaPreference'])->name('membre.profil.mfa');
    Route::post('/profil/documents-identite', [MembrePortalController::class, 'uploadIdentityDocument'])->name('membre.profil.documents.upload');
    Route::get('/profil/documents-identite/{document}/{side}', [MembrePortalController::class, 'downloadIdentityDocument'])
        ->whereIn('side', ['recto', 'verso'])
        ->name('membre.profil.documents.download');
});

// Retour & simulation passerelle en ligne (CinetPay)
Route::get('/paiement-en-ligne/retour', [OnlinePaymentController::class, 'retour'])->name('online-payment.retour');
Route::get('/paiement-en-ligne/simulate/{transactionId}', [OnlinePaymentController::class, 'simulate'])
    ->middleware(['payment.simulation', 'auth:member'])
    ->name('online-payment.simulate');
Route::post('/paiement-en-ligne/simulate/{transactionId}', [OnlinePaymentController::class, 'confirmSimulation'])
    ->middleware(['payment.simulation', 'auth:member'])
    ->name('online-payment.simulate.confirm');

/*
|--------------------------------------------------------------------------
| 4. Espace Super Administrateur
|--------------------------------------------------------------------------
*/
Route::prefix('super-admin')->middleware(['web', 'auth:web'])->group(function () {
    Route::get('/dashboard', [PlatformAdminController::class, 'dashboard'])->name('superadmin.dashboard');
    Route::get('/notifications', [NotificationController::class, 'superAdminPage'])->name('superadmin.notifications');
    Route::get('/associations', [PlatformAdminController::class, 'associations'])->name('superadmin.associations');
    Route::get('/associations/creer', [PlatformAdminController::class, 'showCreateAssociation'])->name('superadmin.associations.creer');
    Route::post('/associations/creer', [PlatformAdminController::class, 'storeCreateAssociation'])->name('superadmin.associations.creer.store');
    Route::post('/associations/{association}/statut', [PlatformAdminController::class, 'updateAssociationStatut'])->name('superadmin.associations.statut');
    Route::get('/administration-association', [PlatformAdminController::class, 'administrationAssociation'])->name('superadmin.admin-association');
    Route::post('/administration-association/selectionner', [PlatformAdminController::class, 'selectionnerAssociation'])->name('superadmin.admin-association.select');
    Route::post('/administration-association/quitter', [PlatformAdminController::class, 'quitterAdministrationAssociation'])->name('superadmin.admin-association.quitter');
    Route::get('/cles-acces', [PlatformAdminController::class, 'clesAcces'])->name('superadmin.cles-acces');
    Route::post('/cles-acces', [PlatformAdminController::class, 'storeCleAcces'])->name('superadmin.cles-acces.store');
    Route::post('/cles-acces/{cle}/revoquer', [PlatformAdminController::class, 'revokeCleAcces'])->name('superadmin.cles-acces.revoke');
    Route::post('/cles-acces/{cle}/reactiver', [PlatformAdminController::class, 'reactiverCleAcces'])->name('superadmin.cles-acces.reactivate');
    Route::get('/utilisateurs', [PlatformAdminController::class, 'utilisateurs'])->name('superadmin.utilisateurs');
    Route::get('/membres', [PlatformAdminController::class, 'membres'])->name('superadmin.membres');
    Route::get('/cycles', [PlatformAdminController::class, 'cycles'])->name('superadmin.cycles');
    Route::get('/paiements', [PlatformAdminController::class, 'paiements'])->name('superadmin.paiements');
    Route::get('/parametres', [PlatformAdminController::class, 'parametres'])->name('superadmin.parametres');
    Route::get('/parametres/{section}', [PlatformAdminController::class, 'parametres'])
        ->where('section', 'penalites|statuts-membres|statuts-utilisateurs|periodicites')
        ->name('superadmin.parametres.section');
    Route::get('/configuration-app', [PlatformAdminController::class, 'configurationApp'])->name('superadmin.configuration-app');
    Route::post('/configuration-app', [PlatformAdminController::class, 'updateConfigurationApp'])->name('superadmin.configuration-app.update');
    Route::post('/parametres/statuts-membres/{statut}/toggle', [PlatformAdminController::class, 'toggleStatutMembreGlobal'])->name('superadmin.parametres.statuts-membres.toggle');
    Route::post('/parametres/statuts-membres', [PlatformAdminController::class, 'storeStatutMembreGlobal'])->name('superadmin.parametres.statuts-membres.store');
    Route::post('/parametres/statuts-membres/{statut}', [PlatformAdminController::class, 'updateStatutMembreGlobal'])->name('superadmin.parametres.statuts-membres.update');
    Route::post('/parametres/statuts-utilisateurs/{statut}/toggle', [PlatformAdminController::class, 'toggleStatutUserGlobal'])->name('superadmin.parametres.statuts-utilisateurs.toggle');
    Route::post('/parametres/statuts-utilisateurs', [PlatformAdminController::class, 'storeStatutUserGlobal'])->name('superadmin.parametres.statuts-utilisateurs.store');
    Route::post('/parametres/statuts-utilisateurs/{statut}', [PlatformAdminController::class, 'updateStatutUserGlobal'])->name('superadmin.parametres.statuts-utilisateurs.update');
    Route::post('/parametres/periodicites/{periodicite}/toggle', [PlatformAdminController::class, 'togglePeriodiciteGlobal'])->name('superadmin.parametres.periodicites.toggle');
    Route::post('/parametres/periodicites', [PlatformAdminController::class, 'storePeriodiciteGlobal'])->name('superadmin.parametres.periodicites.store');
    Route::post('/parametres/periodicites/{periodicite}', [PlatformAdminController::class, 'updatePeriodiciteGlobal'])->name('superadmin.parametres.periodicites.update');
    Route::post('/parametres/penalites', [PlatformAdminController::class, 'storeParametrePenaliteGlobal'])->name('superadmin.parametres.penalites.store');
    Route::post('/parametres/penalites/{parametre}', [PlatformAdminController::class, 'updateParametrePenaliteGlobal'])->name('superadmin.parametres.penalites.update');
    Route::post('/parametres/penalites/{parametre}/toggle', [PlatformAdminController::class, 'toggleParametrePenaliteGlobal'])->name('superadmin.parametres.penalites.toggle');
    Route::get('/roles', [PlatformAdminController::class, 'roles'])->name('superadmin.roles');
    Route::post('/roles', [PlatformAdminController::class, 'storeRole'])->name('superadmin.roles.store');
    Route::post('/roles/{role}', [PlatformAdminController::class, 'updateRole'])->name('superadmin.roles.update');
    Route::post('/roles/{role}/toggle', [PlatformAdminController::class, 'toggleRole'])->name('superadmin.roles.toggle');
    Route::post('/roles/{role}/supprimer', [PlatformAdminController::class, 'destroyRole'])->name('superadmin.roles.destroy');
    Route::get('/super-admins', [PlatformAdminController::class, 'superAdmins'])->name('superadmin.super-admins');
    Route::post('/super-admins', [PlatformAdminController::class, 'storeSuperAdmin'])->name('superadmin.super-admins.store');
    Route::post('/super-admins/{user}', [PlatformAdminController::class, 'updateSuperAdmin'])->name('superadmin.super-admins.update');
    Route::post('/super-admins/{user}/toggle', [PlatformAdminController::class, 'toggleSuperAdmin'])->name('superadmin.super-admins.toggle');
    Route::post('/super-admins/{user}/supprimer', [PlatformAdminController::class, 'destroySuperAdmin'])->name('superadmin.super-admins.destroy');
    Route::post('/super-admins/{user}/restaurer', [PlatformAdminController::class, 'restoreSuperAdmin'])->name('superadmin.super-admins.restore');
    Route::get('/platform-admins', [PlatformAdminController::class, 'platformAdmins'])->name('superadmin.platform-admins');
    Route::post('/platform-admins', [PlatformAdminController::class, 'storePlatformAdmin'])->name('superadmin.platform-admins.store');
    Route::get('/platform-admins/{user}/permissions', [PlatformAdminController::class, 'platformAdminPermissions'])->name('superadmin.platform-admins.permissions');
    Route::post('/platform-admins/{user}/permissions', [PlatformAdminController::class, 'updatePlatformAdminPermission'])->name('superadmin.platform-admins.permissions.update');
    Route::post('/platform-admins/{user}/permissions/groupe', [PlatformAdminController::class, 'updatePlatformAdminPermissionsBulk'])->name('superadmin.platform-admins.permissions.groupe');
    Route::post('/platform-admins/{user}/permissions/reset', [PlatformAdminController::class, 'resetPlatformAdminPermission'])->name('superadmin.platform-admins.permissions.reset');
    Route::post('/platform-admins/{user}', [PlatformAdminController::class, 'updatePlatformAdmin'])->name('superadmin.platform-admins.update');
    Route::post('/platform-admins/{user}/toggle', [PlatformAdminController::class, 'togglePlatformAdmin'])->name('superadmin.platform-admins.toggle');
    Route::post('/platform-admins/{user}/supprimer', [PlatformAdminController::class, 'destroyPlatformAdmin'])->name('superadmin.platform-admins.destroy');
    Route::post('/platform-admins/{user}/restaurer', [PlatformAdminController::class, 'restorePlatformAdmin'])->name('superadmin.platform-admins.restore');
    Route::get('/types-pieces', [PlatformAdminController::class, 'typesPieces'])->name('superadmin.types-pieces');
    Route::post('/types-pieces', [PlatformAdminController::class, 'storeTypePiece'])->name('superadmin.types-pieces.store');
    Route::post('/types-pieces/{id}', [PlatformAdminController::class, 'updateTypePiece'])->name('superadmin.types-pieces.update');
    Route::get('/moyens-paiement', [PlatformAdminController::class, 'moyensPaiement'])->name('superadmin.moyens-paiement');
    Route::post('/moyens-paiement', [PlatformAdminController::class, 'storeMoyenPaiement'])->name('superadmin.moyens-paiement.store');
    Route::post('/moyens-paiement/{moyen}', [PlatformAdminController::class, 'updateMoyenPaiement'])->name('superadmin.moyens-paiement.update');
    Route::post('/moyens-paiement/{moyen}/toggle', [PlatformAdminController::class, 'toggleMoyenPaiement'])->name('superadmin.moyens-paiement.toggle');

    Route::get('/devises', [PlatformAdminController::class, 'devises'])->name('superadmin.devises');
    Route::post('/devises', [PlatformAdminController::class, 'storeDevise'])->name('superadmin.devises.store');
    Route::post('/devises/{devise}', [PlatformAdminController::class, 'updateDevise'])->name('superadmin.devises.update');
    Route::post('/devises/{devise}/toggle', [PlatformAdminController::class, 'toggleDevise'])->name('superadmin.devises.toggle');
    Route::get('/abonnements', [PlatformAdminController::class, 'abonnements'])->name('superadmin.abonnements');
    Route::post('/abonnements', [PlatformAdminController::class, 'storeAbonnement'])->name('superadmin.abonnements.store');
    Route::post('/abonnements/{abonnement}', [PlatformAdminController::class, 'updateAbonnement'])->name('superadmin.abonnements.update');
    Route::post('/abonnements/{abonnement}/toggle', [PlatformAdminController::class, 'toggleAbonnement'])->name('superadmin.abonnements.toggle');
    Route::get('/souscriptions', [PlatformAdminController::class, 'souscriptions'])->name('superadmin.souscriptions');
    Route::post('/souscriptions/{souscription}/bloquer', [PlatformAdminController::class, 'bloquerSouscription'])->name('superadmin.souscriptions.bloquer');
    Route::post('/souscriptions/{souscription}/reactiver', [PlatformAdminController::class, 'reactiverSouscription'])->name('superadmin.souscriptions.reactiver');
    Route::post('/souscriptions/{souscription}/valider-main-en-main', [PlatformAdminController::class, 'validerMainEnMain'])->name('superadmin.souscriptions.valider-main-en-main');
    Route::post('/souscriptions/{souscription}/renvoyer-cle', [PlatformAdminController::class, 'renvoyerCleSouscription'])->name('superadmin.souscriptions.renvoyer');
    Route::post('/souscriptions/{souscription}/regenerer-cle', [PlatformAdminController::class, 'regenererCleSouscription'])->name('superadmin.souscriptions.regenerer');
    Route::post('/souscriptions/{souscription}/revoquer-cle', [PlatformAdminController::class, 'revoquerCleSouscription'])->name('superadmin.souscriptions.revoquer');
    Route::get('/audit-logs', [PlatformAdminController::class, 'auditLogs'])->name('superadmin.audit-logs');

    // Supervision consultative et configuration de securite (Super Admin).
    Route::get('/cautions-penalites', [PlatformConsultationController::class, 'cautionsPenalites'])->name('superadmin.cautions-penalites');
    Route::get('/historique-interventions', [PlatformConsultationController::class, 'historiqueInterventions'])->name('superadmin.historique-interventions');
    Route::get('/restrictions-securite', [PlatformConsultationController::class, 'restrictionsSecurite'])->name('superadmin.restrictions-securite');

    Route::get('/securite-comptes-emails', [PlatformSecuritySettingsController::class, 'index'])->name('superadmin.securite-comptes-emails');
    Route::post('/securite-comptes-emails/durees', [PlatformSecuritySettingsController::class, 'updateDurations'])->name('superadmin.securite.durees.update');
    Route::post('/securite-comptes-emails/limites', [PlatformSecuritySettingsController::class, 'updateLimits'])->name('superadmin.securite.limites.update');
    Route::post('/securite-comptes-emails/modeles', [PlatformSecuritySettingsController::class, 'updateTemplate'])->name('superadmin.securite.modeles.update');
    Route::post('/securite-comptes-emails/modeles/restaurer', [PlatformSecuritySettingsController::class, 'restoreTemplate'])->name('superadmin.securite.modeles.restaurer');
    Route::post('/securite-comptes-emails/modeles/apercu', [PlatformSecuritySettingsController::class, 'previewTemplate'])->name('superadmin.securite.modeles.apercu');
    Route::post('/securite-comptes-emails/envoi-actif', [PlatformSecuritySettingsController::class, 'updateEnvoiActif'])->name('superadmin.securite.envoi-actif.update');
    Route::post('/securite-comptes-emails/test-email', [PlatformSecuritySettingsController::class, 'sendTestMail'])->name('superadmin.securite.test-email');
});

/*
|--------------------------------------------------------------------------
| 5. Administration Association (RÃƒÂ´les, Statuts, PÃƒÂ©riodicitÃƒÂ©s, Devises, etc.)
|--------------------------------------------------------------------------
*/
Route::prefix('administration')->middleware(['web', 'auth:web', 'association.context', 'assistance.audit'])->group(function () {
    Route::get('/roles', [AssociationAdminController::class, 'roles'])->name('admin.roles');
    Route::post('/roles', [AssociationAdminController::class, 'storeRole'])->name('admin.roles.store');
    Route::post('/roles/{role}', [AssociationAdminController::class, 'updateRole'])->name('admin.roles.update');
    Route::post('/roles/base/{roleId}/toggle', [AssociationAdminController::class, 'toggleBaseRole'])->name('admin.roles.base.toggle');
    Route::post('/roles/base/{roleId}/permissions', [AssociationAdminController::class, 'updateBaseRolePermissions'])->name('admin.roles.base.permissions');
    Route::post('/roles/base/{roleId}/permissions/reset', [AssociationAdminController::class, 'resetBaseRolePermissions'])->name('admin.roles.base.permissions.reset');
    Route::post('/roles/{role}/toggle', [AssociationAdminController::class, 'toggleRole'])->name('admin.roles.toggle');
    Route::post('/roles/{role}/permissions', [AssociationAdminController::class, 'updateRolePermissions'])->name('admin.roles.permissions');

    Route::get('/statuts-membres', [AssociationAdminController::class, 'statutsMembres'])->name('admin.statuts-membres');
    Route::post('/statuts-membres', [AssociationAdminController::class, 'storeStatutMembre'])->name('admin.statuts-membres.store');
    Route::post('/statuts-membres/{statut}', [AssociationAdminController::class, 'updateStatutMembre'])->name('admin.statuts-membres.update');
    Route::post('/statuts-membres/{statut}/toggle', [AssociationAdminController::class, 'toggleStatutMembre'])->name('admin.statuts-membres.toggle');
    Route::post('/categories-membres', [AssociationAdminController::class, 'storeCategorieMembre'])->name('admin.categories-membres.store');
    Route::post('/categories-membres/{categorie}', [AssociationAdminController::class, 'updateCategorieMembre'])->name('admin.categories-membres.update');
    Route::post('/categories-membres/{categorie}/toggle', [AssociationAdminController::class, 'toggleCategorieMembre'])->name('admin.categories-membres.toggle');

    Route::get('/types-pieces', [AssociationAdminController::class, 'typesPieces'])->name('admin.types-pieces');
    Route::post('/types-pieces', [AssociationAdminController::class, 'storeTypePiece'])->name('admin.types-pieces.store');
    Route::post('/types-pieces/{id}/personnaliser', [AssociationAdminController::class, 'personnaliserTypePiece'])->name('admin.types-pieces.personnaliser');
    Route::post('/types-pieces/{id}', [AssociationAdminController::class, 'updateTypePiece'])->name('admin.types-pieces.update');
    Route::post('/types-pieces/{id}/toggle', [AssociationAdminController::class, 'toggleTypePiece'])->name('admin.types-pieces.toggle');
    Route::post('/types-pieces/{id}/supprimer', [AssociationAdminController::class, 'destroyTypePiece'])->name('admin.types-pieces.destroy');

    Route::get('/moyens-paiement', [AssociationAdminController::class, 'moyensPaiement'])->name('admin.moyens-paiement');
    Route::post('/moyens-paiement', [AssociationAdminController::class, 'storeMoyenPaiement'])->name('admin.moyens-paiement.store');
    Route::post('/moyens-paiement/{moyen}', [AssociationAdminController::class, 'updateMoyenPaiement'])->name('admin.moyens-paiement.update');
    Route::post('/moyens-paiement/{moyen}/toggle', [AssociationAdminController::class, 'toggleMoyenPaiement'])->name('admin.moyens-paiement.toggle');

    Route::post('/statuts-utilisateurs', [AssociationAdminController::class, 'storeStatutUser'])->name('admin.statuts-utilisateurs.store');
    Route::post('/statuts-utilisateurs/{statut}', [AssociationAdminController::class, 'updateStatutUser'])->name('admin.statuts-utilisateurs.update');
    Route::post('/statuts-utilisateurs/{statut}/toggle', [AssociationAdminController::class, 'toggleStatutUser'])->name('admin.statuts-utilisateurs.toggle');

    Route::get('/periodicites', [AssociationAdminController::class, 'periodicites'])->name('admin.periodicites');
    Route::post('/periodicites', [AssociationAdminController::class, 'storePeriodicite'])->name('admin.periodicites.store');
    Route::post('/periodicites/{periodicite}', [AssociationAdminController::class, 'updatePeriodicite'])->name('admin.periodicites.update');
    Route::post('/periodicites/{periodicite}/toggle', [AssociationAdminController::class, 'togglePeriodicite'])->name('admin.periodicites.toggle');

    Route::get('/devises', [AssociationAdminController::class, 'devises'])->name('admin.devises');
    Route::post('/devises', [AssociationAdminController::class, 'storeDevise'])->name('admin.devises.store');
    Route::post('/devises/{devise}/toggle', [AssociationAdminController::class, 'toggleDevise'])->name('admin.devises.toggle');
    Route::post('/devises/{devise}/defaut', [AssociationAdminController::class, 'setDefautDevise'])->name('admin.devises.defaut');

    Route::get('/modeles-cautions', [AssociationAdminController::class, 'modelesCautions'])->name('admin.modeles-cautions');
    Route::post('/modeles-cautions', [AssociationAdminController::class, 'storeModeleCaution'])->name('admin.modeles-cautions.store');
    Route::post('/modeles-cautions/{modele}', [AssociationAdminController::class, 'updateModeleCaution'])->name('admin.modeles-cautions.update');
    Route::post('/modeles-cautions/{modele}/toggle', [AssociationAdminController::class, 'toggleModeleCaution'])->name('admin.modeles-cautions.toggle');

    Route::get('/parametres-penalites', [ParametrePenaliteController::class, 'index'])->name('admin.parametres-penalites');
    Route::post('/parametres-penalites', [ParametrePenaliteController::class, 'store'])->name('admin.parametres-penalites.store');
    Route::post('/parametres-penalites/{id}/personnaliser', [ParametrePenaliteController::class, 'personnaliser'])->name('admin.parametres-penalites.personnaliser');
    Route::post('/parametres-penalites/{parametre}', [ParametrePenaliteController::class, 'update'])->name('admin.parametres-penalites.update');
    Route::post('/parametres-penalites/{parametre}/toggle', [ParametrePenaliteController::class, 'toggle'])->name('admin.parametres-penalites.toggle');
    Route::post('/parametres-penalites/{parametre}/supprimer', [ParametrePenaliteController::class, 'destroy'])->name('admin.parametres-penalites.destroy');

    Route::get('/penalites-regles', [AssociationAdminController::class, 'penalitesRegles'])->name('admin.penalites-regles');
    Route::post('/penalites-regles', [AssociationAdminController::class, 'storePenaliteRegle'])->name('admin.penalites-regles.store');
    Route::post('/penalites-regles/{regle}', [AssociationAdminController::class, 'updatePenaliteRegle'])->name('admin.penalites-regles.update');
    Route::post('/penalites-regles/{regle}/toggle', [AssociationAdminController::class, 'togglePenaliteRegle'])->name('admin.penalites-regles.toggle');

    Route::get('/charte', [AssociationAdminController::class, 'charte'])->name('admin.charte');
    Route::post('/charte/identite', [AssociationAdminController::class, 'updateCharteIdentite'])->name('admin.charte.identite');
    Route::post('/charte/logo', [AssociationAdminController::class, 'updateCharteLogo'])->name('admin.charte.logo');
    Route::delete('/charte/logo', [AssociationAdminController::class, 'deleteCharteLogo'])->name('admin.charte.logo.delete');
    Route::post('/charte/document', [AssociationAdminController::class, 'updateCharteDocument'])->name('admin.charte.document');
    Route::post('/charte/organigramme', [AssociationAdminController::class, 'updateCharteOrganigramme'])->name('admin.charte.organigramme');
    Route::get('/charte/documents/{document}/telecharger', [AssociationAdminController::class, 'downloadCharteDocument'])->name('admin.charte.documents.download');
    Route::post('/charte/informations', [AssociationAdminController::class, 'updateCharteInformations'])->name('admin.charte.informations');
    Route::post('/charte/caution-automatique', [AssociationAdminController::class, 'updateCautionAutomatique'])->name('admin.charte.caution-automatique');

    Route::get('/utilisateurs/{user}/permissions', [AssociationAdminController::class, 'userPermissions'])->name('admin.user-permissions');
    Route::post('/utilisateurs/{user}/permissions', [AssociationAdminController::class, 'updateUserPermission'])->name('admin.user-permissions.update');
    Route::post('/utilisateurs/{user}/permissions/groupe', [AssociationAdminController::class, 'updateUserPermissionsBulk'])->name('admin.user-permissions.bulk');
    Route::post('/utilisateurs/{user}/permissions/reset', [AssociationAdminController::class, 'resetUserPermissions'])->name('admin.user-permissions.reset');

    Route::get('/audit-logs', [AssociationAdminController::class, 'auditLogs'])->name('admin.audit-logs');
});

/*
|--------------------------------------------------------------------------
| 6. Ãƒâ€°volution Cycles & Cotisations (Relance, Retrait, Paiement AnticipÃƒÂ©)
|--------------------------------------------------------------------------
*/
Route::middleware(['web', 'auth:web', 'association.context', 'assistance.audit'])->group(function () {
    Route::get('/cycles/{cycle}/relancer-form', [CycleController::class, 'relancerForm'])->name('cycles.relancer-form');
    Route::post('/cycles/{cycle}/relancer', [CycleController::class, 'relancerCycle'])->name('cycles.relancer');
    Route::post('/cycles/{cycle}/membres/{membre}/retirer', [CycleController::class, 'retirerMembre'])->name('cycles.membres.retirer');
    Route::post('/cycles/{cycle}/caution', [CycleController::class, 'enregistrerCaution'])->name('cycles.caution.store');
    Route::post('/paiements/anticipe', [PaiementController::class, 'payerAnticipe'])->name('paiements.anticipe');
    Route::post('/paiements/caution', [PaiementController::class, 'payerParCaution'])->name('paiements.caution');
    Route::get('/paiements/manuel', [PaiementController::class, 'manuelForm'])->name('paiements.manuel');
    Route::post('/paiements/manuel', [PaiementController::class, 'storeManuel'])->name('paiements.manuel.store');
    Route::get('/paiements/{paiement}/recu', [PaiementController::class, 'recu'])->name('paiements.recu');
    Route::post('/cotisations/{cotisation}/utiliser-caution', [PaiementController::class, 'utiliserCaution'])->name('cotisations.utiliser-caution');
});
