<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Utilisateurs Globaux</h1>
                <p class="text-xs text-gray-500 mt-1">Tous les gestionnaires, responsables des opérations et trésoriers sur l'ensemble des associations.</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <form @submit.prevent="rechercher" class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par nom, email ou association..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="associationId" @change="rechercher" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="">Toutes les associations</option>
                        <option v-for="a in associations" :key="a.id" :value="String(a.id)">{{ a.nom }}</option>
                    </select>
                    <select v-model="role" @change="rechercher" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="">Tous les rôles</option>
                        <option v-for="r in roles" :key="r" :value="r" class="capitalize">{{ r }}</option>
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer">
                        Rechercher
                    </button>
                    <button v-if="search || associationId || role" type="button" @click="reinitialiser" class="px-3 py-2 rounded-xl border border-gray-200 text-xs font-semibold text-gray-600 hover:bg-gray-50 cursor-pointer">
                        Effacer
                    </button>
                </form>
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
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { Search } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import Pagination from '@/Components/Pagination.vue'

const props = defineProps({
    users: Object,
    associations: {
        type: Array,
        default: () => [],
    },
    roles: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({ search: '', association_id: '', role: '' }),
    },
})

const search = ref(props.filters?.search || '')
const associationId = ref(props.filters?.association_id || '')
const role = ref(props.filters?.role || '')

function rechercher() {
    router.get('/super-admin/utilisateurs', {
        search: search.value || undefined,
        association_id: associationId.value || undefined,
        role: role.value || undefined,
        per_page: props.users?.per_page || 10,
    }, { preserveState: true, preserveScroll: true, replace: true })
}

function reinitialiser() {
    search.value = ''
    associationId.value = ''
    role.value = ''
    rechercher()
}

function changePerPage(value) {
    router.get('/super-admin/utilisateurs', {
        search: search.value || undefined,
        association_id: associationId.value || undefined,
        role: role.value || undefined,
        per_page: Number(value) || 10,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}
</script>
