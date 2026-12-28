<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Cycles Globaux</h1>
                <p class="text-xs text-gray-500 mt-1">Supervision de tous les cycles de tontine sur la plateforme.</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <form @submit.prevent="rechercher" class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par libellé, périodicité ou association..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="associationId" @change="rechercher" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="">Toutes les associations</option>
                        <option v-for="a in associations" :key="a.id" :value="String(a.id)">{{ a.nom }}</option>
                    </select>
                    <select v-model="statut" @change="rechercher" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="">Tous les statuts</option>
                        <option value="actif">Actif</option>
                        <option value="en_attente">En attente</option>
                        <option value="termine">Terminé</option>
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer">
                        Rechercher
                    </button>
                    <button v-if="search || associationId || statut" type="button" @click="reinitialiser" class="px-3 py-2 rounded-xl border border-gray-200 text-xs font-semibold text-gray-600 hover:bg-gray-50 cursor-pointer">
                        Effacer
                    </button>
                </form>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Libellé</th>
                                <th class="p-3.5">Association</th>
                                <th class="p-3.5">Cotisation</th>
                                <th class="p-3.5">Périodicité</th>
                                <th class="p-3.5">Membres</th>
                                <th class="p-3.5">Période</th>
                                <th class="p-3.5">Statut</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="c in cycles.data" :key="c.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-bold text-gray-900">{{ c.libelle }}</td>
                                <td class="p-3.5 font-semibold text-[#1B6B4A]">
                                    {{ c.association ? c.association.nom : '-' }}
                                </td>
                                <td class="p-3.5 font-bold">{{ formatMontant(c.montant_cotisation) }} FCFA</td>
                                <td class="p-3.5 capitalize">{{ c.periodicite }}</td>
                                <td class="p-3.5">{{ c.membres_count }} participants</td>
                                <td class="p-3.5 text-gray-500">{{ formatDateFr(c.date_debut) }} → {{ formatDateFr(c.date_fin) }}</td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                        c.statut === 'actif' ? 'bg-emerald-100 text-emerald-800' :
                                        c.statut === 'termine' ? 'bg-gray-100 text-gray-700' : 'bg-amber-100 text-amber-800'
                                    ]">
                                        {{ c.statut }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="cycles.data.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucun cycle trouvé.
                </div>

                <div class="px-4 pb-4">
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
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { Search } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import { formatDateFr } from '@/utils/date'

const props = defineProps({
    cycles: Object,
    associations: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({ search: '', association_id: '', statut: '' }),
    },
})

const search = ref(props.filters?.search || '')
const associationId = ref(props.filters?.association_id || '')
const statut = ref(props.filters?.statut || '')

function rechercher() {
    router.get('/super-admin/cycles', {
        search: search.value || undefined,
        association_id: associationId.value || undefined,
        statut: statut.value || undefined,
        per_page: props.cycles?.per_page || 10,
    }, { preserveState: true, preserveScroll: true, replace: true })
}

function reinitialiser() {
    search.value = ''
    associationId.value = ''
    statut.value = ''
    rechercher()
}

function changePerPage(value) {
    router.get('/super-admin/cycles', {
        search: search.value || undefined,
        association_id: associationId.value || undefined,
        statut: statut.value || undefined,
        per_page: Number(value) || 10,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

function formatMontant(v) {
    if (!v) return '0'
    return Number(v).toLocaleString('fr-FR')
}
</script>
