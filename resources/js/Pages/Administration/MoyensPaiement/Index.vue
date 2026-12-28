<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2.5">
                    <Wallet class="w-6 h-6 text-[#1B6B4A]" />
                    <span>Moyens de Paiement</span>
                </h1>
                <p class="text-xs text-gray-500 mt-1">
                    Consultez le catalogue de la plateforme et activez ou désactivez les moyens de paiement utilisables dans votre association.
                </p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par code, nom, fournisseur ou description..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="typeFilter" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">Tous les types</option>
                        <option value="en_ligne">En ligne</option>
                        <option value="manuel">Manuel</option>
                    </select>
                    <select v-model="statutFilter" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">Tous les statuts</option>
                        <option value="actif">Actif</option>
                        <option value="inactif">Inactif</option>
                    </select>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Code</th>
                                <th class="p-3.5">Nom</th>
                                <th class="p-3.5">Description</th>
                                <th class="p-3.5">Type</th>
                                <th class="p-3.5">Fournisseur</th>
                                <th class="p-3.5 text-center">Statut Association</th>
                                <th class="p-3.5 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="m in filteredMoyens" :key="m.id" class="hover:bg-gray-50/50">
                                <td class="p-3.5 font-mono font-bold text-gray-900">{{ m.code_paiement }}</td>
                                <td class="p-3.5 font-bold text-gray-900">{{ m.nom_paiement }}</td>
                                <td class="p-3.5 text-gray-500 max-w-xs truncate">{{ m.description || '—' }}</td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        m.type_paiement === 'en_ligne' ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800'
                                    ]">
                                        {{ m.type_paiement === 'en_ligne' ? 'En ligne' : 'Manuel' }}
                                    </span>
                                </td>
                                <td class="p-3.5">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-gray-100 text-gray-700">
                                        {{ m.fournisseur }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2.5 py-0.5 rounded-full text-[10px] font-bold',
                                        m.statut_effectif === 'actif' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ m.statut_effectif === 'actif' ? 'Actif' : 'Inactif' }}
                                    </span>
                                    <span v-if="m.statut_global !== 'actif'" class="block text-[9px] text-red-500 mt-0.5">
                                        Désactivé par la plateforme
                                    </span>
                                </td>
                                <td class="p-3.5 text-right whitespace-nowrap">
                                    <button
                                        v-if="m.statut_global === 'actif'"
                                        type="button"
                                        @click="toggle(m)"
                                        :class="m.statut_effectif === 'actif'
                                            ? 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100'
                                            : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'"
                                        class="px-3 py-1 rounded-lg border text-xs font-bold cursor-pointer"
                                    >
                                        {{ m.statut_effectif === 'actif' ? 'Désactiver' : 'Activer' }}
                                    </button>
                                    <span v-else class="text-[11px] text-gray-400 italic">Indisponible</span>
                                </td>
                            </tr>
                            <tr v-if="filteredMoyens.length === 0">
                                <td colspan="7" class="p-8 text-center text-gray-400">
                                    Aucun moyen de paiement disponible sur la plateforme.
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
import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import { Wallet, Search } from 'lucide-vue-next'
import AppLayout from '@/Layouts/AppLayout.vue'

const props = defineProps({
    moyens: Array,
})

const search = ref('')
const typeFilter = ref('all')
const statutFilter = ref('all')

const filteredMoyens = computed(() => {
    const q = search.value.trim().toLowerCase()
    return (props.moyens || []).filter((m) => {
        const matchText = !q
            || (m.code_paiement || '').toLowerCase().includes(q)
            || (m.nom_paiement || '').toLowerCase().includes(q)
            || (m.description || '').toLowerCase().includes(q)
            || (m.fournisseur || '').toLowerCase().includes(q)
        const matchType = typeFilter.value === 'all' || m.type_paiement === typeFilter.value
        const matchStatut = statutFilter.value === 'all' || m.statut_effectif === statutFilter.value
        return matchText && matchType && matchStatut
    })
})

function toggle(m) {
    router.post(`/administration/moyens-paiement/${m.id}/toggle`, {}, { preserveScroll: true })
}
</script>
