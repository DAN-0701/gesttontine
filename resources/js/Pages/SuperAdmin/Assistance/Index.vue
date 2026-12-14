<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Assistance aux associations</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Demandes d'accès, autorisations temporaires et interventions. Aucun accès n'est ouvert sans
                        acceptation de l'association.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-gray-600 bg-white border border-gray-200 rounded-lg px-3 py-2">
                    <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">
                        {{ demandesEnAttente }} en attente
                    </span>
                    <span>·</span>
                    <span>Durée par défaut : {{ dureeHeures }} h</span>
                    <template v-if="assistanceVisible">
                        <span>·</span>
                        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">
                            Mode assistance : {{ assistance.association_nom || 'association' }}
                        </span>
                        <button
                            type="button"
                            @click="quitterAssistance"
                            class="px-2.5 py-1 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold"
                        >
                            Quitter le mode assistance
                        </button>
                    </template>
                </div>
            </div>

            <!-- Demandes -->
            <section class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-gray-900">Demandes d'assistance</h2>
                    <span class="text-[11px] text-gray-500">{{ demandes.total || 0 }} demande(s)</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-[#F5F5F0] text-[10px] uppercase text-gray-600">
                            <tr>
                                <th class="text-left px-4 py-2.5 font-bold">Association</th>
                                <th class="text-left px-4 py-2.5 font-bold">Super Admin</th>
                                <th class="text-left px-4 py-2.5 font-bold">Type</th>
                                <th class="text-left px-4 py-2.5 font-bold">Motif</th>
                                <th class="text-left px-4 py-2.5 font-bold">Statut</th>
                                <th class="text-left px-4 py-2.5 font-bold">Dates</th>
                                <th class="text-right px-4 py-2.5 font-bold">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="d in demandes.data" :key="d.id" class="hover:bg-gray-50">
                                <td class="px-4 py-3 font-semibold text-gray-900">{{ d.association?.nom || '—' }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ d.super_admin?.name || '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#E8F0EC] text-[#1B6B4A]">
                                        {{ libelleType(d.type_assistance) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-gray-600 max-w-[240px] truncate" :title="d.motif">{{ d.motif }}</td>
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
                                    <button
                                        v-if="d.statut === 'en_attente'"
                                        type="button"
                                        @click="annuler(d)"
                                        class="px-2.5 py-1 rounded-lg bg-white hover:bg-gray-50 text-gray-700 border border-gray-300 font-bold text-[10px]"
                                    >
                                        Annuler
                                    </button>
                                    <span v-else class="text-gray-400">—</span>
                                </td>
                            </tr>
                            <tr v-if="!demandes.data || demandes.data.length === 0">
                                <td colspan="7" class="px-4 py-8 text-center text-gray-400 italic">Aucune demande.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="demandes.links"
                        :from="demandes.from"
                        :to="demandes.to"
                        :total="demandes.total"
                        :per-page="demandes.per_page"
                    />
                </div>
            </section>

            <!-- Autorisations -->
            <section class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-gray-900">Autorisations accordées</h2>
                    <span class="text-[11px] text-gray-500">{{ autorisations.total || 0 }} autorisation(s)</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-[#F5F5F0] text-[10px] uppercase text-gray-600">
                            <tr>
                                <th class="text-left px-4 py-2.5 font-bold">Association</th>
                                <th class="text-left px-4 py-2.5 font-bold">Type</th>
                                <th class="text-left px-4 py-2.5 font-bold">Autorisée le</th>
                                <th class="text-left px-4 py-2.5 font-bold">Expire le</th>
                                <th class="text-left px-4 py-2.5 font-bold">Statut</th>
                                <th class="text-right px-4 py-2.5 font-bold">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="a in autorisations.data" :key="a.id" class="hover:bg-gray-50">
                                <td class="px-4 py-3 font-semibold text-gray-900">{{ a.association?.nom || '—' }}</td>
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
                                <td class="px-4 py-3 text-right">
                                    <button
                                        v-if="estEntrable(a)"
                                        type="button"
                                        @click="entrer(a)"
                                        class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px]"
                                    >
                                        Entrer en mode assistance
                                    </button>
                                    <span v-else class="text-gray-400">—</span>
                                </td>
                            </tr>
                            <tr v-if="!autorisations.data || autorisations.data.length === 0">
                                <td colspan="6" class="px-4 py-8 text-center text-gray-400 italic">Aucune autorisation.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="autorisations.links"
                        :from="autorisations.from"
                        :to="autorisations.to"
                        :total="autorisations.total"
                        :per-page="autorisations.per_page"
                    />
                </div>
            </section>

            <!-- Interventions -->
            <section class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-gray-900">Dernières interventions</h2>
                    <span class="text-[11px] text-gray-500">{{ interventions.length }} événement(s)</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-[#F5F5F0] text-[10px] uppercase text-gray-600">
                            <tr>
                                <th class="text-left px-4 py-2.5 font-bold">Date</th>
                                <th class="text-left px-4 py-2.5 font-bold">Association</th>
                                <th class="text-left px-4 py-2.5 font-bold">Acteur</th>
                                <th class="text-left px-4 py-2.5 font-bold">Action</th>
                                <th class="text-left px-4 py-2.5 font-bold">Détail</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="log in interventions" :key="log.id" class="hover:bg-gray-50">
                                <td class="px-4 py-3 text-gray-500 whitespace-nowrap">{{ formatDate(log.created_at) }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ log.association?.nom || '—' }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ log.user?.name || '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-100 text-gray-700">
                                        {{ labelAction(log.action) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-gray-600 max-w-[320px] truncate">
                                    {{ detailLog(log) }}
                                </td>
                            </tr>
                            <tr v-if="!interventions || interventions.length === 0">
                                <td colspan="5" class="px-4 py-8 text-center text-gray-400 italic">Aucune intervention enregistrée.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { computed } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import Pagination from '@/Components/Pagination.vue'

defineProps({
    demandes: Object,
    autorisations: Object,
    interventions: Array,
    demandesEnAttente: Number,
    dureeHeures: Number,
})

const page = usePage()
const assistance = computed(() => page.props.assistance || {})
const assistanceVisible = computed(() => !!assistance.value.active || !!assistance.value.context_actif)

function quitterAssistance() {
    if (!confirm("Quitter le mode assistance ? Vous reviendrez à la plateforme et devrez faire une nouvelle demande d'assistance pour revenir sur cette association.")) {
        return
    }

    router.post('/super-admin/assistance/quitter')
}

function libelleType(type) {
    return type === 'complete' ? 'Assistance complète' : 'Lecture seule'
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

function estEntrable(autorisation) {
    return autorisation?.statut === 'active'
        && autorisation?.date_expiration
        && new Date(autorisation.date_expiration).getTime() > Date.now()
}

function entrer(autorisation) {
    if (confirm(`Entrer en mode assistance sur ${autorisation.association?.nom || 'cette association'} ?`)) {
        router.post(`/super-admin/assistance/autorisations/${autorisation.id}/entrer`)
    }
}

function annuler(demande) {
    if (confirm(`Annuler la demande d'assistance pour ${demande.association?.nom || 'cette association'} ?`)) {
        router.post(`/super-admin/assistance/demandes/${demande.id}/annuler`)
    }
}
</script>
