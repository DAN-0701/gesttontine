<template>
    <AppLayout>
        <div class="max-w-5xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2.5">
                    <Coins class="w-6 h-6 text-[#1B6B4A]" />
                    <span>Devises de l'Association</span>
                </h1>
                <p class="text-xs text-gray-500 mt-1">
                    Activez les devises autorisées pour votre association et sélectionnez votre devise par défaut.
                </p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Code</th>
                                <th class="p-3.5">Nom</th>
                                <th class="p-3.5">Symbole</th>
                                <th class="p-3.5 text-center">Paiement en ligne</th>
                                <th class="p-3.5 text-center">Statut Association</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="d in devises" :key="d.id" class="hover:bg-gray-50/50">
                                <td class="p-3.5 font-mono font-bold text-gray-900">
                                    {{ d.code_devise }}
                                    <span v-if="d.est_defaut" class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#1B6B4A] text-white">
                                        Par défaut
                                    </span>
                                </td>
                                <td class="p-3.5 font-bold text-gray-900">{{ d.nom_devise }}</td>
                                <td class="p-3.5">{{ d.symbole }}</td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        d.supporte_cinetpay ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-600'
                                    ]">
                                        {{ d.supporte_cinetpay ? 'CinetPay OK' : 'Manuel uniquement' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2.5 py-0.5 rounded-full text-[10px] font-bold',
                                        d.est_actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ d.est_actif ? 'Active' : 'Inactive' }}
                                    </span>
                                    <span v-if="d.statut_global !== 'actif'" class="block text-[9px] text-red-500 mt-0.5">
                                        Désactivée par la plateforme
                                    </span>
                                </td>
                                <td class="p-3.5 text-right space-x-2 whitespace-nowrap">
                                    <button
                                        v-if="d.statut_global === 'actif' && !d.est_defaut"
                                        type="button"
                                        @click="setDefaut(d)"
                                        class="px-2.5 py-1 rounded-lg border border-[#1B6B4A]/30 text-[#1B6B4A] hover:bg-[#1B6B4A]/10 text-xs font-bold cursor-pointer"
                                    >
                                        Définir par défaut
                                    </button>
                                    <button
                                        v-if="d.statut_global === 'actif'"
                                        type="button"
                                        @click="toggle(d)"
                                        :class="d.est_actif
                                            ? 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100'
                                            : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'"
                                        class="px-2.5 py-1 rounded-lg border text-xs font-bold cursor-pointer"
                                    >
                                        {{ d.est_actif ? 'Désactiver' : 'Activer' }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { router } from '@inertiajs/vue3'
import { Coins } from 'lucide-vue-next'
import AppLayout from '@/Layouts/AppLayout.vue'

defineProps({
    devises: Array,
})

function toggle(d) {
    router.post(`/administration/devises/${d.id}/toggle`, {}, { preserveScroll: true })
}

function setDefaut(d) {
    router.post(`/administration/devises/${d.id}/defaut`, {}, { preserveScroll: true })
}
</script>
