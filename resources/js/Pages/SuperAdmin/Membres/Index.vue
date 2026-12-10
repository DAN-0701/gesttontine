<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Membres Globaux</h1>
                <p class="text-xs text-gray-500 mt-1">Tous les participants enregistrés à travers toutes les associations.</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Nom et Prénom</th>
                                <th class="p-3.5">Téléphone</th>
                                <th class="p-3.5">Email</th>
                                <th class="p-3.5">Association</th>
                                <th class="p-3.5">Statut</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="m in members.data" :key="m.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-bold text-gray-900">{{ m.prenom }} {{ m.nom }}</td>
                                <td class="p-3.5 font-mono">{{ m.telephone }}</td>
                                <td class="p-3.5">{{ m.email || '-' }}</td>
                                <td class="p-3.5 font-semibold text-[#1B6B4A]">
                                    {{ m.association ? m.association.nom : '-' }}
                                </td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                        m.statut === 'actif' ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600'
                                    ]">
                                        {{ m.statut }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="members.data.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucun membre trouvé.
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="members.links"
                        :from="members.from"
                        :to="members.to"
                        :total="members.total"
                        :per-page="members.per_page"
                        @update:per-page="changePerPage"
                    />
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { router } from '@inertiajs/vue3'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import Pagination from '@/Components/Pagination.vue'

defineProps({
    members: Object,
})

function changePerPage(value) {
    router.get('/super-admin/membres', { per_page: Number(value) || 10 }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}
</script>
