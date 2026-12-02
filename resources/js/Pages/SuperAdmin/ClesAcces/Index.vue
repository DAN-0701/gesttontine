<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Clés d'accès Entreprise</h1>
                    <p class="text-xs text-gray-500 mt-1">Générez et distribuez des clés d'accès uniques pour autoriser la création de nouvelles associations.</p>
                </div>

                <form @submit.prevent="genererCles" class="flex items-center gap-3">
                    <select v-model="nombreCles" class="px-3 py-2 border rounded-xl text-xs bg-white font-medium">
                        <option :value="1">1 nouvelle clé</option>
                        <option :value="5">5 nouvelles clés</option>
                        <option :value="10">10 nouvelles clés</option>
                    </select>
                    <button
                        type="submit"
                        class="px-4 py-2 rounded-xl bg-gray-900 hover:bg-black text-white text-xs font-bold shadow-sm transition-all"
                    >
                        + Générer des clés
                    </button>
                </form>
            </div>

            <!-- Table -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">ID</th>
                                <th class="p-3.5">Clé d'accès</th>
                                <th class="p-3.5">Statut</th>
                                <th class="p-3.5">Association rattachée</th>
                                <th class="p-3.5">Date de création</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="c in cles.data" :key="c.id" class="hover:bg-gray-50">
                                <td class="p-3.5 text-gray-400 font-mono">#{{ c.id }}</td>
                                <td class="p-3.5 font-mono font-bold text-gray-900">{{ c.cle }}</td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2.5 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                        c.statut === 'non_utilise' ? 'bg-emerald-100 text-emerald-800' :
                                        c.statut === 'utilise' ? 'bg-blue-100 text-blue-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ c.statut }}
                                    </span>
                                </td>
                                <td class="p-3.5 font-semibold text-gray-800">
                                    {{ c.association ? c.association.nom : 'Non encore attribuée' }}
                                </td>
                                <td class="p-3.5 text-gray-500">{{ c.created_at }}</td>
                                <td class="p-3.5 text-right">
                                    <button
                                        v-if="c.statut === 'non_utilise'"
                                        type="button"
                                        @click="revoquerCle(c)"
                                        class="px-2.5 py-1 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 font-bold text-[10px]"
                                    >
                                        Révoquer
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="cles.data.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucune clé d'accès générée.
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'

defineProps({
    cles: Object,
})

const nombreCles = ref(1)

function genererCles() {
    router.post('/super-admin/cles-acces', {
        nombre: nombreCles.value,
    })
}

function revoquerCle(cle) {
    if (confirm(`Confirmer la révocation de la clé ${cle.cle} ?`)) {
        router.post(`/super-admin/cles-acces/${cle.id}/revoquer`)
    }
}
</script>
