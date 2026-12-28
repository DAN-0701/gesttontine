<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Paiements & Transactions Globaux</h1>
                <p class="text-xs text-gray-500 mt-1">Centralisation de tous les flux financiers de la plateforme.</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <form @submit.prevent="rechercher" class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par association, cycle ou type de paiement..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="associationId" @change="rechercher" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="">Toutes les associations</option>
                        <option v-for="a in associations" :key="a.id" :value="String(a.id)">{{ a.nom }}</option>
                    </select>
                    <select v-model="statut" @change="rechercher" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="">Tous les statuts</option>
                        <option value="valide">Validé</option>
                        <option value="annule">Annulé</option>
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
                                <th class="p-3.5">Date</th>
                                <th class="p-3.5">Association</th>
                                <th class="p-3.5">Cycle</th>
                                <th class="p-3.5">Montant</th>
                                <th class="p-3.5">Type de paiement</th>
                                <th class="p-3.5">Statut</th>
                                <th class="p-3.5 text-right">Reçu</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="p in paiements.data" :key="p.id" class="hover:bg-gray-50">
                                <td class="p-3.5 text-gray-600">{{ formatDateTimeFr(p.date_paiement) }}</td>
                                <td class="p-3.5 font-bold text-gray-900">
                                    {{ p.association ? p.association.nom : '-' }}
                                </td>
                                <td class="p-3.5">{{ p.cotisation?.tour?.cycle?.libelle || '-' }}</td>
                                <td class="p-3.5 font-black text-emerald-700">{{ formatMontant(p.montant) }} FCFA</td>
                                <td class="p-3.5">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-100 text-gray-700">
                                        {{ p.type_paiement || 'Normal' }}
                                    </span>
                                </td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                        p.annule ? 'bg-red-100 text-red-800' : 'bg-emerald-100 text-emerald-800'
                                    ]">
                                        {{ p.annule ? 'Annulé' : 'Validé' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-right">
                                    <button
                                        type="button"
                                        @click="ouvrirRecu(p)"
                                        class="px-2.5 py-1 rounded-lg border border-gray-200 hover:bg-gray-50 text-[11px] font-bold text-gray-700"
                                    >
                                        Reçu
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="paiements.data.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucun paiement trouvé.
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
    </SuperAdminLayout>
</template>

<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { Search } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import { formatDateTimeFr } from '@/utils/date'

const props = defineProps({
    paiements: Object,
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
    router.get('/super-admin/paiements', {
        search: search.value || undefined,
        association_id: associationId.value || undefined,
        statut: statut.value || undefined,
        per_page: props.paiements?.per_page || 10,
    }, { preserveState: true, preserveScroll: true, replace: true })
}

function reinitialiser() {
    search.value = ''
    associationId.value = ''
    statut.value = ''
    rechercher()
}

function ouvrirRecu(p) {
    window.open(`/paiements/${p.id}/recu?print=1`, '_blank')
}

function changePerPage(value) {
    router.get('/super-admin/paiements', {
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
