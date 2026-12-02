<template>
    <MemberLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Mes Cautions de Sécurité</h1>
                <p class="text-xs text-gray-500 mt-1">Fonds de garantie déposés pour couvrir les éventuels retards de cotisation.</p>
            </div>

            <div class="grid md:grid-cols-2 gap-6">
                <div
                    v-for="c in cautions"
                    :key="c.id"
                    class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4"
                >
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">{{ c.cycle ? c.cycle.libelle : 'Cycle' }}</h3>
                        <span :class="[
                            'px-2.5 py-0.5 rounded-full text-xs font-bold capitalize',
                            c.statut === 'active' ? 'bg-emerald-100 text-emerald-800' :
                            c.statut === 'partiellement_utilisee' ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-700'
                        ]">
                            {{ c.statut }}
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-4 text-xs">
                        <div class="p-3 bg-[#F5F5F0] rounded-xl">
                            <span class="text-gray-500">Montant initial déposé</span>
                            <p class="text-base font-black text-gray-900 mt-0.5">{{ formatMontant(c.montant_initial) }} FCFA</p>
                        </div>
                        <div class="p-3 bg-[#F5F5F0] rounded-xl">
                            <span class="text-gray-500">Montant restant disponible</span>
                            <p class="text-base font-black text-[#1B6B4A] mt-0.5">{{ formatMontant(c.montant_restant) }} FCFA</p>
                        </div>
                    </div>

                    <p class="text-[11px] text-gray-500">
                        Date de dépôt : <strong>{{ c.date_depot }}</strong>.
                        <span v-if="c.statut === 'restituee'" class="text-emerald-700 font-semibold block mt-1">Caution intégralement restituée à la fin du cycle.</span>
                    </p>
                </div>
            </div>

            <div v-if="cautions.length === 0" class="bg-white rounded-2xl border border-gray-200 p-12 text-center text-gray-400 text-sm">
                Aucune caution enregistrée.
            </div>
        </div>
    </MemberLayout>
</template>

<script setup>
import MemberLayout from '@/Layouts/MemberLayout.vue'

defineProps({
    cautions: Array,
})

function formatMontant(v) {
    if (!v) return '0'
    return Number(v).toLocaleString('fr-FR')
}
</script>
