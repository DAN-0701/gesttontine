<template>
    <MemberLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Historique de mes Paiements</h1>
                    <p class="text-xs text-gray-500 mt-1">Tous les versements et cotisations effectués dans vos cycles.</p>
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
                                <td class="p-3.5">{{ formatDateFr(p.date_paiement, '—') }}</td>
                                <td class="p-3.5 font-bold text-gray-900">{{ p.cycle ? p.cycle.libelle : '-' }}</td>
                                <td class="p-3.5">Tour n° {{ p.tour ? p.tour.numero : '-' }}</td>
                                <td class="p-3.5 font-black text-emerald-700">{{ formatMontant(p.montant) }} FCFA</td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        p.type_paiement === 'anticipe_total' ? 'bg-purple-100 text-purple-800' :
                                        p.type_paiement === 'anticipe_partiel' ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-700'
                                    ]">
                                        {{ p.type_paiement || 'Normal' }}
                                    </span>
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
                    Aucun paiement enregistré pour l'instant.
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
import { computed } from 'vue'
import { router } from '@inertiajs/vue3'
import MemberLayout from '@/Layouts/MemberLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import { formatDateFr } from '@/utils/date'

const props = defineProps({
    paiements: [Array, Object],
})

const paiementsList = computed(() =>
    Array.isArray(props.paiements) ? props.paiements : (props.paiements?.data || [])
)

function formatMontant(v) {
    if (!v) return '0'
    return Number(v).toLocaleString('fr-FR')
}

function imprimerRecu(p) {
    window.open(`/membre/paiements/${p.id}/recu?print=1`, '_blank')
}

function changePerPage(value) {
    router.get('/membre/paiements', { per_page: Number(value) || 10 }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}
</script>
