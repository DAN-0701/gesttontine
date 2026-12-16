<template>
    <MemberLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Mes pénalités</h1>
                    <p class="text-xs text-gray-500 mt-1">Historique des pénalités et sanctions appliquées à votre compte.</p>
                </div>
                <span v-if="penalites.total" class="hidden sm:inline-flex px-3 py-1 rounded-full bg-red-50 text-red-700 text-xs font-bold">
                    {{ penalites.total }} pénalité(s)
                </span>
            </div>

            <!-- Recherche & filtres -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-4 space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Rechercher une pénalité</label>
                        <input
                            v-model="form.search"
                            type="text"
                            placeholder="Cycle, tour, règle, statut, montant..."
                            @keyup.enter="applyFilters"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Cycle</label>
                        <select
                            v-model="form.cycle_id"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option value="">Tous les cycles</option>
                            <option v-for="c in cycles" :key="c.id" :value="String(c.id)">{{ c.libelle }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Statut</label>
                        <select
                            v-model="form.statut"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option value="">Tous les statuts</option>
                            <option v-for="s in statuts" :key="s" :value="s">{{ statutLabel(s) }}</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Du</label>
                        <input
                            v-model="form.date_debut"
                            type="date"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Au</label>
                        <input
                            v-model="form.date_fin"
                            type="date"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <div class="sm:col-span-2 flex items-end justify-end gap-2">
                        <button
                            type="button"
                            @click="resetFilters"
                            class="px-4 py-2 border border-gray-300 hover:bg-gray-50 text-gray-700 text-xs font-semibold rounded-lg transition-colors cursor-pointer"
                        >
                            Réinitialiser
                        </button>
                        <button
                            type="button"
                            @click="applyFilters"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-bold shadow-sm transition-colors cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            <span>Rechercher</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Date</th>
                                <th class="p-3.5">Cycle</th>
                                <th class="p-3.5">Tour concerné</th>
                                <th class="p-3.5">Motif / Règle</th>
                                <th class="p-3.5">Montant / Sanction</th>
                                <th class="p-3.5">Statut</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="p in penalitesList" :key="p.id" class="hover:bg-gray-50">
                                <td class="p-3.5">
                                    <div class="font-semibold text-gray-900">{{ formatDate(p.date_application) }}</div>
                                    <div v-if="p.date_paiement" class="text-[10px] text-gray-400">Payée le {{ formatDate(p.date_paiement) }}</div>
                                </td>
                                <td class="p-3.5">
                                    <div class="font-bold text-gray-900">
                                        {{ p.cycle?.libelle || p.cotisation?.tour?.cycle?.libelle || 'Hors cycle' }}
                                    </div>
                                    <div v-if="(p.cycle || p.cotisation?.tour?.cycle)?.periodicite" class="text-[10px] text-gray-400 capitalize">
                                        {{ (p.cycle || p.cotisation?.tour?.cycle).periodicite }}
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <span v-if="p.tour?.numero || p.cotisation?.tour?.numero" class="font-semibold text-gray-800">
                                        Tour n° {{ p.tour?.numero || p.cotisation?.tour?.numero }}
                                    </span>
                                    <span v-else class="text-gray-400">—</span>
                                </td>
                                <td class="p-3.5">
                                    <p class="font-bold text-gray-900">{{ p.regle_penalite?.nom || 'Pénalité' }}</p>
                                    <p class="text-[10px] text-gray-500">
                                        {{ p.regle_penalite?.condition_parametre?.nom || 'Retard de cotisation' }}
                                        <span v-if="p.regle_penalite?.action_parametre"> → {{ p.regle_penalite.action_parametre.nom }}</span>
                                    </p>
                                    <p v-if="p.commentaire_application" class="text-[10px] text-gray-400 mt-0.5">{{ p.commentaire_application }}</p>
                                    <p v-if="p.motif_annulation" class="text-[10px] text-amber-700 mt-0.5">Motif annulation : {{ p.motif_annulation }}</p>
                                </td>
                                <td class="p-3.5">
                                    <span v-if="p.montant !== null && p.montant !== undefined" class="font-black text-red-600">
                                        {{ formatMontant(p.montant) }} {{ p.cycle?.devise_symbole || p.cycle?.devise?.symbole || 'FCFA' }}
                                    </span>
                                    <span v-else class="font-bold text-indigo-600">Sanction non financière</span>
                                    <p v-if="p.date_fin" class="text-[10px] text-gray-500 mt-0.5">Jusqu'au {{ formatDate(p.date_fin) }}</p>
                                </td>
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
                    Aucune pénalité ne correspond à votre recherche.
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
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import MemberLayout from '@/Layouts/MemberLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import { formatDateFr } from '@/utils/date'

const props = defineProps({
    penalites: [Array, Object],
    cycles: { type: Array, default: () => [] },
    statuts: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
})

const penalitesList = computed(() =>
    Array.isArray(props.penalites) ? props.penalites : (props.penalites?.data || [])
)

const perPage = ref(Number(props.penalites?.per_page) || 10)

const form = ref({
    search: props.filters?.search || '',
    cycle_id: props.filters?.cycle_id ? String(props.filters.cycle_id) : '',
    statut: props.filters?.statut || '',
    date_debut: props.filters?.date_debut || '',
    date_fin: props.filters?.date_fin || '',
})

function formatMontant(v) {
    if (v === null || v === undefined || v === '') return '0'
    return Number(v).toLocaleString('fr-FR')
}

function formatDate(v) {
    return formatDateFr(v, '—')
}

function statutLabel(statut) {
    return {
        due: 'En attente',
        payee: 'Réglée',
        annulee: 'Annulée',
        appliquee: 'Appliquée',
        en_retard: 'En retard',
    }[statut] || (statut ? String(statut).replace('_', ' ') : '—')
}

function statutClass(statut) {
    return {
        due: 'bg-red-100 text-red-800',
        payee: 'bg-emerald-100 text-emerald-800',
        annulee: 'bg-gray-100 text-gray-600',
        appliquee: 'bg-indigo-100 text-indigo-800',
        en_retard: 'bg-amber-100 text-amber-800',
    }[statut] || 'bg-gray-100 text-gray-600'
}

function applyFilters(extra = {}) {
    const params = { ...form.value, per_page: perPage.value, ...extra }
    Object.keys(params).forEach((key) => {
        if (params[key] === '' || params[key] === null || params[key] === undefined) delete params[key]
    })
    router.get('/membre/penalites', params, { preserveState: true, preserveScroll: true, replace: true })
}

function resetFilters() {
    form.value = { search: '', cycle_id: '', statut: '', date_debut: '', date_fin: '' }
    applyFilters()
}

function changePerPage(value) {
    perPage.value = Number(value) || 10
    applyFilters()
}
</script>