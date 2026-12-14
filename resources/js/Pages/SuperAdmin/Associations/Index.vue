<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Gestion des Associations</h1>
                    <p class="text-xs text-gray-500 mt-1">Consultez, approuvez, suspendez ou réactivez les tontines locataires.</p>
                </div>
            </div>

            <!-- Filters -->
            <div class="bg-white p-4 rounded-2xl border border-gray-200 flex flex-wrap gap-4 items-center justify-between">
                <input
                    v-model="search"
                    @input="applyFilters"
                    type="text"
                    placeholder="Rechercher par nom ou adresse..."
                    class="px-4 py-2 border border-gray-200 rounded-xl text-xs w-72 focus:ring-2 focus:ring-gray-900"
                />

                <div class="flex items-center gap-2">
                    <span class="text-xs font-semibold text-gray-500">Statut :</span>
                    <select v-model="statut" @change="applyFilters" class="px-3 py-1.5 border border-gray-200 rounded-xl text-xs bg-white font-medium">
                        <option value="">Tous les statuts</option>
                        <option value="en_activite">En activité</option>
                        <option value="en_attente">En attente</option>
                        <option value="suspendue">Suspendue</option>
                    </select>
                </div>
            </div>

            <!-- Table -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Association</th>
                                <th class="p-3.5">Adresse</th>
                                <th class="p-3.5">Moyen paiement</th>
                                <th class="p-3.5">Participants</th>
                                <th class="p-3.5">Cycles</th>
                                <th class="p-3.5">Statut</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="a in associations.data" :key="a.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-bold text-gray-900">{{ a.nom }}</td>
                                <td class="p-3.5">{{ a.adresse || '-' }}</td>
                                <td class="p-3.5">{{ a.moyen_paiement || '-' }}</td>
                                <td class="p-3.5">{{ a.members_count }} membres</td>
                                <td class="p-3.5">{{ a.cycles_count }} cycles</td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2.5 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                        a.statut === 'en_activite' ? 'bg-emerald-100 text-emerald-800' :
                                        a.statut === 'suspendue' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800'
                                    ]">
                                        {{ a.statut }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-right space-y-2">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        <template v-if="Number(a.id) === Number(assistanceAssociationId)">
                                            <span class="px-2.5 py-1 rounded-lg font-bold text-[10px] bg-amber-100 text-amber-800 border border-amber-300">
                                                Assistance en cours
                                            </span>
                                        </template>
                                        <template v-else-if="assistanceInfo(a).autorisation_id">
                                            <button
                                                type="button"
                                                @click="entrerAssistance(a)"
                                                class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px]"
                                            >
                                                Entrer en mode assistance
                                            </button>
                                            <span class="text-[10px] text-gray-500 font-semibold">
                                                {{ assistanceInfo(a).type_libelle }}
                                                <span v-if="assistanceInfo(a).expires_at">· jusqu'au {{ formatDate(assistanceInfo(a).expires_at) }}</span>
                                            </span>
                                        </template>
                                        <template v-else-if="assistanceInfo(a).demande_en_attente_id">
                                            <span class="px-2.5 py-1 rounded-lg font-bold text-[10px] bg-amber-50 text-amber-800 border border-amber-200">
                                                Demande en attente
                                            </span>
                                            <button
                                                type="button"
                                                @click="annulerDemande(a)"
                                                class="px-2.5 py-1 rounded-lg bg-white hover:bg-gray-50 text-gray-700 border border-gray-300 font-bold text-[10px]"
                                            >
                                                Annuler
                                            </button>
                                        </template>
                                        <button
                                            v-else
                                            type="button"
                                            @click="ouvrirDemande(a)"
                                            class="px-2.5 py-1 rounded-lg bg-amber-500 hover:bg-amber-600 text-white font-bold text-[10px]"
                                        >
                                            Assistance
                                        </button>
                                    </div>
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        <button
                                            v-if="a.statut !== 'en_activite'"
                                            type="button"
                                            @click="changerStatut(a, 'en_activite')"
                                            class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px]"
                                        >
                                            {{ a.statut === 'suspendue' ? 'Réactiver' : 'Approuver' }}
                                        </button>
                                        <button
                                            v-if="a.statut === 'en_activite'"
                                            type="button"
                                            @click="changerStatut(a, 'suspendue')"
                                            class="px-2.5 py-1 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold text-[10px]"
                                        >
                                            Suspendre
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="associations.data.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucune association trouvée.
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="associations.links"
                        :from="associations.from"
                        :to="associations.to"
                        :total="associations.total"
                        :per-page="associations.per_page"
                        @update:per-page="changePerPage"
                    />
                </div>
            </div>

            <!-- Modale de demande d'assistance -->
            <div
                v-if="demandeModal"
                class="fixed inset-0 z-[60] flex items-center justify-center bg-black/40 px-4"
                @click.self="fermerDemande"
            >
                <div class="w-full max-w-lg bg-white rounded-2xl border border-gray-200 shadow-2xl p-6 space-y-4">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h3 class="text-lg font-black text-gray-900">Demander une assistance</h3>
                            <p class="text-xs text-gray-500 mt-1">
                                Association : <strong>{{ demandeModal.nom }}</strong>
                            </p>
                        </div>
                        <button type="button" @click="fermerDemande" class="text-gray-400 hover:text-gray-700 text-xl leading-none">×</button>
                    </div>

                    <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-[11px] text-amber-800 leading-relaxed">
                        Aucun accès ne sera ouvert immédiatement. L'administrateur principal recevra un email
                        et devra accepter la demande. Une autorisation temporaire sera ensuite créée.
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Motif de la demande *</label>
                        <textarea
                            v-model="motifDemande"
                            rows="4"
                            maxlength="1000"
                            placeholder="Expliquez pourquoi vous avez besoin d'accéder à cette association..."
                            class="w-full px-3 py-2 rounded-xl border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        ></textarea>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Type d'assistance *</label>
                        <select
                            v-model="typeDemande"
                            class="w-full px-3 py-2 rounded-xl border border-gray-300 text-xs text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option value="lecture_seule">Lecture seule (consultation uniquement)</option>
                            <option value="complete">Assistance complète (mêmes droits qu'un admin)</option>
                        </select>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" @click="fermerDemande" class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50">
                            Annuler
                        </button>
                        <button
                            type="button"
                            :disabled="!motifDemande.trim() || envoiDemande"
                            @click="envoyerDemande"
                            class="px-5 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            {{ envoiDemande ? 'Envoi...' : 'Envoyer la demande' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import Pagination from '@/Components/Pagination.vue'

const props = defineProps({
    associations: Object,
    filters: Object,
    assistanceAssociationId: {
        type: Number,
        default: null,
    },
    assistanceParAssociation: {
        type: Object,
        default: () => ({}),
    },
})

const search = ref(props.filters?.search || '')
const statut = ref(props.filters?.statut || '')

function applyFilters() {
    router.get('/super-admin/associations', {
        search: search.value,
        statut: statut.value,
    }, { preserveState: true, replace: true })
}

function changePerPage(value) {
    router.get('/super-admin/associations', {
        search: search.value,
        statut: statut.value,
        per_page: Number(value) || 10,
    }, { preserveState: true, replace: true })
}

const demandeModal = ref(null)
const motifDemande = ref('')
const typeDemande = ref('lecture_seule')
const envoiDemande = ref(false)

function assistanceInfo(association) {
    return props.assistanceParAssociation?.[association.id] || {}
}

function formatDate(value) {
    if (!value) return ''
    try {
        return new Date(value).toLocaleString('fr-FR', {
            day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit',
        })
    } catch {
        return value
    }
}

function ouvrirDemande(association) {
    demandeModal.value = association
    motifDemande.value = ''
    typeDemande.value = 'lecture_seule'
}

function fermerDemande() {
    if (envoiDemande.value) return
    demandeModal.value = null
}

function envoyerDemande() {
    if (!demandeModal.value || !motifDemande.value.trim()) return

    envoiDemande.value = true
    router.post(`/super-admin/assistance/${demandeModal.value.id}/demander`, {
        motif: motifDemande.value.trim(),
        type_assistance: typeDemande.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            demandeModal.value = null
        },
        onFinish: () => {
            envoiDemande.value = false
        },
    })
}

function entrerAssistance(association) {
    const info = assistanceInfo(association)
    if (!info.autorisation_id) return

    router.post(`/super-admin/assistance/autorisations/${info.autorisation_id}/entrer`)
}

function annulerDemande(association) {
    const info = assistanceInfo(association)
    if (!info.demande_en_attente_id) return

    if (confirm(`Annuler la demande d'assistance en attente pour ${association.nom} ?`)) {
        router.post(`/super-admin/assistance/demandes/${info.demande_en_attente_id}/annuler`)
    }
}

function changerStatut(association, nouveauStatut) {
    if (confirm(`Confirmer le passage au statut "${nouveauStatut}" pour ${association.nom} ?`)) {
        router.post(`/super-admin/associations/${association.id}/statut`, {
            statut: nouveauStatut,
        })
    }
}
</script>
