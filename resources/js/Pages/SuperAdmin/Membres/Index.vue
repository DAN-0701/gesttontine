<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Membres Globaux</h1>
                <p class="text-xs text-gray-500 mt-1">Tous les participants enregistrés à travers toutes les associations.</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <form @submit.prevent="rechercher" class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par nom, prénom, téléphone, email ou association..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="associationId" @change="rechercher" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="">Toutes les associations</option>
                        <option v-for="a in associations" :key="a.id" :value="String(a.id)">{{ a.nom }}</option>
                    </select>
                    <select v-model="statut" @change="rechercher" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="">Tous les statuts</option>
                        <option value="actif">Actif</option>
                        <option value="inactif">Inactif</option>
                        <option value="desactive">Désactivé</option>
                        <option value="suspendu">Suspendu</option>
                        <option value="radie">Radié</option>
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer">
                        Rechercher
                    </button>
                    <button v-if="search || associationId || statut" type="button" @click="reinitialiser" class="px-3 py-2 rounded-xl border border-gray-200 text-xs font-semibold text-gray-600 hover:bg-gray-50 cursor-pointer">
                        Effacer
                    </button>
                </form>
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
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { Search } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import Pagination from '@/Components/Pagination.vue'

const props = defineProps({
    members: Object,
    associations: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({ search: '', association_id: '', statut: '' }),
    },
})

const search = ref(props.filters?.search || '')
const associationId = ref(props.filters?.association_id || '')
const statut = ref(props.filters?.statut || '')

function rechercher() {
    router.get('/super-admin/membres', {
        search: search.value || undefined,
        association_id: associationId.value || undefined,
        statut: statut.value || undefined,
        per_page: props.members?.per_page || 10,
    }, { preserveState: true, preserveScroll: true, replace: true })
}

function reinitialiser() {
    search.value = ''
    associationId.value = ''
    statut.value = ''
    rechercher()
}

function changePerPage(value) {
    router.get('/super-admin/membres', {
        search: search.value || undefined,
        association_id: associationId.value || undefined,
        statut: statut.value || undefined,
        per_page: Number(value) || 10,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}
</script>
