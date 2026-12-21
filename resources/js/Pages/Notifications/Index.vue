<template>
    <component :is="layout">
        <div class="max-w-4xl mx-auto space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Notifications</h1>
                    <p class="text-xs text-gray-500 mt-1">Retrouvez l'ensemble de vos alertes et messages.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="marquerToutesLues"
                        class="px-3 py-2 rounded-xl border border-gray-300 bg-white hover:bg-gray-50 text-xs font-bold text-gray-700 cursor-pointer"
                    >
                        Tout marquer comme lu
                    </button>
                    <Link href="/" class="px-3 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#155A3E] text-xs font-bold text-white">
                        Retour
                    </Link>
                </div>
            </div>

            <!-- Filtres -->
            <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-2xs flex flex-wrap items-end gap-3">
                <div class="flex-1 min-w-[200px]">
                    <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Recherche</label>
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Titre, message ou type..."
                        class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        @keyup.enter="applyFilters"
                    />
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">État</label>
                    <select
                        v-model="etat"
                        @change="applyFilters"
                        class="px-3 py-2 rounded-lg border border-gray-300 bg-white text-xs font-semibold text-gray-700 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    >
                        <option value="">Toutes</option>
                        <option value="non_lues">Non lues</option>
                        <option value="lues">Lues</option>
                    </select>
                </div>
                <button
                    type="button"
                    @click="applyFilters"
                    class="px-4 py-2 rounded-lg bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-bold cursor-pointer"
                >
                    Filtrer
                </button>
            </div>

            <!-- Liste -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="divide-y divide-gray-100">
                    <div
                        v-for="notif in notifications.data"
                        :key="notif.id"
                        :class="['p-4 flex items-start gap-3', notif.lue ? 'bg-white' : 'bg-emerald-50/40']"
                    >
                        <span :class="['mt-1.5 w-2 h-2 rounded-full shrink-0', notif.lue ? 'bg-gray-300' : 'bg-[#1B6B4A]']"></span>
                        <div class="flex-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-sm font-bold text-gray-900">{{ notif.titre }}</p>
                                <span class="px-2 py-0.5 rounded-full bg-gray-100 text-[10px] font-bold text-gray-600">{{ notif.type }}</span>
                            </div>
                            <p class="text-xs text-gray-600 mt-1 leading-relaxed">{{ notif.message }}</p>
                            <p class="text-[11px] text-gray-400 mt-1.5">{{ formatDate(notif.created_at) }}</p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button
                                v-if="!notif.lue"
                                type="button"
                                @click="marquerLue(notif)"
                                class="px-2.5 py-1.5 rounded-lg border border-gray-200 text-[11px] font-semibold text-gray-600 hover:bg-gray-50 cursor-pointer"
                            >
                                Lue
                            </button>
                            <button
                                type="button"
                                @click="supprimer(notif)"
                                class="px-2.5 py-1.5 rounded-lg border border-red-200 text-[11px] font-semibold text-red-600 hover:bg-red-50 cursor-pointer"
                            >
                                Supprimer
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="notifications.data.length === 0" class="p-12 text-center text-sm text-gray-400">
                    Aucune notification.
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="notifications.links"
                        :from="notifications.from"
                        :to="notifications.to"
                        :total="notifications.total"
                        :per-page="notifications.per_page"
                        @update:per-page="changePerPage"
                    />
                </div>
            </div>
        </div>
    </component>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import MemberLayout from '@/Layouts/MemberLayout.vue'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import { formatDateTimeFr } from '@/utils/date'

const props = defineProps({
    notifications: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
})

const page = usePage()

const layout = computed(() => {
    if (page.props.auth?.member) return MemberLayout
    if (page.props.auth?.user?.is_super_admin) return SuperAdminLayout
    return AppLayout
})

const search = ref(props.filters?.search || '')
const etat = ref(props.filters?.etat || '')
const notificationsPagePath = computed(() =>
    page.props.auth?.user?.is_super_admin ? '/super-admin/notifications' : '/notifications/liste'
)

function formatDate(value) {
    if (!value) return ''
    try {
        return formatDateTimeFr(value, value)
    } catch (e) {
        return value
    }
}

function applyFilters() {
    router.get(notificationsPagePath.value, { search: search.value, etat: etat.value }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

function changePerPage(value) {
    router.get(notificationsPagePath.value, {
        search: search.value,
        etat: etat.value,
        per_page: Number(value) || 10,
    }, { preserveState: true, preserveScroll: true, replace: true })
}

async function marquerLue(notif) {
    await fetch(`/notifications/${notif.id}/lue`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
    })
    notif.lue = true
}

async function marquerToutesLues() {
    await fetch('/notifications/lire-toutes', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
    })
    router.reload({ only: ['notifications'] })
}

async function supprimer(notif) {
    await fetch(`/notifications/${notif.id}`, {
        method: 'DELETE',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
    })
    router.reload({ only: ['notifications'] })
}
</script>
