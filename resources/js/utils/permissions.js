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
