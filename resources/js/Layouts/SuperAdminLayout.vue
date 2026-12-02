<template>
    <div class="min-h-screen bg-[#F5F5F0] flex flex-col font-sans">
        <!-- 1. Top Navbar Identique à celle de l'Admin Association avec Recherche, Notifications et Profil -->
        <header class="h-16 bg-white border-b border-gray-200 px-6 flex items-center justify-between sticky top-0 z-40">
            <!-- Logo / Brand Super Admin -->
            <div class="flex items-center gap-6">
                <Link href="/super-admin/dashboard" class="flex items-center gap-2 text-xl font-black text-gray-900">
                    <div class="w-8 h-8 rounded-lg bg-gray-900 text-white flex items-center justify-center font-bold text-xs shadow-xs">
                        SA
                    </div>
                    <div class="flex flex-col">
                        <span class="leading-tight">GestTontine</span>
                        <span class="text-[10px] text-[#1B6B4A] font-bold uppercase tracking-wider leading-tight">Super Admin SaaS</span>
                    </div>
                </Link>

                <!-- Champ de recherche menus Navbar -->
                <div class="relative w-72 md:w-96">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <input
                        v-model="navSearch"
                        @focus="showSearchDropdown = true"
                        type="text"
                        placeholder="Rechercher un module, une association, une clé..."
                        class="w-full pl-9 pr-4 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:bg-white transition-all"
                    />

                    <!-- Dropdown résultats de recherche menus -->
                    <div
                        v-if="showSearchDropdown && filteredNavItems.length > 0"
                        class="absolute left-0 right-0 mt-1.5 bg-white border border-gray-100 rounded-xl shadow-lg z-50 py-1 overflow-hidden animate-in fade-in duration-100"
                    >
                        <button
                            v-for="item in filteredNavItems"
                            :key="item.href"
                            type="button"
                            @click="selectMenuItem(item)"
                            class="w-full text-left px-4 py-2.5 text-xs text-gray-700 hover:bg-[#E8F0EC] hover:text-[#1B6B4A] flex items-center justify-between transition-colors cursor-pointer"
                        >
                            <span class="font-semibold">{{ item.label }}</span>
                            <span class="text-[10px] text-gray-400">Administration SaaS</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Partie Droite: Cloche Notifications + Volet Profil à Droite -->
            <div class="flex items-center gap-3">
                <!-- Cloche Notifications -->
                <div class="relative" ref="notifDropdownRef">
                    <button
                        type="button"
                        @click="toggleNotifDropdown"
                        class="relative p-2 rounded-full border border-gray-200 bg-gray-50 hover:bg-white hover:border-[#1B6B4A] transition-all cursor-pointer"
                        title="Notifications système"
                    >
                        <svg class="w-5 h-5 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                        <span
                            v-if="notifNonLues > 0"
                            class="absolute -top-1 -right-1 min-w-[18px] h-[18px] bg-red-500 text-white text-[10px] font-bold rounded-full flex items-center justify-center px-1 leading-none"
                        >
                            {{ notifNonLues > 99 ? '99+' : notifNonLues }}
                        </span>
                    </button>

                    <!-- Dropdown Notifications Super Admin -->
                    <Transition name="dropdown-fade">
                        <div
                            v-if="showNotifDropdown"
                            class="absolute right-0 mt-2 w-80 md:w-96 bg-white border border-gray-200 rounded-2xl shadow-xl z-50 overflow-hidden"
                        >
                            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 bg-gray-50">
                                <span class="text-xs font-bold text-gray-900">Notifications Système</span>
                                <button
                                    v-if="notifNonLues > 0"
                                    type="button"
                                    @click="notifNonLues = 0"
                                    class="text-xs text-[#1B6B4A] hover:underline font-semibold cursor-pointer"
                                >
                                    Tout marquer comme lu
                                </button>
                            </div>
                            <div class="p-4 text-center text-xs text-gray-500">
                                Aucune nouvelle alerte critique sur la plateforme.
                            </div>
                        </div>
                    </Transition>
                </div>

                <!-- Composant Profil avec Volet à Droite (options modif & déconnexion) -->
                <ProfileDropdown />
            </div>
        </header>

        <!-- Main Body: Sidebar + Content -->
        <div class="flex flex-1">
            <aside class="w-64 bg-[#EAEBE6] border-r border-gray-300 flex flex-col justify-between p-4 shrink-0">
                <nav class="space-y-1">
                    <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider px-3 mb-2">Supervision SaaS</p>

                    <Link
                        v-for="item in navItems"
                        :key="item.href"
                        :href="item.href"
                        :class="[
                            'flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs font-bold transition-all',
                            isActive(item.href)
                                ? 'bg-gray-900 text-white shadow-xs'
                                : 'text-gray-700 hover:bg-[#DFE1DC] hover:text-gray-900'
                        ]"
                    >
                        <span>{{ item.label }}</span>
                    </Link>
                </nav>

                <div class="pt-4 border-t border-gray-300 text-center">
                    <p class="text-[11px] text-gray-500 font-medium">Plateforme Globale · SaaS</p>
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

const navItems = [
    { href: '/super-admin/dashboard', label: 'Tableau de bord' },
    { href: '/super-admin/associations', label: 'Associations' },
    { href: '/super-admin/cles-acces', label: 'Clés d\'accès' },
    { href: '/super-admin/utilisateurs', label: 'Tous les Utilisateurs' },
    { href: '/super-admin/membres', label: 'Tous les Membres' },
    { href: '/super-admin/cycles', label: 'Tous les Cycles' },
    { href: '/super-admin/paiements', label: 'Tous les Paiements' },
    { href: '/super-admin/moyens-paiement', label: 'Gestion des moyens de paiement' },
    { href: '/super-admin/types-pieces', label: 'Types de Pièces' },
    { href: '/super-admin/parametres', label: 'Paramètres Plateforme' },
    { href: '/super-admin/audit-logs', label: 'Journal d\'audit' },
]

function isActive(href) {
    return page.url === href || page.url.startsWith(href)
}

// Recherche menus
const navSearch = ref('')
const showSearchDropdown = ref(false)

const filteredNavItems = computed(() => {
    if (!navSearch.value.trim()) return []
    const q = navSearch.value.toLowerCase().trim()
    return navItems.filter(item => item.label.toLowerCase().includes(q))
})

function selectMenuItem(item) {
    showSearchDropdown.value = false
    navSearch.value = ''
    router.visit(item.href)
}

// Notifications
const showNotifDropdown = ref(false)
const notifNonLues = ref(0)
const notifDropdownRef = ref(null)

function toggleNotifDropdown() {
    showNotifDropdown.value = !showNotifDropdown.value
}

function handleClickOutside(e) {
    if (notifDropdownRef.value && !notifDropdownRef.value.contains(e.target)) {
        showNotifDropdown.value = false
    }
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside)
})

onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside)
})
</script>

<style scoped>
.dropdown-fade-enter-active,
.dropdown-fade-leave-active {
    transition: opacity 0.15s ease, transform 0.15s ease;
}
.dropdown-fade-enter-from,
.dropdown-fade-leave-to {
    opacity: 0;
    transform: translateY(-6px);
}
</style>
