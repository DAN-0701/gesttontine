/**
 * Regroupement partagé des permissions pour les écrans « Rôles & Droits » et
 * « Droits individuels ». La valeur `groupe` enregistrée en base fait foi ;
 * une table de noms connus et quelques heuristiques servent de repli afin
 * qu'aucune permission ne disparaisse d'un groupe.
 */

export const PERMISSION_GROUPS = [
    { key: 'membres', label: 'Membres' },
    { key: 'cycles', label: 'Cycles & Tours' },
    { key: 'paiements', label: 'Paiements, Cotisations & Cautions' },
    { key: 'penalites', label: 'Pénalités' },
    { key: 'moyens_paiement', label: 'Moyens de paiement' },
    { key: 'abonnements', label: 'Abonnements' },
    { key: 'utilisateurs', label: 'Utilisateurs' },
    { key: 'administration', label: 'Administration & Consultation' },
    { key: 'parametrage', label: 'Paramétrage (statuts, pièces, périodicités, devises)' },
    { key: 'cautions', label: 'Modèles de cautions' },
    { key: 'general', label: 'Général' },
    { key: 'autres', label: 'Autres permissions' },
]

const KNOWN_GROUPS = new Set(
    PERMISSION_GROUPS.map((group) => group.key).filter((key) => key !== 'autres')
)

const NAME_GROUPS = {
    voir_membres: 'membres',
    creer_membre: 'membres',
    modifier_membre: 'membres',
    supprimer_membre: 'membres',
    voir_cycles: 'cycles',
    creer_cycle: 'cycles',
    demarrer_cycle: 'cycles',
    cloturer_cycle: 'cycles',
    cloturer_tour: 'cycles',
    changer_beneficiaire: 'cycles',
    relancer_cycle: 'cycles',
    retirer_membre: 'cycles',
    voir_parametres_cycle: 'cycles',
    voir_cotisations: 'paiements',
    enregistrer_paiement: 'paiements',
    enregistrer_paiement_manuel: 'paiements',
    corriger_paiement: 'paiements',
    annuler_paiement: 'paiements',
    utiliser_caution: 'paiements',
    penalite: 'penalites',
    payer_penalite: 'penalites',
    annuler_penalite: 'penalites',
    voir_parametres_penalites: 'penalites',
    voir_regles_penalites: 'penalites',
    creer_parametre_penalite: 'penalites',
    modifier_parametre_penalite: 'penalites',
    activer_parametre_penalite: 'penalites',
    desactiver_parametre_penalite: 'penalites',
    supprimer_parametre_penalite: 'penalites',
    creer_regle_penalite: 'penalites',
    modifier_regle_penalite: 'penalites',
    activer_regle_penalite: 'penalites',
    desactiver_regle_penalite: 'penalites',
    voir_moyens_paiement: 'moyens_paiement',
    consulter_moyens_paiement: 'moyens_paiement',
    creer_moyen_paiement: 'moyens_paiement',
    modifier_moyen_paiement: 'moyens_paiement',
    activer_moyen_paiement: 'moyens_paiement',
    desactiver_moyen_paiement: 'moyens_paiement',
    voir_utilisateurs: 'utilisateurs',
    creer_utilisateur: 'utilisateurs',
    modifier_utilisateur: 'utilisateurs',
    voir_roles: 'administration',
    gerer_roles: 'administration',
    personnaliser_role: 'administration',
    voir_statuts_utilisateurs: 'administration',
    creer_statut_user: 'administration',
    modifier_statut_user: 'administration',
    voir_charte: 'administration',
    gerer_charte: 'administration',
    telecharger_documents_charte: 'administration',
    voir_abonnement: 'abonnements',
    renouveler_abonnement: 'abonnements',
    voir_journal_audit: 'administration',
    voir_statuts_membres: 'parametrage',
    creer_statut_membre: 'parametrage',
    modifier_statut_membre: 'parametrage',
    voir_types_pieces: 'parametrage',
    creer_type_piece: 'parametrage',
    modifier_type_piece: 'parametrage',
    activer_type_piece: 'parametrage',
    desactiver_type_piece: 'parametrage',
    supprimer_type_piece: 'parametrage',
    voir_periodicites: 'parametrage',
    creer_periodicite: 'parametrage',
    modifier_periodicite: 'parametrage',
    voir_devises: 'parametrage',
    modifier_devise: 'parametrage',
    voir_cautions: 'cautions',
    creer_caution: 'cautions',
    modifier_caution: 'cautions',
    consulter: 'general',
}

const NAME_RULES = [
    ['membres', /membre/],
    ['cycles', /cycle|tour|beneficiaire/],
    ['penalites', /penalit|sanction/],
    ['moyens_paiement', /moyen_paiement/],
    ['cautions', /caution/],
    ['paiements', /cotisation|paiement/],
    ['utilisateurs', /utilisateur/],
    ['administration', /role|charte|abonnement|journal/],
    ['parametrage', /statut|type_piece|periodicite|devise/],
    ['general', /^(consulter$|consulter_|voir_)/],
]

export function groupKeyForPermission(permission) {
    const name = String(permission?.nom || '')
    const groupe = String(permission?.groupe || '').toLowerCase().trim()

    if (KNOWN_GROUPS.has(groupe)) {
        return groupe
    }
    if (NAME_GROUPS[name]) {
        return NAME_GROUPS[name]
    }

    for (const [key, pattern] of NAME_RULES) {
        if (pattern.test(name)) {
            return key
        }
    }

    return 'autres'
}

export function groupPermissionsList(permissions) {
    const groups = PERMISSION_GROUPS.map(({ key, label }) => ({ key, label, items: [] }))

    for (const permission of permissions || []) {
        const key = groupKeyForPermission(permission)
        const group = groups.find((item) => item.key === key) || groups[groups.length - 1]
        group.items.push(permission)
    }

    return groups.filter((group) => group.items.length > 0)
}

/**
 * Regroupement des permissions *_plateforme par domaine fonctionnel,
 * sur le même principe que les groupes de permissions associatives
 * (création d'utilisateur par le gestionnaire, rôles, droits individuels).
 */
export const PLATFORM_PERMISSION_GROUPS = [
    { key: 'pilotage', label: 'Pilotage & associations' },
    { key: 'consultation', label: 'Consultation plateforme' },
    { key: 'acces_comptes', label: 'Comptes, accès & rôles' },
    { key: 'configuration', label: 'Configuration' },
    { key: 'securite_audit', label: 'Sécurité & audit' },
    { key: 'autres', label: 'Autres permissions plateforme' },
]

const PLATFORM_NAME_GROUPS = {
    administrer_associations_plateforme: 'pilotage',
    gerer_associations_plateforme: 'pilotage',
    gerer_abonnements_plateforme: 'pilotage',
    gerer_souscriptions_plateforme: 'pilotage',
    consulter_statistiques_plateforme: 'consultation',
    consulter_membres_plateforme: 'consultation',
    consulter_cycles_plateforme: 'consultation',
    consulter_cotisations_plateforme: 'consultation',
    consulter_cautions_penalites_plateforme: 'consultation',
    gerer_comptes_plateforme: 'acces_comptes',
    voir_administrateurs_plateforme: 'acces_comptes',
    creer_administrateur_plateforme: 'acces_comptes',
    modifier_administrateur_plateforme: 'acces_comptes',
    activer_desactiver_administrateur_plateforme: 'acces_comptes',
    gerer_permissions_administrateur_plateforme: 'acces_comptes',
    gerer_cles_acces_plateforme: 'acces_comptes',
    gerer_roles_plateforme: 'acces_comptes',
    gerer_moyens_paiement_plateforme: 'configuration',
    gerer_devises_plateforme: 'configuration',
    gerer_types_pieces_plateforme: 'configuration',
    gerer_penalites_config_plateforme: 'configuration',
    gerer_statuts_membres_plateforme: 'configuration',
    gerer_statuts_utilisateurs_plateforme: 'configuration',
    gerer_periodicites_plateforme: 'configuration',
    gerer_parametres_plateforme: 'configuration',
    gerer_configuration_app_plateforme: 'configuration',
    gerer_securite_emails_plateforme: 'configuration',
    consulter_audit_plateforme: 'securite_audit',
    consulter_interventions_plateforme: 'securite_audit',
    consulter_restrictions_securite_plateforme: 'securite_audit',
}

const PLATFORM_NAME_RULES = [
    ['pilotage', /association|abonnement|souscription/],
    ['consultation', /consulter_/],
    ['acces_comptes', /compte|cle|role|utilisateur|administrateur_plateforme/],
    ['securite_audit', /audit|intervention|restriction|securite/],
    ['configuration', /gerer_/],
]

export function platformGroupKeyForPermission(permission) {
    const name = String(permission?.nom || '')
    if (PLATFORM_NAME_GROUPS[name]) {
        return PLATFORM_NAME_GROUPS[name]
    }
    for (const [key, pattern] of PLATFORM_NAME_RULES) {
        if (pattern.test(name)) {
            return key
        }
    }
    return 'autres'
}

export function groupPlatformPermissionsList(permissions) {
    const platformGroups = PLATFORM_PERMISSION_GROUPS
        .filter((g) => g.key !== 'autres')
        .map(({ key, label }) => ({ key: `plateforme_${key}`, label, items: [] }))
    const assocGroups = PERMISSION_GROUPS.map(({ key, label }) => ({ key, label, items: [] }))
    const allGroups = [...platformGroups, ...assocGroups]

    for (const permission of permissions || []) {
        const name = String(permission?.nom || '')
        const isPlatform = name.endsWith('_plateforme') || name.startsWith('plateforme.')

        if (isPlatform) {
            const pKey = platformGroupKeyForPermission(permission)
            const target = platformGroups.find((item) => item.key === `plateforme_${pKey}`)
                || assocGroups[assocGroups.length - 1]
            target.items.push(permission)
        } else {
            const aKey = groupKeyForPermission(permission)
            const target = assocGroups.find((item) => item.key === aKey)
                || assocGroups[assocGroups.length - 1]
            target.items.push(permission)
        }
    }

    return allGroups.filter((group) => group.items.length > 0)
}
