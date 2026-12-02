<template>
    <MemberLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Mes Pénalités</h1>
                <p class="text-xs text-gray-500 mt-1">Historique des pénalités appliquées en cas de retard sur vos cotisations.</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Cycle</th>
                                <th class="p-3.5">Tour concerné</th>
                                <th class="p-3.5">Motif / Règle</th>
                                <th class="p-3.5">Montant</th>
                                <th class="p-3.5">Statut</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="p in penalites" :key="p.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-bold text-gray-900">{{ p.cycle ? p.cycle.libelle : '-' }}</td>
                                <td class="p-3.5">Tour n° {{ p.tour ? p.tour.numero : '-' }}</td>
                                <td class="p-3.5">{{ p.motif || 'Retard de cotisation' }}</td>
                                <td class="p-3.5 font-black text-red-600">{{ formatMontant(p.montant) }} FCFA</td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                        p.statut === 'payee' || p.statut === 'reglee' ? 'bg-emerald-100 text-emerald-800' :
                                        p.statut === 'annulee' ? 'bg-gray-100 text-gray-600' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ p.statut }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="penalites.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucune pénalité enregistrée. Vous êtes parfaitement à jour !
                </div>
            </div>
        </div>
    </MemberLayout>
</template>

<script setup>
import MemberLayout from '@/Layouts/MemberLayout.vue'

defineProps({
    penalites: Array,
})

function formatMontant(v) {
    if (!v) return '0'
    return Number(v).toLocaleString('fr-FR')
}
</script>
