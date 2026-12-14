<template>
    <MemberLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Mes Cycles de Tontine</h1>
                <p class="text-xs text-gray-500 mt-1">Recherchez, filtrez et consultez tous les cycles auxquels vous participez.</p>
            </div>

            <!-- Barre de recherche, filtres par statut & tri -->
            <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-2xs grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                <div class="md:col-span-5">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Rechercher</label>
                    <input
                        v-model="search"
                        @input="applyFilters"
                        type="text"
                        placeholder="Nom du cycle, périodicité, bénéficiaire..."
                        class="w-full px-3.5 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    />
                </div>

                <div class="md:col-span-3">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Statut</label>
                    <select
                        v-model="statut"
                        @change="applyFilters"
                        class="w-full px-3 py-2 rounded-xl border border-gray-300 bg-white text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    >
                        <option value="tous">Tous</option>
                        <option value="brouillon">Brouillon</option>
                        <option value="en_attente">En attente</option>
                        <option value="actif">Actif</option>
                        <option value="termine">Terminé</option>
                        <option value="suspendu">Suspendu</option>
                    </select>
                </div>

                <div class="md:col-span-4">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Trier par</label>
                    <select
                        v-model="sort"
                        @change="applyFilters"
                        class="w-full px-3 py-2 rounded-xl border border-gray-300 bg-white text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    >
                        <option value="id_desc">Date de création (plus récent)</option>
                        <option value="date_debut_desc">Date de début (récent → ancien)</option>
                        <option value="date_debut_asc">Date de début (ancien → récent)</option>
                        <option value="date_fin_asc">Date de fin (proche → lointaine)</option>
                        <option value="date_fin_desc">Date de fin (lointaine → proche)</option>
                        <option value="statut">Statut</option>
                    </select>
                </div>
            </div>

            <!-- Cartes des cycles -->
            <div class="grid md:grid-cols-2 gap-6">
                <div
                    v-for="cycle in cyclesList"
                    :key="cycle.id"
                    class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs hover:border-[#1B6B4A]/50 transition-all flex flex-col justify-between space-y-4"
                >
                    <div class="space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="text-lg font-bold text-gray-900">{{ cycle.libelle }}</h3>
                                <p class="text-xs text-gray-500 mt-0.5">
                                    {{ cycle.membres_count }} membre(s) · Périodicité : <span class="capitalize font-semibold">{{ cycle.periodicite }}</span>
                                </p>
                            </div>
                            <span :class="[
                                'px-2.5 py-1 rounded-full text-xs font-bold capitalize shrink-0',
                                cycle.statut === 'actif' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' :
                                cycle.statut === 'brouillon' ? 'bg-amber-50 text-amber-700 border border-amber-200' :
                                'bg-gray-100 text-gray-600'
                            ]">
                                {{ cycle.statut }}
                            </span>
                        </div>

                        <div class="grid grid-cols-2 gap-3 text-xs">
                            <div class="p-3 rounded-xl bg-[#F5F5F0]">
                                <span class="text-gray-500">Cotisation / Tour</span>
                                <p class="font-bold text-gray-900 text-sm mt-0.5">{{ formatMontant(cycle.montant_cotisation) }} {{ cycle.devise_symbole || 'FCFA' }}</p>
                            </div>
                            <div class="p-3 rounded-xl bg-[#F5F5F0]">
                                <span class="text-gray-500">Caution obligatoire</span>
                                <p class="font-bold text-amber-700 text-sm mt-0.5">{{ formatMontant(cycle.montant_caution) }} {{ cycle.devise_symbole || 'FCFA' }}</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs text-gray-600 pt-2 border-t border-gray-100">
                            <div>
                                <span class="text-gray-400">Début :</span>
                                <span class="font-semibold text-gray-800 ml-1">{{ formatDateFr(cycle.date_debut) }}</span>
                            </div>
                            <div>
                                <span class="text-gray-400">Fin calculée :</span>
                                <span class="font-semibold text-gray-800 ml-1">{{ formatDateFr(cycle.date_fin) }}</span>
                            </div>
                            <div>
                                <span class="text-gray-400">Prochain tour :</span>
                                <span class="font-semibold text-gray-800 ml-1">
                                    {{ cycle.prochain_tour ? `Tour n° ${cycle.prochain_tour}` : '—' }}
                                </span>
                            </div>
                            <div>
                                <span class="text-gray-400">Bénéficiaire courant :</span>
                                <span class="font-semibold text-[#1B6B4A] ml-1">
                                    {{ cycle.beneficiaire_courant || '—' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-gray-100 flex items-center justify-end">
                        <Link
                            :href="`/membre/cycles/${cycle.id}`"
                            class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold transition-all"
                        >
                            Consulter le tableau & Payer
                        </Link>
                    </div>
                </div>
            </div>

            <div v-if="cyclesList.length === 0" class="bg-white rounded-2xl border border-gray-200 p-12 text-center text-gray-400 text-sm">
                Aucun cycle trouvé pour ces critères.
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs px-4 pb-4">
                <Pagination
                    :links="cycles.links"
                    :from="cycles.from"
                    :to="cycles.to"
                    :total="cycles.total"
                    :per-page="cycles.per_page"
                    @update:per-page="changePerPage"
                />
            </div>
        </div>
    </MemberLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import MemberLayout from '@/Layouts/MemberLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import { formatDateFr } from '@/utils/date'

const props = defineProps({
    cycles: [Array, Object],
    filters: Object,
})

const cyclesList = computed(() =>
    Array.isArray(props.cycles) ? props.cycles : (props.cycles?.data || [])
)

const search = ref(props.filters?.search || '')
const statut = ref(props.filters?.statut || 'tous')
const sort   = ref(props.filters?.sort || 'id_desc')

let searchTimeout = null
function applyFilters() {
    clearTimeout(searchTimeout)
    searchTimeout = setTimeout(() => {
        router.get('/membre/cycles', {
            search: search.value,
            statut: statut.value,
            sort: sort.value,
        }, { preserveState: true, replace: true })
    }, 200)
}

function changePerPage(value) {
    router.get('/membre/cycles', {
        search: search.value,
        statut: statut.value,
        sort: sort.value,
        per_page: Number(value) || 10,
    }, { preserveState: true, preserveScroll: true, replace: true })
}

function formatMontant(v) {
    if (!v) return '0'
    return Number(v).toLocaleString('fr-FR')
}
</script>
