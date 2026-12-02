<template>
    <div class="min-h-screen bg-[#F5F5F0] flex flex-col font-sans">
        <!-- 1. Top Navbar (Identique aux autres espaces : Recherche + Notifications + ProfileDropdown) -->
        <header class="h-16 bg-white border-b border-gray-200 px-6 flex items-center justify-between sticky top-0 z-40">
            <!-- Logo / Brand & Champ de recherche -->
            <div class="flex items-center gap-6">
                <Link href="/membre/dashboard" class="flex items-center gap-2 text-xl font-bold text-[#1B6B4A]">
                    <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <div class="flex flex-col">
                        <span class="leading-tight">Tontine</span>
                        <span class="text-[10px] text-gray-500 font-semibold leading-tight">
                            {{ memberAssociation || 'Espace Membre' }}
                        </span>
                    </div>
                </Link>

                <!-- Champ de recherche menus Navbar -->
                <div class="relative w-64 md:w-80 hidden sm:block">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <input
                        v-model="navSearch"
                        @focus="showSearchDropdown = true"
                        type="text"
                        placeholder="Rechercher un menu..."
                        class="w-full pl-9 pr-4 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:bg-white transition-all"
                    />
                    <div
                        v-if="showSearchDropdown && filteredNavItems.length > 0"
                        class="absolute left-0 right-0 mt-1.5 bg-white border border-gray-100 rounded-xl shadow-lg z-50 py-1 overflow-hidden"
                    >
                        <button
                            v-for="item in filteredNavItems"
                            :key="item.href"
                            type="button"
                            @click="selectMenuItem(item)"
                            class="w-full text-left px-4 py-2.5 text-xs text-gray-700 hover:bg-[#E8F0EC] hover:text-[#1B6B4A] flex items-center justify-between transition-colors cursor-pointer"
                        >
                            <span class="font-semibold">{{ item.label }}</span>
                            <span class="text-[10px] text-gray-400">Espace Membre</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Partie Droite : Notifications + ProfileDropdown aligné à droite sous la navbar -->
            <div class="flex items-center gap-3">
                <div class="relative" ref="notifDropdownRef">
                    <button
                        type="button"
                        @click="toggleNotifs"
                        class="p-2 rounded-full border border-gray-200 bg-gray-50 hover:bg-white hover:border-[#1B6B4A] text-gray-600 hover:text-[#1B6B4A] transition-all relative cursor-pointer"
                        title="Notifications"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                    </button>
                    <div
                        v-if="showNotifsDropdown"
                        class="absolute right-0 mt-2 w-80 bg-white border border-gray-200 rounded-2xl shadow-xl z-50 p-4 text-xs text-gray-600"
                    >
                        <p class="font-bold text-gray-900 mb-2">Notifications</p>
                        <p class="text-gray-400 text-center py-4">Consultez vos cycles et paiements pour voir les dernières alertes.</p>
                    </div>
                </div>

                <!-- Menu Profil déroulant à droite sous la navbar (identique à Admin & Super Admin) -->
                <ProfileDropdown />
            </div>
        </header>

        <!-- Main Body: Sidebar + Content -->
        <div class="flex flex-1">
            <aside class="w-64 bg-[#EAEBE6] border-r border-gray-300 flex flex-col justify-between p-4 shrink-0">
                <nav class="space-y-1.5">
                    <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider px-3 mb-2">Mon Espace</p>

                    <Link
                        v-for="item in navItems"
                        :key="item.href"
                        :href="item.href"
                        :class="[
                            'flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs font-bold transition-all',
                            isActive(item.href)
                                ? 'bg-[#1B6B4A] text-white shadow-xs'
                                : 'text-gray-700 hover:bg-[#DFE1DC] hover:text-[#1B6B4A]'
                        ]"
                    >
                        <span>{{ item.label }}</span>
                    </Link>
                </nav>

                <div class="pt-4 border-t border-gray-300 text-center">
                    <p class="text-[11px] text-gray-500">GestTontine Espace Participant</p>
                </div>
            </aside>

            <main class="flex-1 p-8 overflow-y-auto">
                <div v-if="$page.props.flash?.success" class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800">
                    {{ $page.props.flash.success }}
                </div>
                <div v-if="$page.props.flash?.error" class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-xs font-semibold text-red-800">
                    {{ $page.props.flash.error }}
                </div>

                <slot />
            </main>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import ProfileDropdown from '@/Components/ProfileDropdown.vue'

const page = usePage()

const memberAssociation = computed(() => {
    return page.props.auth?.member?.association_nom || null
})

const navItems = [
    { href: '/membre/dashboard', label: 'Tableau de bord' },
    { href: '/membre/cycles', label: 'Mes cycles' },
    { href: '/membre/paiements', label: 'Historique des paiements' },
    { href: '/membre/cautions', label: 'Mes cautions' },
    { href: '/membre/penalites', label: 'Mes pénalités' },
]

function isActive(href) {
    return page.url === href || page.url.startsWith(href)
}

const navSearch = ref('')
const showSearchDropdown = ref(false)
const showNotifsDropdown = ref(false)
const notifDropdownRef = ref(null)

const filteredNavItems = computed(() => {
    const q = navSearch.value.trim().toLowerCase()
    if (!q) return []
    return navItems.filter(i => i.label.toLowerCase().includes(q))
})

function selectMenuItem(item) {
    navSearch.value = ''
    showSearchDropdown.value = false
    router.visit(item.href)
}

function toggleNotifs() {
    showNotifsDropdown.value = !showNotifsDropdown.value
}

function handleClickOutside(e) {
    if (notifDropdownRef.value && !notifDropdownRef.value.contains(e.target)) {
        showNotifsDropdown.value = false
    }
    if (!e.target.closest('.relative')) {
        showSearchDropdown.value = false
    }
}

onMounted(() => document.addEventListener('click', handleClickOutside))
onUnmounted(() => document.removeEventListener('click', handleClickOutside))
</script>
