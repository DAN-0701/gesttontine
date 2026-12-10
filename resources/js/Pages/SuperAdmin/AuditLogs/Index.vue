<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Modifications du système</h1>
                    <p class="text-xs text-gray-500 mt-1">Historique clair et lisible des changements effectués sur la plateforme et dans les associations.</p>
                </div>
                <div class="text-xs font-semibold text-gray-500 bg-white border border-gray-200 rounded-lg px-3 py-2">
                    {{ logs.total || 0 }} entrée(s)
                </div>
            </div>

            <!-- Filtres -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-4 space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div class="md:col-span-2">
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Recherche globale</label>
                        <input
                            v-model="filters.search"
                            type="text"
                            placeholder="Action, module, utilisateur, association, IP..."
                            class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            @keyup.enter="applyFilters"
                        />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Association</label>
                        <select v-model="filters.association_id" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                            <option value="">Toutes</option>
                            <option v-for="a in associations" :key="a.id" :value="a.id">{{ a.nom }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Utilisateur</label>
                        <select v-model="filters.user_id" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                            <option value="">Tous</option>
                            <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }} — {{ u.email }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Rôle</label>
                        <select v-model="filters.role_id" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                            <option value="">Tous</option>
                            <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.nom }}{{ r.association_id ? ' (association)' : ' (global)' }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Type d'action</label>
                        <select v-model="filters.action" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                            <option value="">Toutes les actions</option>
                            <option v-for="a in actions" :key="a" :value="a">{{ actionLabel(a) }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Module concerné</label>
                        <select v-model="filters.model_type" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                            <option value="">Tous les modules</option>
                            <option v-for="m in modules" :key="m" :value="m">{{ moduleLabel(m) }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Date début</label>
                        <input v-model="filters.date_debut" type="date" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Date fin</label>
                        <input v-model="filters.date_fin" type="date" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]" />
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-gray-100">
                    <button
                        type="button"
                        @click="resetFilters"
                        class="px-4 py-2 rounded-lg border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer"
                    >
                        Réinitialiser
                    </button>
                    <button
                        type="button"
                        @click="applyFilters"
                        class="px-5 py-2 rounded-lg bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-bold cursor-pointer"
                    >
                        Filtrer
                    </button>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5 cursor-pointer select-none" @click="toggleSort('created_at')">
                                    Horodatage <span class="text-[#1B6B4A]">{{ sortIndicator('created_at') }}</span>
                                </th>
                                <th class="p-3.5">Association</th>
                                <th class="p-3.5">Auteur</th>
                                <th class="p-3.5 cursor-pointer select-none" @click="toggleSort('action')">
                                    Action réalisée <span class="text-[#1B6B4A]">{{ sortIndicator('action') }}</span>
                                </th>
                                <th class="p-3.5 cursor-pointer select-none" @click="toggleSort('model_type')">
                                    Module / Cible <span class="text-[#1B6B4A]">{{ sortIndicator('model_type') }}</span>
                                </th>
                                <th class="p-3.5 cursor-pointer select-none" @click="toggleSort('ip_address')">
                                    Adresse IP <span class="text-[#1B6B4A]">{{ sortIndicator('ip_address') }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="l in logs.data" :key="l.id" class="hover:bg-gray-50">
                                <td class="p-3.5 text-gray-500 whitespace-nowrap">{{ formatDateTimeFr(l.created_at) }}</td>
                                <td class="p-3.5 font-bold text-gray-900">
                                    {{ l.association ? l.association.nom : 'Plateforme SaaS' }}
                                </td>
                                <td class="p-3.5">
                                    <p class="font-semibold text-gray-800">{{ l.user ? l.user.name : 'Système' }}</p>
                                    <p v-if="l.user" class="text-[10px] text-gray-400">{{ l.user.email }}</p>
                                </td>
                                <td class="p-3.5">
                                    <span class="inline-block px-2 py-0.5 rounded-full bg-emerald-50 text-[#1B6B4A] font-bold text-[10px]">
                                        {{ actionLabel(l.action) }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-gray-600">
                                    {{ moduleLabel(l.model_type) }} <span class="text-gray-400">#{{ l.model_id || '-' }}</span>
                                </td>
                                <td class="p-3.5 font-mono text-gray-400">{{ l.ip_address || '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="!logs.data || logs.data.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucune entrée ne correspond à ces critères.
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        v-if="logs.links && logs.links.length"
                        :links="logs.links"
                        :from="logs.from"
                        :to="logs.to"
                        :total="logs.total"
                        :per-page="Number(filters.per_page) || 10"
                        @update:per-page="changePerPage"
                    />
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { reactive } from 'vue'
import { router } from '@inertiajs/vue3'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import { formatDateTimeFr } from '@/utils/date'
import { actionLabel, moduleLabel } from '@/utils/labels'

const props = defineProps({
    logs: Object,
    associations: { type: Array, default: () => [] },
    users: { type: Array, default: () => [] },
    roles: { type: Array, default: () => [] },
    actions: { type: Array, default: () => [] },
    modules: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
})

const filters = reactive({
    search: props.filters?.search || '',
    association_id: props.filters?.association_id || '',
    user_id: props.filters?.user_id || '',
    role_id: props.filters?.role_id || '',
    action: props.filters?.action || '',
    model_type: props.filters?.model_type || '',
    date_debut: props.filters?.date_debut || '',
    date_fin: props.filters?.date_fin || '',
    sort: props.filters?.sort || 'created_at',
    direction: props.filters?.direction || 'desc',
    per_page: Number(props.filters?.per_page) || 10,
})

function sortIndicator(column) {
    if (filters.sort !== column) return '↕'
    return filters.direction === 'asc' ? '↑' : '↓'
}

function buildParams() {
    const params = {}
    Object.entries(filters).forEach(([key, value]) => {
        if (value !== '' && value !== null && value !== undefined) {
            params[key] = value
        }
    })
    return params
}

function applyFilters() {
    filters.sort = filters.sort || 'created_at'
    router.get('/super-admin/audit-logs', buildParams(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

function resetFilters() {
    filters.search = ''
    filters.association_id = ''
    filters.user_id = ''
    filters.role_id = ''
    filters.action = ''
    filters.model_type = ''
    filters.date_debut = ''
    filters.date_fin = ''
    filters.sort = 'created_at'
    filters.direction = 'desc'
    filters.per_page = 10
    router.get('/super-admin/audit-logs', {}, { preserveState: false, replace: true })
}

function changePerPage(value) {
    filters.per_page = Number(value)
    applyFilters()
}

function toggleSort(column) {
    if (filters.sort === column) {
        filters.direction = filters.direction === 'asc' ? 'desc' : 'asc'
    } else {
        filters.sort = column
        filters.direction = 'asc'
    }
    applyFilters()
}
</script>
