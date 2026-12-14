<template>
    <div class="min-h-screen bg-[#F8F9FA] flex flex-col font-sans">
        <!-- Lot 3 — Bandeau persistant du mode assistance + navbar -->
        <div class="sticky top-0 z-50">
        <div
            v-if="assistanceActive"
            class="bg-amber-500 text-white px-6 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs font-bold shadow-sm"
        >
            <span class="flex flex-wrap items-center gap-2">
                <ShieldCheck class="w-4 h-4 shrink-0" />
                <span>Mode assistance actif sur {{ assistance.association_nom || 'une association' }}</span>
                <span class="px-2 py-0.5 rounded-full bg-white/20 border border-white/30">
                    {{ assistance.active
                        ? (assistance.type_libelle || (assistance.is_read_only ? 'Lecture seule' : 'Assistance complète'))
                        : 'Autorisation expirée' }}
                </span>
                <span v-if="assistance.expires_at" class="font-medium text-amber-50">
                    · expire le {{ formatAssistanceDate(assistance.expires_at) }}
                </span>
                <span v-else-if="assistance.started_at" class="font-medium text-amber-50">
                    · depuis le {{ formatAssistanceDate(assistance.started_at) }}
                </span>
            </span>
            <button
                type="button"
                @click="quitterAssistance"
                class="px-3 py-1 rounded-lg bg-white/20 hover:bg-white/30 border border-white/40 font-bold cursor-pointer"
            >
                Quitter le mode assistance
            </button>
        </div>

        <!-- 1. Top Navbar Identique à celle de l'Admin Association avec Recherche, Notifications et Profil -->
        <header class="h-16 bg-white border-b border-gray-200 px-6 flex items-center justify-between">
            <!-- Logo / Brand Super Admin -->
            <div class="flex items-center gap-6">
                <Link href="/super-admin/dashboard" class="flex items-center gap-2 text-xl font-black text-[#1B6B4A]">
                    <div class="w-8 h-8 rounded-lg bg-[#1B6B4A] text-white flex items-center justify-center font-bold text-xs shadow-xs">
                        SA
                    </div>
                    <div class="flex flex-col">
                        <span class="leading-tight">GestTontine</span>
                        <span class="text-[10px] text-gray-500 font-bold uppercase tracking-wider leading-tight">Super Admin SaaS</span>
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
                            <span class="text-[10px] text-gray-400">{{ item.category || 'Administration SaaS' }}</span>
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
                            <div class="max-h-96 overflow-y-auto divide-y divide-gray-50">
                                <div v-if="notifications.length === 0" class="py-8 text-center text-xs text-gray-400">
                                    Aucune notification système.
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
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </Transition>
                </div>

                <!-- Composant Profil avec Volet à Droite (options modif & déconnexion) -->
                <ProfileDropdown />
            </div>
        </header>
        </div>

        <!-- Main Body: Sidebar + Content -->
        <div class="flex flex-1">
            <aside class="w-64 bg-[#EAEBE6] border-r border-gray-300 flex flex-col justify-between p-4 shrink-0">
                <nav class="space-y-1">
                    <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider px-3 mb-2">Supervision SaaS</p>

                    <Link
                        :href="dashboardItem.href"
                        :class="[
                            'flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs font-bold transition-all',
                            isActive(dashboardItem.href)
                                ? 'bg-[#1B6B4A] text-white shadow-xs'
                                : 'text-gray-700 hover:bg-[#DFE1DC] hover:text-[#1B6B4A]'
                        ]"
                    >
                        <component :is="dashboardItem.icon" class="w-4 h-4 shrink-0" />
                        <span>{{ dashboardItem.label }}</span>
                    </Link>

                    <SidebarMenuGroup
                        v-for="group in menuGroups"
                        :key="group.key"
                        :group="group"
                        :open="!!openGroups[group.key]"
                        @toggle="toggleGroup(group.key)"
                    />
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
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import {
    LayoutDashboard, Building2, Package, CreditCard, KeyRound,
    Users, UserCheck, RefreshCw, Receipt, Wallet, Coins, IdCard, Settings, ScrollText,
    ShieldCheck, UserCog
} from 'lucide-vue-next'
import ProfileDropdown from '@/Components/ProfileDropdown.vue'
import SidebarMenuGroup from '@/Components/SidebarMenuGroup.vue'

const page = usePage()

// Lot 3 — Bandeau du mode assistance.
const assistance = computed(() => page.props.assistance || {})
const assistanceActive = computed(() => !!assistance.value.active || !!assistance.value.context_actif)

function quitterAssistance() {
    if (!confirm("Quitter le mode assistance ? Vous reviendrez à la plateforme et devrez faire une nouvelle demande d'assistance pour revenir sur cette association.")) {
        return
    }

    router.post('/super-admin/assistance/quitter')
}

function formatAssistanceDate(value) {
    if (!value) return ''
    try {
        return new Date(value).toLocaleString('fr-FR', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        })
    } catch {
        return value
    }
}

const dashboardItem = {
    href: '/super-admin/dashboard',
    label: 'Tableau de bord',
    icon: LayoutDashboard,
}

const menuGroups = [
    {
        key: 'pilotage',
        label: 'Pilotage',
        icon: Building2,
        items: [
            { href: '/super-admin/associations', label: 'Associations', icon: Building2 },
            { href: '/super-admin/assistance', label: 'Assistance', icon: ShieldCheck },
            { href: '/super-admin/abonnements', label: 'Abonnements', icon: Package },
            { href: '/super-admin/souscriptions', label: 'Souscriptions', icon: CreditCard },
        ],
    },
    {
        key: 'acces',
        label: 'Accès & utilisateurs',
        icon: Users,
        items: [
            { href: '/super-admin/cles-acces', label: "Clés d'accès", icon: KeyRound },
            { href: '/super-admin/utilisateurs', label: 'Tous les Utilisateurs', icon: Users },
            { href: '/super-admin/membres', label: 'Tous les Membres', icon: UserCheck },
            { href: '/super-admin/super-admins', label: 'Super Administrateurs', icon: UserCog },
        ],
    },
    {
        key: 'activite',
        label: 'Activité',
        icon: RefreshCw,
        items: [
            { href: '/super-admin/cycles', label: 'Tous les Cycles', icon: RefreshCw },
            { href: '/super-admin/paiements', label: 'Tous les Paiements', icon: Receipt },
            { href: '/super-admin/audit-logs', label: "Modifications du système", icon: ScrollText },
        ],
    },
    {
        key: 'configuration',
        label: 'Configuration',
        icon: Settings,
        items: [
            { href: '/super-admin/moyens-paiement', label: 'Moyens de paiement', icon: Wallet },
            { href: '/super-admin/devises', label: 'Devises', icon: Coins },
            { href: '/super-admin/types-pieces', label: 'Types de Pièces', icon: IdCard },
            { href: '/super-admin/roles', label: 'Rôles Utilisateurs', icon: ShieldCheck },
            { href: '/super-admin/parametres', label: 'Paramètres Plateforme', icon: Settings },
        ],
    },
]

const allNavItems = [
    { ...dashboardItem, category: 'Navigation' },
    ...menuGroups.flatMap((group) =>
        group.items.map((item) => ({ ...item, category: group.label }))
    ),
]

function isActive(href) {
    return page.url === href || page.url.startsWith(href)
}

const openGroups = ref({})

const activeGroupKey = computed(() =>
    menuGroups.find((group) => group.items.some((item) => isActive(item.href)))?.key ?? null
)

function isGroupOpen(key) {
    return !!openGroups.value[key]
}

function toggleGroup(key) {
    openGroups.value = { ...openGroups.value, [key]: !isGroupOpen(key) }
}

watch(
    () => [page.url, activeGroupKey.value],
    () => {
        const key = activeGroupKey.value
        if (key && !openGroups.value[key]) {
            openGroups.value = { ...openGroups.value, [key]: true }
        }
    },
    { immediate: true }
)

// Recherche menus
const navSearch = ref('')
const showSearchDropdown = ref(false)

const filteredNavItems = computed(() => {
    if (!navSearch.value.trim()) return []
    const q = navSearch.value.toLowerCase().trim()
    return allNavItems.filter(item =>
        item.label.toLowerCase().includes(q) || item.category.toLowerCase().includes(q)
    )
})

function selectMenuItem(item) {
    showSearchDropdown.value = false
    navSearch.value = ''
    router.visit(item.href)
}

// Notifications
const showNotifDropdown = ref(false)
const notifications = ref([])
const notifNonLues = ref(0)
const notifDropdownRef = ref(null)

async function fetchNotifications() {
    try {
        const res = await fetch('/notifications', {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            }
        })
        if (res.ok) {
            const data = await res.json()
            notifications.value = data.notifications || []
            notifNonLues.value = data.non_lues || 0
        }
    } catch (e) {}
}

function toggleNotifDropdown() {
    showNotifDropdown.value = !showNotifDropdown.value
    if (showNotifDropdown.value) {
        fetchNotifications()
    }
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
    if (!notif.lue) {
        notifNonLues.value = Math.max(0, notifNonLues.value - 1)
    }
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
        showNotifDropdown.value = false
    }
}

let notifInterval = null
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
