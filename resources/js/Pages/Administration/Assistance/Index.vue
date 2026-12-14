<template>
    <AppLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Assistance Super Administrateur</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Demandes d'accès reçues, autorisations accordées et interventions sur votre association.
                        Vous restez propriétaire de vos données : aucun accès n'est possible sans votre accord.
                    </p>
                </div>
                <div class="text-xs font-semibold text-gray-600 bg-white border border-gray-200 rounded-lg px-3 py-2">
                    {{ demandesEnAttente }} demande(s) en attente
                </div>
            </div>

            <!-- Demandes reçues -->
            <section class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-gray-900">Demandes reçues</h2>
                    <span class="text-[11px] text-gray-500">{{ demandes.length }} demande(s)</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-[#F5F5F0] text-[10px] uppercase text-gray-600">
                            <tr>
                                <th class="text-left px-4 py-2.5 font-bold">Super Admin</th>
                                <th class="text-left px-4 py-2.5 font-bold">Type</th>
                                <th class="text-left px-4 py-2.5 font-bold">Motif</th>
                                <th class="text-left px-4 py-2.5 font-bold">Statut</th>
                                <th class="text-left px-4 py-2.5 font-bold">Dates</th>
                                <th class="text-right px-4 py-2.5 font-bold">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="d in demandes" :key="d.id" class="hover:bg-gray-50">
                                <td class="px-4 py-3 font-semibold text-gray-900">{{ d.super_admin?.name || '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#E8F0EC] text-[#1B6B4A]">
                                        {{ libelleType(d.type_assistance) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-gray-600 max-w-[260px] truncate" :title="d.motif">{{ d.motif }}</td>
                                <td class="px-4 py-3">
                                    <span :class="badgeStatut(d.statut)" class="px-2 py-0.5 rounded-full text-[10px] font-bold">
                                        {{ labelStatut(d.statut) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-gray-500">
                                    <div>Demandée : {{ formatDate(d.date_demande) }}</div>
                                    <div v-if="d.date_reponse">Réponse : {{ formatDate(d.date_reponse) }}</div>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div v-if="d.statut === 'en_attente'" class="flex items-center justify-end gap-2">
                                        <button
                                            type="button"
                                            @click="ouvrirReponse(d, 'refuser')"
                                            class="px-2.5 py-1 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold text-[10px]"
                                        >
                                            Refuser
                                        </button>
                                        <button
                                            type="button"
                                            @click="ouvrirReponse(d, 'accepter')"
                                            class="px-2.5 py-1 rounded-lg bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-[10px]"
                                        >
                                            Accepter
                                        </button>
                                    </div>
                                    <span v-else class="text-gray-400">—</span>
                                </td>
                            </tr>
                            <tr v-if="!demandes || demandes.length === 0">
                                <td colspan="6" class="px-4 py-8 text-center text-gray-400 italic">Aucune demande reçue.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Autorisations -->
            <section class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-gray-900">Autorisations accordées</h2>
                    <span class="text-[11px] text-gray-500">{{ autorisations.length }} autorisation(s)</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-[#F5F5F0] text-[10px] uppercase text-gray-600">
                            <tr>
                                <th class="text-left px-4 py-2.5 font-bold">Super Admin</th>
                                <th class="text-left px-4 py-2.5 font-bold">Type</th>
                                <th class="text-left px-4 py-2.5 font-bold">Autorisée le</th>
                                <th class="text-left px-4 py-2.5 font-bold">Expire le</th>
                                <th class="text-left px-4 py-2.5 font-bold">Statut</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="a in autorisations" :key="a.id" class="hover:bg-gray-50">
                                <td class="px-4 py-3 font-semibold text-gray-900">{{ a.super_admin?.name || '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#E8F0EC] text-[#1B6B4A]">
                                        {{ libelleType(a.type_assistance) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-gray-600">{{ formatDate(a.date_autorisation) }}</td>
                                <td class="px-4 py-3 text-gray-600">
                                    <div>{{ formatDate(a.date_expiration) }}</div>
                                    <div v-if="a.date_fin_utilisation" class="text-[10px] text-gray-400">
                                        Terminée le {{ formatDate(a.date_fin_utilisation) }}
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span :class="badgeStatut(a.statut)" class="px-2 py-0.5 rounded-full text-[10px] font-bold">
                                        {{ labelStatut(a.statut) }}
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="!autorisations || autorisations.length === 0">
                                <td colspan="5" class="px-4 py-8 text-center text-gray-400 italic">Aucune autorisation accordée.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Interventions -->
            <section class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-gray-900">Historique des interventions</h2>
                    <span class="text-[11px] text-gray-500">{{ interventions.length }} événement(s)</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-[#F5F5F0] text-[10px] uppercase text-gray-600">
                            <tr>
                                <th class="text-left px-4 py-2.5 font-bold">Date</th>
                                <th class="text-left px-4 py-2.5 font-bold">Acteur</th>
                                <th class="text-left px-4 py-2.5 font-bold">Action</th>
                                <th class="text-left px-4 py-2.5 font-bold">Détail</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="log in interventions" :key="log.id" class="hover:bg-gray-50">
                                <td class="px-4 py-3 text-gray-500 whitespace-nowrap">{{ formatDate(log.created_at) }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ log.user?.name || '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-100 text-gray-700">
                                        {{ labelAction(log.action) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-gray-600 max-w-[360px] truncate">{{ detailLog(log) }}</td>
                            </tr>
                            <tr v-if="!interventions || interventions.length === 0">
                                <td colspan="4" class="px-4 py-8 text-center text-gray-400 italic">Aucune intervention enregistrée.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <!-- Modale de réponse -->
        <div
            v-if="reponseModal"
            class="fixed inset-0 z-[60] flex items-center justify-center bg-black/40 px-4"
            @click.self="fermerReponse"
        >
            <div class="w-full max-w-lg bg-white rounded-2xl border border-gray-200 shadow-2xl p-6 space-y-4">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h3 class="text-lg font-black text-gray-900">
                            {{ reponseModal.decision === 'accepter' ? 'Accepter la demande' : 'Refuser la demande' }}
                        </h3>
                        <p class="text-xs text-gray-500 mt-1">
                            Super Administrateur : <strong>{{ reponseModal.demande.super_admin?.name || '—' }}</strong>
                        </p>
                    </div>
                    <button type="button" @click="fermerReponse" class="text-gray-400 hover:text-gray-700 text-xl leading-none">×</button>
                </div>

                <div
                    :class="[
                        'rounded-xl px-4 py-3 text-[11px] leading-relaxed border',
                        reponseModal.decision === 'accepter'
                            ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                            : 'bg-red-50 border-red-200 text-red-900'
                    ]"
                >
                    <template v-if="reponseModal.decision === 'accepter'">
                        Une autorisation temporaire de <strong>{{ libelleType(reponseModal.demande.type_assistance) }}</strong>
                        sera créée et expirera automatiquement. Toutes les actions du Super Administrateur seront journalisées.
                    </template>
                    <template v-else>
                        La demande sera refusée et aucun accès ne sera accordé.
                    </template>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Commentaire facultatif</label>
                    <textarea
                        v-model="commentaire"
                        rows="3"
                        maxlength="1000"
                        class="w-full px-3 py-2 rounded-xl border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        placeholder="Précisez éventuellement votre décision..."
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-1">
                    <button type="button" @click="fermerReponse" class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50">
                        Annuler
                    </button>
                    <button
                        type="button"
                        :disabled="envoi"
                        @click="confirmerReponse"
                        :class="[
                            'px-5 py-2 rounded-xl text-white text-xs font-bold disabled:opacity-50',
                            reponseModal.decision === 'accepter'
                                ? 'bg-[#1B6B4A] hover:bg-[#145338]'
                                : 'bg-red-600 hover:bg-red-700'
                        ]"
                    >
                        {{ envoi ? 'Traitement...' : (reponseModal.decision === 'accepter' ? 'Confirmer l\'acceptation' : 'Confirmer le refus') }}
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

const props = defineProps({
    demandes: Array,
    autorisations: Array,
    interventions: Array,
    types: Object,
})

const reponseModal = ref(null)
const commentaire = ref('')
const envoi = ref(false)

const demandesEnAttente = computed(() => {
    return (props.demandes || []).filter((d) => d.statut === 'en_attente').length
})

function libelleType(type) {
    return props.types?.[type] || (type === 'complete' ? 'Assistance complète' : 'Lecture seule')
}

function labelStatut(statut) {
    const labels = {
        en_attente: 'En attente',
        acceptee: 'Acceptée',
        refusee: 'Refusée',
        annulee: 'Annulée',
        expiree: 'Expirée',
        active: 'Active',
        revoquee: 'Révoquée',
        terminee: 'Terminée',
    }
    return labels[statut] || statut
}

function badgeStatut(statut) {
    switch (statut) {
        case 'acceptee':
        case 'active':
            return 'bg-emerald-100 text-emerald-800'
        case 'refusee':
        case 'revoquee':
            return 'bg-red-100 text-red-800'
        case 'en_attente':
            return 'bg-amber-100 text-amber-800'
        default:
            return 'bg-gray-100 text-gray-700'
    }
}

function labelAction(action) {
    const labels = {
        assistance_demande: 'Demande',
        assistance_acceptation: 'Acceptation',
        assistance_refus: 'Refus',
        assistance_annulation: 'Annulation',
        assistance_entrer: 'Entrée assistance',
        assistance_quitter: 'Sortie assistance',
        assistance_expiration: 'Expiration',
        assistance_revocation: 'Révocation',
        action_assistance: 'Action',
    }
    return labels[action] || action
}

function detailLog(log) {
    const valeurs = log.nouvelles_valeurs || {}
    if (valeurs.route) {
        return `${valeurs.methode || ''} ${valeurs.route}`.trim()
    }
    if (valeurs.demande_assistance_id) {
        return `Demande #${valeurs.demande_assistance_id}`
    }
    if (valeurs.autorisation_assistance_id) {
        return `Autorisation #${valeurs.autorisation_assistance_id}`
    }
    return '—'
}

function formatDate(value) {
    if (!value) return '—'
    try {
        return new Date(value).toLocaleString('fr-FR', {
            day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit',
        })
    } catch {
        return value
    }
}

function ouvrirReponse(demande, decision) {
    reponseModal.value = { demande, decision }
    commentaire.value = ''
}

function fermerReponse() {
    if (envoi.value) return
    reponseModal.value = null
}

function confirmerReponse() {
    if (!reponseModal.value) return

    const { demande, decision } = reponseModal.value

    envoi.value = true
    router.post(`/administration/assistance/${demande.id}/repondre`, {
        decision,
        commentaire: commentaire.value.trim() || null,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            reponseModal.value = null
        },
        onFinish: () => {
            envoi.value = false
        },
    })
}
</script>
