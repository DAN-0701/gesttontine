<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Utilisateurs Globaux</h1>
                <p class="text-xs text-gray-500 mt-1">Tous les gestionnaires, trésoriers et administrateurs sur l'ensemble des associations.</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Nom</th>
                                <th class="p-3.5">Email</th>
                                <th class="p-3.5">Association</th>
                                <th class="p-3.5">Rôle</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="u in users.data" :key="u.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-bold text-gray-900">{{ u.name }}</td>
                                <td class="p-3.5">{{ u.email }}</td>
                                <td class="p-3.5 font-semibold text-[#1B6B4A]">
                                    {{ u.association ? u.association.nom : 'Plateforme Root' }}
                                </td>
                                <td class="p-3.5 capitalize font-semibold">
                                    {{ u.role_model ? u.role_model.nom : u.role }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="users.data.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucun utilisateur trouvé.
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="users.links"
                        :from="users.from"
                        :to="users.to"
                        :total="users.total"
                        :per-page="users.per_page"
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
    users: Object,
})

function changePerPage(value) {
    router.get('/super-admin/utilisateurs', { per_page: Number(value) || 10 }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}
</script>
