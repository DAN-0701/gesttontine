<template>
    <div class="min-h-screen bg-[#F8F9FA] flex flex-col font-sans">
        <!-- Bandeau persistant Mode Administration Association + navbar -->
        <div class="sticky top-0 z-50">
        <div
            v-if="adminAssocActive"
            class="bg-[#1B6B4A] text-white px-6 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs font-bold shadow-sm border-b border-emerald-800/40"
        >
            <span class="flex flex-wrap items-center gap-2">
                <ShieldCheck class="w-4 h-4 shrink-0" />
                <span>Mode Administration Association · Association active : <strong>{{ adminAssoc.association_nom }}</strong></span>
                <span class="font-medium text-emerald-100">
                    — Toutes les actions réalisées seront enregistrées au nom du {{ adminAssoc.role_label || 'Super Administrateur' }}.
                </span>
            </span>
            <div class="flex items-center gap-2">
                <Link
                    href="/dashboard"
                    class="px-3 py-1 rounded-lg bg-white text-[#1B6B4A] hover:bg-emerald-50 font-bold"
                >
                    Ouvrir l'espace association
                </Link>
                <button
                    type="button"
                    @click="quitterAdminAssoc"
                    class="px-3 py-1 rounded-lg bg-white/15 hover:bg-white/25 border border-white/30 font-bold cursor-pointer"
                >
                    Quitter vers {{ adminAssoc.return_label || 'Super Admin' }}
                </button>
            </div>
        </div>

        <!-- 1. Top Navbar Identique à celle de l'Admin Association avec Recherche, Notifications et Profil -->
        <header class="h-16 bg-white border-b border-gray-200 px-4 sm:px-6 flex items-center justify-between gap-3">
            <!-- Logo / Brand Super Admin -->
            <div class="flex items-center gap-3 sm:gap-6 min-w-0">
                <button
                    type="button"
                    class="lg:hidden inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 bg-gray-50 text-gray-600 hover:bg-white hover:text-[#1B6B4A]"
                    aria-label="Ouvrir le menu"
                    @click="showSidebar = true"
                >
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
                </button>
                <Link :href="currentUser.home_path || '/super-admin/dashboard'" class="flex items-center gap-2 text-lg sm:text-xl font-black text-[#1B6B4A] min-w-0">
                    <img v-if="page.props.appLogo" :src="page.props.appLogo" alt="Logo" class="w-8 h-8 rounded-lg object-contain bg-white border border-gray-100" />
                    <div v-else class="w-8 h-8 rounded-lg bg-[#1B6B4A] text-white flex items-center justify-center font-bold text-xs shadow-xs">
                        {{ isSuperAdminUser ? 'SA' : 'AP' }}
                    </div>
                    <div class="flex flex-col">
                        <span class="leading-tight">{{ page.props.appName || 'GestTontine' }}</span>
                        <span class="text-[10px] text-gray-500 font-bold uppercase tracking-wider leading-tight">{{ isSuperAdminUser ? 'Super Admin' : 'Admin Plateforme' }}</span>
                    </div>
                </Link>

                <!-- Champ de recherche menus Navbar -->
                <div class="relative hidden md:block w-72 md:w-96">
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
                            <span class="text-[10px] text-gray-400">{{ item.category || 'Administration' }}</span>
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
                                    <a href="/super-admin/notifications" class="text-xs text-gray-500 hover:text-gray-800 hover:underline font-semibold">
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
                <nav class="space-y-1 flex-1 overflow-y-auto">
                    <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider px-3 mb-2">Supervision</p>

                    <Link
                        v-if="dashboardNavItem"
                        :href="dashboardNavItem.href"
                        :class="[
                            'flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-all',
                            isActive(dashboardNavItem.href)
                                ? 'bg-[#1B6B4A] text-white shadow-xs'
                                : 'text-gray-700 hover:bg-[#DFE1DC] hover:text-[#1B6B4A]'
                        ]"
                    >
                        <LayoutDashboard class="w-5 h-5 shrink-0" />
                        <span>{{ dashboardNavItem.label }}</span>
                    </Link>

                    <SidebarMenuGroup
                        v-for="group in visibleSidebarGroups"
                        :key="group.key"
                        :group="group"
                        :open="!!openGroups[group.key]"
                        @toggle="toggleGroup(group.key)"
                    />
                </nav>

                <div class="pt-4 border-t border-gray-300 text-center">
                    <p class="text-[11px] text-gray-500 font-medium">Plateforme Globale</p>
                </div>
            </aside>

            <main class="flex-1 p-4 sm:p-6 lg:p-8 overflow-y-auto min-w-0">
                <slot />
            </main>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import {
    LayoutDashboard, Building2, Package, CreditCard, KeyRound,
    Users, UserCheck, RefreshCw, Receipt, Wallet, Coins, IdCard, Settings, ScrollText,
    ShieldCheck, UserCog, Wrench
} from 'lucide-vue-next'
import ProfileDropdown from '@/Components/ProfileDropdown.vue'
import SidebarMenuGroup from '@/Components/SidebarMenuGroup.vue'

const page = usePage()

// Bandeau Administration Association.
const adminAssoc = computed(() => page.props.adminAssociation || {})
const adminAssocActive = computed(() => !!adminAssoc.value.active)

function quitterAdminAssoc() {
    router.post('/super-admin/administration-association/quitter')
}

const currentUser = computed(() => page.props.auth?.user || {})
const isSuperAdminUser = computed(() => !!currentUser.value.is_super_admin)
const userPermissions = computed(() => currentUser.value.permissions || {})

function hasPermission(permission) {
    const perms = userPermissions.value
    if (Array.isArray(perms)) {
        return perms.includes(permission)
    }
    return !!perms[permission]
}

function canAccessItem(item) {
    if (isSuperAdminUser.value) {
        return true
    }
    if (item.superAdminOnly) {
        return false
    }
    if (!item.permissions || item.permissions.length === 0) {
        return true
    }
    return item.permissions.some((p) => hasPermission(p))
}

const dashboardItem = {
    href: '/super-admin/dashboard',
    label: 'Tableau de bord',
    icon: LayoutDashboard,
    permissions: ['consulter_statistiques_plateforme'],
}

const canSeeDashboard = computed(() => canAccessItem(dashboardItem))

const menuGroups = [
    {
        key: 'pilotage',
        label: 'Pilotage',
        icon: Building2,
        items: [
            { href: '/super-admin/associations', label: 'Associations', icon: Building2, permissions: ['gerer_associations_plateforme'] },
            { href: '/super-admin/administration-association', label: 'Administration des associations', icon: ShieldCheck, permissions: ['administrer_associations_plateforme', 'gerer_associations_plateforme'] },
            { href: '/super-admin/abonnements', label: 'Abonnements', icon: Package, permissions: ['gerer_abonnements_plateforme'] },
            { href: '/super-admin/souscriptions', label: 'Souscriptions', icon: CreditCard, permissions: ['gerer_souscriptions_plateforme', 'gerer_abonnements_plateforme'] },
        ],
    },
    {
        key: 'acces-utilisateurs',
        label: 'Accès utilisateurs',
        icon: Users,
        items: [
            { href: '/super-admin/utilisateurs', label: 'Utilisateurs des associations', icon: Users, permissions: ['gerer_comptes_plateforme'] },
            { href: '/super-admin/membres', label: 'Membres des associations', icon: UserCheck, permissions: ['consulter_membres_plateforme', 'gerer_associations_plateforme', 'consulter_statistiques_plateforme'] },
            { href: '/super-admin/cles-acces', label: "Clés d'accès", icon: KeyRound, permissions: ['gerer_cles_acces_plateforme', 'gerer_associations_plateforme'] },
            { href: '/super-admin/super-admins', label: 'Super administrateurs', icon: UserCog, superAdminOnly: true },
            { href: '/super-admin/platform-admins', label: 'Administrateurs plateforme', icon: ShieldCheck, superAdminOnly: true },
        ],
    },
    {
        key: 'activites',
        label: 'Activités',
        icon: RefreshCw,
        items: [
            { href: '/super-admin/cycles', label: 'Cycles et tours', icon: RefreshCw, permissions: ['consulter_cycles_plateforme', 'gerer_associations_plateforme', 'consulter_statistiques_plateforme'] },
            { href: '/super-admin/paiements', label: 'Cotisations', icon: Receipt, permissions: ['consulter_cotisations_plateforme', 'gerer_associations_plateforme', 'consulter_statistiques_plateforme'] },
            { href: '/super-admin/cautions-penalites', label: 'Cautions et pénalités', icon: Wallet, permissions: ['consulter_cautions_penalites_plateforme', 'gerer_associations_plateforme', 'consulter_statistiques_plateforme'] },
        ],
    },
    {
        key: 'configuration',
        label: 'Configuration',
        icon: Settings,
        items: [
            { href: '/super-admin/moyens-paiement', label: 'Moyens de paiement', icon: Wallet, permissions: ['gerer_moyens_paiement_plateforme'] },
            { href: '/super-admin/devises', label: 'Devises', icon: Coins, permissions: ['gerer_devises_plateforme'] },
            { href: '/super-admin/types-pieces', label: 'Types de pièces', icon: IdCard, permissions: ['gerer_types_pieces_plateforme'] },
            { href: '/super-admin/roles', label: 'Rôles utilisateurs', icon: ShieldCheck, permissions: ['gerer_roles_plateforme'] },
            { href: '/super-admin/parametres/penalites', label: 'Pénalités', icon: Settings, permissions: ['gerer_penalites_config_plateforme'] },
            { href: '/super-admin/parametres/statuts-membres', label: 'Statuts des membres', icon: Users, permissions: ['gerer_statuts_membres_plateforme'] },
            { href: '/super-admin/parametres/statuts-utilisateurs', label: 'Statuts des utilisateurs', icon: UserCheck, permissions: ['gerer_statuts_utilisateurs_plateforme'] },
            { href: '/super-admin/parametres/periodicites', label: 'Périodicités', icon: RefreshCw, permissions: ['gerer_periodicites_plateforme'] },
            { href: '/super-admin/parametres', label: 'Paramètres plateforme', icon: Settings, permissions: ['gerer_parametres_plateforme'] },
            { href: '/super-admin/configuration-app', label: "Configuration de l'application", icon: Wrench, permissions: ['gerer_configuration_app_plateforme'] },
            { href: '/super-admin/securite-comptes-emails', label: 'Sécurité des comptes et emails', icon: ShieldCheck, permissions: ['gerer_securite_emails_plateforme'] },
        ],
    },
    {
        key: 'securite-audit',
        label: 'Sécurité et audit',
        icon: ScrollText,
        items: [
            { href: '/super-admin/audit-logs', label: "Journal d'audit", icon: ScrollText, permissions: ['consulter_audit_plateforme'] },
            { href: '/super-admin/historique-interventions', label: 'Historique des interventions', icon: ScrollText, permissions: ['consulter_interventions_plateforme', 'consulter_audit_plateforme'] },
            { href: '/super-admin/restrictions-securite', label: 'Restrictions de sécurité', icon: ShieldCheck, permissions: ['consulter_restrictions_securite_plateforme', 'consulter_audit_plateforme'] },
        ],
    },
]
const iconesParCle = {
    'tableau-de-bord': LayoutDashboard,
    pilotage: Building2,
    'acces-utilisateurs': Users,
    activites: RefreshCw,
    configuration: Settings,
    'securite-audit': ScrollText,
}
const iconesParHref = {
    '/super-admin/dashboard': LayoutDashboard,
    ...Object.fromEntries(menuGroups.flatMap((g) => g.items.map((i) => [i.href, i.icon]))),
}

// La navigation est calculee cote serveur selon les permissions effectives ;
// le layout ne fait que l'afficher avec ses icones (aucun menu non autorise).
const visibleMenuGroups = computed(() => {
    const serveur = page.props.platformNavigation
    if (Array.isArray(serveur) && serveur.length > 0) {
        return serveur.map((group) => ({
            ...group,
            icon: iconesParCle[group.key] || Settings,
            items: group.items.map((item) => ({ ...item, icon: iconesParHref[item.href] || Settings })),
        }))
    }
    return [
        ...(canSeeDashboard.value ? [{ key: 'tableau-de-bord', label: 'Tableau de bord', icon: LayoutDashboard, items: [dashboardItem] }] : []),
        ...menuGroups
            .map((group) => ({ ...group, items: group.items.filter(canAccessItem) }))
            .filter((group) => group.items.length > 0),
    ]
})

const dashboardNavItem = computed(() => {
    const dashGroup = visibleMenuGroups.value.find((g) => g.key === 'tableau-de-bord')
    return dashGroup?.items?.[0] || null
})

const visibleSidebarGroups = computed(() =>
    visibleMenuGroups.value.filter((g) => g.key !== 'tableau-de-bord')
)

const allNavItems = computed(() =>
    visibleMenuGroups.value.flatMap((group) =>
        group.items.map((item) => ({ ...item, category: group.label }))
    ),
)

function isActive(href) {
    if (href === '/super-admin/parametres') {
        return page.url === href
    }

    return page.url === href || page.url.startsWith(`${href}/`)
}

const openGroups = ref({})
const showSidebar = ref(false)

function isGroupOpen(key) {
    return !!openGroups.value[key]
}

function toggleGroup(key) {
    openGroups.value = { ...openGroups.value, [key]: !isGroupOpen(key) }
}

watch(
    () => page.url,
    () => {
        showSidebar.value = false
    }
)

// Recherche menus
const navSearch = ref('')
const showSearchDropdown = ref(false)

const filteredNavItems = computed(() => {
    if (!navSearch.value.trim()) return []
    const q = navSearch.value.toLowerCase().trim()
    return allNavItems.value.filter(item =>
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

