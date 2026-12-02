<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Paiements & Transactions Globaux</h1>
                <p class="text-xs text-gray-500 mt-1">Centralisation de tous les flux financiers de la plateforme.</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">ID</th>
                                <th class="p-3.5">Date</th>
                                <th class="p-3.5">Association</th>
                                <th class="p-3.5">Cycle</th>
                                <th class="p-3.5">Montant</th>
                                <th class="p-3.5">Type de paiement</th>
                                <th class="p-3.5">Statut</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="p in paiements.data" :key="p.id" class="hover:bg-gray-50">
                                <td class="p-3.5 text-gray-400 font-mono">#{{ p.id }}</td>
                                <td class="p-3.5 text-gray-600">{{ p.date_paiement }}</td>
                                <td class="p-3.5 font-bold text-gray-900">
                                    {{ p.association ? p.association.nom : '-' }}
                                </td>
                                <td class="p-3.5">{{ p.cycle ? p.cycle.libelle : '-' }}</td>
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
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="paiements.data.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucun paiement trouvé.
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'

defineProps({
    paiements: Object,
})

function formatMontant(v) {
    if (!v) return '0'
    return Number(v).toLocaleString('fr-FR')
}
</script>
