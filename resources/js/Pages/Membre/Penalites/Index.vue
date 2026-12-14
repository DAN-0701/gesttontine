<template>
    <MemberLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Mes Pénalités</h1>
                <p class="text-xs text-gray-500 mt-1">Historique des pénalités et sanctions appliquées à votre encontre.</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Cycle</th>
                                <th class="p-3.5">Tour concerné</th>
                                <th class="p-3.5">Motif / Règle</th>
                                <th class="p-3.5">Montant / Durée</th>
                                <th class="p-3.5">Date</th>
                                <th class="p-3.5">Statut</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="p in penalitesList" :key="p.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-bold text-gray-900">{{ p.cycle ? p.cycle.libelle : '—' }}</td>
                                <td class="p-3.5">Tour n° {{ p.tour ? p.tour.numero : '—' }}</td>
                                <td class="p-3.5">
                                    <p class="font-bold text-gray-900">
                                        {{ p.regle_penalite?.nom || 'Pénalité' }}
                                    </p>
                                    <p class="text-[10px] text-gray-500">
                                        {{ p.regle_penalite?.condition_parametre?.nom || 'Retard de cotisation' }}
                                        <span v-if="p.regle_penalite?.action_parametre"> → {{ p.regle_penalite.action_parametre.nom }}</span>
                                    </p>
                                    <p v-if="p.commentaire_application" class="text-[10px] text-gray-400 mt-0.5">
                                        {{ p.commentaire_application }}
                                    </p>
                                </td>
                                <td class="p-3.5">
                                    <span v-if="p.montant !== null" class="font-black text-red-600">
                                        {{ formatMontant(p.montant) }} {{ p.cycle?.devise_symbole || p.cycle?.devise?.symbole || 'FCFA' }}
                                    </span>
                                    <span v-else class="font-bold text-indigo-600">Sanction non financière</span>
                                    <p v-if="p.date_fin" class="text-[10px] text-gray-500 mt-0.5">
                                        Jusqu'au {{ formatDate(p.date_fin) }}
                                    </p>
                                </td>
                                <td class="p-3.5">{{ formatDate(p.date_application) }}</td>
                                <td class="p-3.5">
                                    <span :class="['px-2 py-0.5 rounded-full text-[10px] font-bold', statutClass(p.statut)]">
                                        {{ statutLabel(p.statut) }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="penalitesList.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucune pénalité enregistrée. Vous êtes parfaitement à jour !
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="penalites.links"
                        :from="penalites.from"
                        :to="penalites.to"
                        :total="penalites.total"
                        :per-page="penalites.per_page"
                        @update:per-page="changePerPage"
                    />
                </div>
            </div>
        </div>
    </MemberLayout>
</template>

<script setup>
import { computed } from 'vue'
import { router } from '@inertiajs/vue3'
import MemberLayout from '@/Layouts/MemberLayout.vue'
import Pagination from '@/Components/Pagination.vue'

const props = defineProps({
    penalites: [Array, Object],
})

const penalitesList = computed(() =>
    Array.isArray(props.penalites) ? props.penalites : (props.penalites?.data || [])
)

function changePerPage(value) {
    router.get('/membre/penalites', { per_page: Number(value) || 10 }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

function formatMontant(v) {
    if (v === null || v === undefined || v === '') return '0'
    return Number(v).toLocaleString('fr-FR')
}

function formatDate(v) {
    if (!v) return '—'
    const date = new Date(v)
    if (Number.isNaN(date.getTime())) return v
    return date.toLocaleDateString('fr-FR')
}

function statutLabel(statut) {
    return {
        due: 'En attente',
        payee: 'Réglée',
        annulee: 'Annulée',
        appliquee: 'Appliquée',
    }[statut] || statut
}

function statutClass(statut) {
    return {
        due: 'bg-red-100 text-red-800',
        payee: 'bg-emerald-100 text-emerald-800',
        annulee: 'bg-gray-100 text-gray-600',
        appliquee: 'bg-indigo-100 text-indigo-800',
    }[statut] || 'bg-gray-100 text-gray-600'
}
</script>
