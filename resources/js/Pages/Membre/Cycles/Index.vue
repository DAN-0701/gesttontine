<template>
    <MemberLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Mes Cycles de Tontine</h1>
                <p class="text-xs text-gray-500 mt-1">Tous les cycles auxquels vous avez participé ou participez actuellement.</p>
            </div>

            <div class="grid md:grid-cols-2 gap-6">
                <div
                    v-for="cycle in cycles"
                    :key="cycle.id"
                    class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs hover:border-[#1B6B4A]/50 transition-all flex flex-col justify-between"
                >
                    <div class="space-y-4">
                        <div class="flex items-center justify-between">
                            <h3 class="text-lg font-bold text-gray-900">{{ cycle.libelle }}</h3>
                            <span :class="[
                                'px-2.5 py-1 rounded-full text-xs font-bold capitalize',
                                cycle.statut === 'actif' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-gray-100 text-gray-600'
                            ]">
                                {{ cycle.statut }}
                            </span>
                        </div>

                        <div class="grid grid-cols-2 gap-3 text-xs">
                            <div class="p-3 rounded-xl bg-[#F5F5F0]">
                                <span class="text-gray-500">Cotisation / Tour</span>
                                <p class="font-bold text-gray-900 text-sm mt-0.5">{{ formatMontant(cycle.montant_cotisation) }} FCFA</p>
                            </div>
                            <div class="p-3 rounded-xl bg-[#F5F5F0]">
                                <span class="text-gray-500">Périodicité</span>
                                <p class="font-bold text-gray-900 text-sm mt-0.5 capitalize">{{ cycle.periodicite }}</p>
                            </div>
                        </div>

                        <div class="text-xs text-gray-500 flex items-center justify-between pt-2">
                            <span>Du {{ cycle.date_debut }} au {{ cycle.date_fin }}</span>
                            <span>{{ cycle.membres_count }} participants</span>
                        </div>
                    </div>

                    <div class="pt-6 border-t border-gray-100 flex items-center justify-end">
                        <Link
                            :href="`/membre/cycles/${cycle.id}`"
                            class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold transition-all"
                        >
                            Voir le détail & Payer
                        </Link>
                    </div>
                </div>
            </div>

            <div v-if="cycles.length === 0" class="bg-white rounded-2xl border border-gray-200 p-12 text-center text-gray-400 text-sm">
                Aucun cycle trouvé.
            </div>
        </div>
    </MemberLayout>
</template>

<script setup>
import { Link } from '@inertiajs/vue3'
import MemberLayout from '@/Layouts/MemberLayout.vue'

defineProps({
    cycles: Array,
})

function formatMontant(v) {
    if (!v) return '0'
    return Number(v).toLocaleString('fr-FR')
}
</script>
