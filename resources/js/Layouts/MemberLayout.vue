<template>
    <div class="min-h-screen bg-[#F5F5F0] flex flex-col font-sans">
        <!-- 1. Top Navbar (Identique aux autres espaces : Recherche + Notifications + ProfileDropdown) -->
        <header class="h-16 bg-white border-b border-gray-200 px-6 flex items-center justify-between sticky top-0 z-40">
            <!-- Logo / Brand & Champ de recherche -->
            <div class="flex items-center gap-3 sm:gap-6 min-w-0">
                <button
                    type="button"
                    class="lg:hidden inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 bg-gray-50 text-gray-600 hover:bg-white hover:text-[#1B6B4A]"
                    aria-label="Ouvrir le menu"
                    @click="showSidebar = true"
                >
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
                </button>
                <Link href="/membre/dashboard" class="flex items-center gap-2 text-xl font-bold text-[#1B6B4A]">
                    <img v-if="page.props.appLogo" :src="page.props.appLogo" alt="Logo" class="w-8 h-8 rounded-lg object-contain" />
                    <svg v-else class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <div class="flex flex-col">
                        <span class="leading-tight">{{ page.props.appName || 'Tontine' }}</span>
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

            <!-- Partie Droite : Sélecteur d'espace + Notifications + ProfileDropdown -->
            <div class="flex items-center gap-3">
                <SpaceSwitcher />
                <div class="relative" ref="notifDropdownRef">
                    <button
                        type="button"
                        @click="toggleNotifs"
                        class="p-2 rounded-full border border-gray-200 bg-gray-50 hover:bg-white hover:border-[#1B6B4A] text-gray-600 hover:text-[#1B6B4A] transition-all relative cursor-pointer"
                        title="Notifications"
                    >
                        <Bell class="w-4 h-4" />
                        <span
                            v-if="notifNonLues > 0"
                            class="absolute -top-1 -right-1 min-w-[18px] h-[18px] bg-red-500 text-white text-[10px] font-bold rounded-full flex items-center justify-center px-1 leading-none"
                        >
                            {{ notifNonLues > 99 ? '99+' : notifNonLues }}
                        </span>
                    </button>
                    <div
                        v-if="showNotifsDropdown"
                        class="absolute right-0 mt-2 w-80 md:w-96 bg-white border border-gray-200 rounded-2xl shadow-xl z-50 overflow-hidden"
                    >
                        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 bg-gray-50">
                            <span class="text-xs font-bold text-gray-900">Notifications</span>
                            <div class="flex items-center gap-2.5">
                                <button
                                    v-if="notifNonLues > 0"
                                    type="button"
                                    @click="marquerToutesLues"
                                    class="text-xs text-[#1B6B4A] hover:underline font-semibold cursor-pointer"
                                >
                                    Tout marquer lu
                                </button>
                                <button
                                    v-if="notifications.length > 0"
                                    type="button"
                                    @click="supprimerToutesNotifs"
                                    class="text-xs text-red-600 hover:underline font-semibold cursor-pointer"
                                >
                                    Tout effacer
                                </button>
                                <a href="/notifications/liste" class="text-xs text-gray-500 hover:text-gray-800 hover:underline font-semibold">
                                    Tout voir
                                </a>
                            </div>
                        </div>
                        <div class="max-h-80 overflow-y-auto divide-y divide-gray-50">
                            <div v-if="notifications.length === 0" class="py-8 text-center text-xs text-gray-400">
                                Aucune notification.
                            </div>
                            <div
                                v-for="notif in notifications"
                                :key="notif.id"
                                @click="marquerLue(notif)"
                                :class="[
                                    'px-4 py-3 cursor-pointer transition-colors',
                                    !notif.lue ? 'bg-[#E8F5EE] hover:bg-[#D6EEE0]' : 'hover:bg-gray-50'
                                ]"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-xs font-bold text-gray-900 truncate">{{ notif.titre }}</p>
                                        <p class="text-[11px] text-gray-600 mt-0.5 line-clamp-2">{{ notif.message }}</p>
                                        <p class="text-[10px] text-gray-400 mt-1">{{ notif.created_at }}</p>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <span v-if="!notif.lue" class="w-2 h-2 bg-[#1B6B4A] rounded-full"></span>
                                        <button
                                            type="button"
                                            @click.stop="supprimerNotif(notif)"
                                            title="Effacer"
                                            class="text-gray-400 hover:text-red-600 p-0.5 rounded cursor-pointer"
                                        >
                                            <X class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Menu Profil déroulant à droite sous la navbar (identique à Admin & Super Admin) -->
                <ProfileDropdown />
            </div>
        </header>

        <!-- Main Body: Sidebar + Content -->
        <div class="flex flex-1 min-w-0">
            <div v-if="showSidebar" class="fixed inset-0 bg-black/40 z-40 lg:hidden" @click="showSidebar = false"></div>
            <aside :class="[
                'w-64 bg-[#EAEBE6] border-r border-gray-300 flex flex-col p-4 shrink-0',
                'fixed inset-y-0 left-0 z-50 transform transition-transform duration-200 lg:static lg:translate-x-0 lg:z-auto',
                showSidebar ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'
            ]">
                <div class="lg:hidden flex items-center justify-between mb-3 pb-3 border-b border-gray-300 shrink-0">
                    <span class="text-xs font-bold text-gray-600 uppercase tracking-wider">Menu</span>
                    <button type="button" class="p-1.5 rounded-lg text-gray-500 hover:bg-[#DFE1DC]" aria-label="Fermer le menu" @click="showSidebar = false">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>
                <nav class="space-y-1.5 flex-1 overflow-y-auto">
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
                        <component :is="item.icon" class="w-4 h-4 shrink-0" />
                        <span>{{ item.label }}</span>
                    </Link>
                </nav>

                <div class="pt-4 border-t border-gray-300 text-center shrink-0 mt-4">
                    <p class="text-[11px] text-gray-500">GestTontine Espace Participant</p>
                </div>
            </aside>

            <main class="flex-1 p-4 sm:p-6 lg:p-8 overflow-y-auto min-w-0">
                <div
                    v-if="isDocumentUnverified"
                    class="mb-6 rounded-2xl border border-amber-300 bg-amber-50 px-5 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
                    role="alert"
                >
                    <div class="flex items-start gap-3">
                        <AlertTriangle class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
                        <div>
                            <p class="text-sm font-bold text-amber-900">Vérification de votre pièce d’identité requise</p>
                            <p class="text-xs text-amber-800 mt-0.5">
                                Votre pièce d’identité n’a pas encore été vérifiée dans cette association. Vous devez finaliser la vérification de vos documents pour accéder pleinement à votre espace membre.
                            </p>
                        </div>
                    </div>
                    <Link
                        href="/membre/profil"
                        class="shrink-0 inline-flex items-center px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition-colors"
                    >
                        Compléter ma vérification
                    </Link>
                </div>
                <slot />
            </main>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import { LayoutDashboard, RefreshCw, Receipt, ShieldCheck, AlertTriangle, Bell, X } from 'lucide-vue-next'
import ProfileDropdown from '@/Components/ProfileDropdown.vue'
import SpaceSwitcher from '@/Components/SpaceSwitcher.vue'

const page = usePage()

const memberAssociation = computed(() => {
    return page.props.auth?.member?.association_nom || null
})

const isDocumentUnverified = computed(() => {
    const status = page.props.auth?.member?.verification_documentaire_statut
    return !!status && status !== 'correspondance_confirmee'
})

const navItems = [
    { href: '/membre/dashboard', label: 'Tableau de bord', icon: LayoutDashboard },
    { href: '/membre/cycles', label: 'Mes cycles', icon: RefreshCw },
    { href: '/membre/paiements', label: 'Historique des paiements', icon: Receipt },
    { href: '/membre/cautions', label: 'Mes cautions', icon: ShieldCheck },
    { href: '/membre/penalites', label: 'Mes pénalités', icon: AlertTriangle },
]

function isActive(href) {
    return page.url === href || page.url.startsWith(href)
}

const navSearch = ref('')
const showSearchDropdown = ref(false)
const showSidebar = ref(false)
const showNotifsDropdown = ref(false)
const notifications = ref([])
const notifNonLues = ref(0)
const notifDropdownRef = ref(null)

const filteredNavItems = computed(() => {
    const q = navSearch.value.trim().toLowerCase()
    if (!q) return []
    return navItems.filter(i => i.label.toLowerCase().includes(q))
})

function selectMenuItem(item) {
    navSearch.value = ''
    showSearchDropdown.value = false
    showSidebar.value = false
    router.visit(item.href)
}

async function fetchNotifications() {
    try {
        const res = await fetch('/notifications', {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
        if (res.ok) {
            const data = await res.json()
            notifications.value = data.notifications || []
            notifNonLues.value = data.non_lues || 0
        }
    } catch (e) {}
}

function toggleNotifs() {
    showNotifsDropdown.value = !showNotifsDropdown.value
    if (showNotifsDropdown.value) fetchNotifications()
}

async function marquerLue(notif) {
    if (!notif.lue) {
        notif.lue = true
        notifNonLues.value = Math.max(0, notifNonLues.value - 1)
        try {
            await fetch(`/notifications/${notif.id}/lue`, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                }
            })
        } catch (e) {}
    }
    if (notif.cycle_id) {
        showNotifsDropdown.value = false
        router.visit(`/membre/cycles/${notif.cycle_id}`)
    }
}

async function marquerToutesLues() {
    notifications.value.forEach(n => { n.lue = true })
    notifNonLues.value = 0
    try {
        await fetch('/notifications/lire-toutes', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            }
        })
    } catch (e) {}
}

async function supprimerNotif(notif) {
    notifications.value = notifications.value.filter(n => n.id !== notif.id)
    if (!notif.lue) notifNonLues.value = Math.max(0, notifNonLues.value - 1)
    try {
        await fetch(`/notifications/${notif.id}`, {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            }
        })
    } catch (e) {}
}

async function supprimerToutesNotifs() {
    notifications.value = []
    notifNonLues.value = 0
    try {
        await fetch('/notifications', {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            }
        })
    } catch (e) {}
}

function handleClickOutside(e) {
    if (notifDropdownRef.value && !notifDropdownRef.value.contains(e.target)) {
        showNotifsDropdown.value = false
    }
    if (!e.target.closest('.relative')) {
        showSearchDropdown.value = false
    }
}

let notifInterval = null
watch(() => page.url, () => { showSidebar.value = false; showNotifsDropdown.value = false; showSearchDropdown.value = false })
onMounted(() => {
    fetchNotifications()
    notifInterval = setInterval(fetchNotifications, 60000)
    document.addEventListener('click', handleClickOutside)
})
onUnmounted(() => {
    if (notifInterval) clearInterval(notifInterval)
    document.removeEventListener('click', handleClickOutside)
})
</script>
