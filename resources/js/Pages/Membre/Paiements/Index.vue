<template>
    <MemberLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Historique de mes Paiements</h1>
                    <p class="text-xs text-gray-500 mt-1">Tous les versements et cotisations effectués dans vos cycles.</p>
                </div>
                <span v-if="paiements.total" class="hidden sm:inline-flex px-3 py-1 rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold">
                    {{ paiements.total }} paiement(s)
                </span>
            </div>

            <!-- Recherche & filtres -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-4 space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Rechercher un paiement</label>
                        <input
                            v-model="filters.search"
                            type="text"
                            placeholder="Cycle, tour, référence, moyen, montant..."
                            @keyup.enter="applyFilters"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Cycle</label>
                        <select
                            v-model="filters.cycle_id"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option value="">Tous les cycles</option>
                            <option v-for="c in cycles" :key="c.id" :value="c.id">{{ c.libelle }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Type de paiement</label>
                        <select
                            v-model="filters.type_paiement"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option value="">Tous les types</option>
                            <option value="normal">Normal</option>
                            <option value="anticipe_partiel">Anticipé partiel</option>
                            <option value="anticipe_total">Anticipé total</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Du</label>
                        <input
                            v-model="filters.date_debut"
                            type="date"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Au</label>
                        <input
                            v-model="filters.date_fin"
                            type="date"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Montant min.</label>
                        <input
                            v-model="filters.montant_min"
                            type="number"
                            min="0"
                            placeholder="0"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Montant max.</label>
                        <input
                            v-model="filters.montant_max"
                            type="number"
                            min="0"
                            placeholder="Illimité"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 pt-1">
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

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Date</th>
                                <th class="p-3.5">Cycle</th>
                                <th class="p-3.5">Tour réglé</th>
                                <th class="p-3.5">Montant</th>
                                <th class="p-3.5">Type de paiement</th>
                                <th class="p-3.5 text-right">Justificatif</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="p in paiementsList" :key="p.id" class="hover:bg-gray-50">
                                <td class="p-3.5">
                                    <div>{{ formatDateFr(p.date_paiement, '—') }}</div>
                                    <div v-if="p.reference" class="text-[10px] text-gray-400">Réf. {{ p.reference }}</div>
                                </td>
                                <td class="p-3.5">
                                    <div class="font-bold text-gray-900">{{ p.cotisation?.tour?.cycle?.libelle || '-' }}</div>
                                    <div v-if="p.cotisation?.tour?.cycle?.periodicite" class="text-[10px] text-gray-400 capitalize">
                                        {{ p.cotisation.tour.cycle.periodicite }}
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <div>Tour n° {{ p.cotisation?.tour?.numero || '-' }}</div>
                                    <div v-if="p.cotisation?.tour?.date_prevue" class="text-[10px] text-gray-400">
                                        Prévu le {{ formatDateFr(p.cotisation.tour.date_prevue, '') }}
                                    </div>
                                </td>
                                <td class="p-3.5 font-black text-emerald-700">
                                    {{ formatMontant(p.montant) }}
                                    {{ p.cotisation?.tour?.cycle?.devise_symbole || p.cotisation?.tour?.cycle?.devise?.symbole || 'FCFA' }}
                                </td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        p.type_paiement === 'anticipe_total' ? 'bg-purple-100 text-purple-800' :
                                        p.type_paiement === 'anticipe_partiel' ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-700'
                                    ]">
                                        {{ typeLabel(p.type_paiement) }}
                                    </span>
                                    <div v-if="p.moyen_paiement?.nom_paiement || p.mode" class="text-[10px] text-gray-400 mt-1">
                                        {{ p.moyen_paiement?.nom_paiement || p.mode }}
                                    </div>
                                </td>
                                <td class="p-3.5 text-right">
                                    <button
                                        type="button"
                                        @click="imprimerRecu(p)"
                                        class="px-3 py-1.5 rounded-lg border border-gray-200 hover:bg-gray-50 text-[11px] font-bold text-gray-700"
                                    >
                                        Imprimer reçu
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="paiementsList.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucun paiement ne correspond à votre recherche.
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="paiements.links"
                        :from="paiements.from"
                        :to="paiements.to"
                        :total="paiements.total"
                        :per-page="paiements.per_page"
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
    paiements: [Array, Object],
    cycles: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
})

const paiementsList = computed(() =>
    Array.isArray(props.paiements) ? props.paiements : (props.paiements?.data || [])
)

const perPage = ref(Number(props.paiements?.per_page) || 10)

const filters = ref({
    search: props.filters?.search || '',
    cycle_id: props.filters?.cycle_id || '',
    date_debut: props.filters?.date_debut || '',
    date_fin: props.filters?.date_fin || '',
    montant_min: props.filters?.montant_min ?? '',
    montant_max: props.filters?.montant_max ?? '',
    type_paiement: props.filters?.type_paiement || '',
})

const TYPE_LABELS = {
    normal: 'Normal',
    anticipe_partiel: 'Anticipé partiel',
    anticipe_total: 'Anticipé total',
}

function typeLabel(value) {
    return TYPE_LABELS[value] || value || 'Normal'
}

function formatMontant(v) {
    if (!v) return '0'
    return Number(v).toLocaleString('fr-FR')
}

function applyFilters(extra = {}) {
    const params = {
        ...filters.value,
        per_page: perPage.value,
        ...extra,
    }

    Object.keys(params).forEach((key) => {
        if (params[key] === '' || params[key] === null || params[key] === undefined) {
            delete params[key]
        }
    })

    router.get('/membre/paiements', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

function resetFilters() {
    filters.value = {
        search: '',
        cycle_id: '',
        date_debut: '',
        date_fin: '',
        montant_min: '',
        montant_max: '',
        type_paiement: '',
    }

    applyFilters()
}

function imprimerRecu(p) {
    window.open(`/membre/paiements/${p.id}/recu?print=1`, '_blank')
}

function changePerPage(value) {
    perPage.value = Number(value) || 10
    applyFilters()
}
</script>
