<template>
    <div class="min-h-screen bg-[#F8F9FA] flex flex-col">
        <!-- Barre de progression globale requêtes POST/PUT/DELETE -->
        <ProgressBar />

        <!-- Bandeau persistant Mode Administration Association + navbar -->
        <div class="sticky top-0 z-50">
        <div
            v-if="adminAssocActive"
            class="bg-[#1B6B4A] text-white px-6 py-2.5 flex flex-wrap items-center justify-between gap-3 text-xs font-bold shadow-sm border-b border-emerald-800/40"
        >
            <div class="flex flex-wrap items-center gap-2">
                <ShieldCheck class="w-4 h-4 shrink-0" />
                <span>Mode Administration Association</span>
                <span class="px-2.5 py-0.5 rounded-full bg-white/20 border border-white/30">
                    Association active : {{ adminAssoc.association_nom || '—' }}
                </span>
                <span class="font-medium text-emerald-100">
                    Toutes les actions réalisées seront enregistrées au nom du Super Administrateur.
                </span>
            </div>
            <div class="flex items-center gap-2">
                <select
                    v-if="adminAssoc.associations && adminAssoc.associations.length"
                    :value="adminAssoc.association_id"
                    @change="changerAssociation($event.target.value)"
                    class="px-2.5 py-1 rounded-lg bg-white text-gray-900 text-xs font-semibold focus:outline-none cursor-pointer"
                >
                    <option v-for="a in adminAssoc.associations" :key="a.id" :value="a.id">
                        {{ a.nom }}
                    </option>
                </select>
                <button
                    type="button"
                    @click="quitterAdminAssoc"
                    class="px-3 py-1 rounded-lg bg-white/15 hover:bg-white/25 border border-white/30 font-bold cursor-pointer"
                >
                    Quitter vers Super Admin
                </button>
            </div>
        </div>

        <!-- 1. Top Navbar -->
        <header class="h-16 bg-white border-b border-gray-200 px-4 sm:px-6 flex items-center justify-between gap-3">
            <!-- Logo / Brand & Titre -->
            <div class="flex items-center gap-3 sm:gap-6 min-w-0">
                <button
                    type="button"
                    class="lg:hidden inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 bg-gray-50 text-gray-600 hover:bg-white hover:text-[#1B6B4A]"
                    aria-label="Ouvrir le menu"
                    @click="showSidebar = true"
                >
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
                </button>
                <Link :href="currentUser.home_path || '/dashboard'" class="flex items-center gap-2 text-xl font-bold text-[#1B6B4A]">
                    <img v-if="page.props.appLogo" :src="page.props.appLogo" alt="Logo" class="w-8 h-8 rounded-lg object-contain" />
                    <svg v-else class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <div class="flex flex-col">
                        <span class="leading-tight">{{ page.props.appName || 'Tontine' }}</span>
                        <span v-if="currentUser.association_nom" class="text-[10px] text-gray-500 font-semibold leading-tight">{{ currentUser.association_nom }}</span>
                    </div>
                </Link>

                <!-- Champ de recherche menus Navbar (Demande 2) -->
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
                        placeholder="Rechercher un menu ou une action..."
                        class="w-full pl-9 pr-4 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:bg-white transition-all"
                    />

                    <!-- Dropdown résultats de recherche menus -->
                    <div
                        v-if="showSearchDropdown && filteredMenuItems.length > 0"
                        class="absolute left-0 right-0 mt-1.5 bg-white border border-gray-100 rounded-xl shadow-lg z-50 py-1 overflow-hidden animate-in fade-in duration-100"
                    >
                        <button
                            v-for="item in filteredMenuItems"
                            :key="item.href"
                            type="button"
                            @click="selectMenuItem(item)"
                            class="w-full text-left px-4 py-2.5 text-xs text-gray-700 hover:bg-[#E8F0EC] hover:text-[#1B6B4A] flex items-center justify-between transition-colors"
                        >
                            <span class="font-semibold">{{ item.label }}</span>
                            <span class="text-[10px] text-gray-400 capitalize">{{ item.category || 'Navigation' }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Partie Droite: Notifications + Profil utilisateur -->
            <div class="flex items-center gap-3">

                <!-- Cloche Notifications (Demande 3) -->
                <div class="relative" ref="notifDropdownRef">
                    <button
                        type="button"
                        @click="toggleNotifDropdown"
                        class="relative p-2 rounded-full border border-gray-200 bg-gray-50 hover:bg-white hover:border-[#1B6B4A] transition-all cursor-pointer"
                        title="Notifications"
                    >
                        <svg class="w-5 h-5 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                        <!-- Badge compteur non lues -->
                        <span
                            v-if="notifNonLues > 0"
                            class="absolute -top-1 -right-1 min-w-[18px] h-[18px] bg-red-500 text-white text-[10px] font-bold rounded-full flex items-center justify-center px-1 leading-none"
                        >
                            {{ notifNonLues > 99 ? '99+' : notifNonLues }}
                        </span>
                    </button>

                    <!-- Dropdown notifications -->
                    <Transition name="dropdown-fade">
                        <div
                            v-if="showNotifDropdown"
                            class="absolute right-0 mt-2 w-96 bg-white border border-gray-100 rounded-2xl shadow-xl z-50 overflow-hidden"
                        >
                            <!-- Header dropdown -->
                            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                                <span class="text-sm font-bold text-gray-900">Notifications</span>
                                <div class="flex items-center gap-3">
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

                            <!-- Liste notifications -->
                            <div class="max-h-96 overflow-y-auto divide-y divide-gray-50">
                                <div
                                    v-if="notifications.length === 0"
                                    class="py-10 text-center text-sm text-gray-400"
                                >
                                    <svg class="w-8 h-8 mx-auto text-gray-300 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                                    </svg>
                                    Aucune notification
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
                                    <div class="flex items-start gap-3">
                                        <!-- Icône type -->
                                        <div :class="[
                                            'mt-0.5 w-8 h-8 rounded-full flex items-center justify-center shrink-0',
                                            notif.type === 'cycle_demarre' ? 'bg-green-100'
                                            : notif.type === 'tour_ouvert' ? 'bg-blue-100'
                                            : notif.type === 'tour_cloture' ? 'bg-orange-100'
                                            : 'bg-gray-100'
                                        ]">
                                            <svg v-if="notif.type === 'cycle_demarre'" class="w-4 h-4 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                            <svg v-else-if="notif.type === 'tour_ouvert'" class="w-4 h-4 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                            </svg>
                                            <svg v-else-if="notif.type === 'cycle_termine'" class="w-4 h-4 text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                            <svg v-else class="w-4 h-4 text-orange-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center justify-between gap-2">
                                                <p class="text-xs font-bold text-gray-900 truncate">{{ notif.titre }}</p>
                                                <div class="flex items-center gap-1.5 shrink-0">
                                                    <span v-if="!notif.lue" class="w-2 h-2 bg-[#1B6B4A] rounded-full"></span>
                                                    <button
                                                        type="button"
                                                        @click.stop="supprimerNotif(notif)"
                                                        title="Effacer cette notification"
                                                        class="text-gray-400 hover:text-red-600 p-0.5 rounded transition-colors cursor-pointer"
                                                    >
                                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                        </svg>
                                                    </button>
                                                </div>
                                            </div>
                                            <p class="text-[11px] text-gray-500 mt-0.5 line-clamp-2">{{ notif.message }}</p>
                                            <p class="text-[10px] text-gray-400 mt-1">{{ notif.created_at }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </Transition>
                </div>

                <!-- Volet Profil à Droite (options modif & déconnexion) -->
                <ProfileDropdown />
            </div>
        </header>
        </div>

        <div class="flex flex-1 min-w-0">
            <div v-if="showSidebar" class="fixed inset-0 bg-black/40 z-40 lg:hidden" @click="showSidebar = false"></div>
            <!-- 2. Sidebar Navigation (Demande 5: zone un peu plus foncée bg-[#EAEBE6]) -->
            <aside :class="[
                'w-60 bg-[#EAEBE6] border-r border-gray-300 flex flex-col justify-between p-4 shrink-0',
                'fixed inset-y-0 left-0 z-50 transform transition-transform duration-200 lg:static lg:translate-x-0 lg:z-auto',
                showSidebar ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'
            ]">
                <div class="lg:hidden flex items-center justify-between mb-3 pb-3 border-b border-gray-300 shrink-0">
                    <span class="text-xs font-bold text-gray-600 uppercase tracking-wider">Menu</span>
                    <button type="button" class="p-1.5 rounded-lg text-gray-500 hover:bg-[#DFE1DC] cursor-pointer" aria-label="Fermer le menu" @click="showSidebar = false">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>
                <div class="space-y-6 flex-1 overflow-y-auto">
                    <div>
                        <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider px-3 mb-2">
                            Menu principal
                        </p>
                        <nav class="space-y-1">
                            <Link
                                v-if="showDashboard"
                                :href="dashboardItem.href"
                                :class="[
                                    'flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-all',
                                    isActive(dashboardItem.href)
                                        ? 'bg-[#1B6B4A] text-white shadow-xs'
                                        : 'text-gray-700 hover:bg-[#DFE1DC] hover:text-[#1B6B4A]'
                                ]"
                            >
                                <component :is="dashboardItem.icon" class="w-5 h-5 shrink-0" />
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
                    </div>
                </div>

                <!-- Bas de la barre latérale -->
                <div class="pt-4 border-t border-gray-300/80">
                    <p class="text-[11px] text-gray-500 text-center">
                        Tontine v2.0 · Modules Nwidart
                    </p>
                </div>
            </aside>

            <!-- 3. Zone de contenu principal -->
            <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 overflow-y-auto">
                <!-- Notifications Flash Messages (Succès / Erreur) -->
                <div v-if="$page.props.flash?.success" class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-sm font-medium text-emerald-800 flex items-start justify-between shadow-2xs animate-in fade-in duration-200">
                    <div class="flex items-center gap-2.5">
                        <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>{{ $page.props.flash.success }}</span>
                    </div>
                    <button type="button" @click="$page.props.flash.success = null" class="text-emerald-500 hover:text-emerald-700 text-lg leading-none cursor-pointer">&times;</button>
                </div>

                <div v-if="$page.props.flash?.error" class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-sm font-medium text-red-800 flex items-start justify-between shadow-2xs animate-in fade-in duration-200">
                    <div class="flex items-center gap-2.5">
                        <svg class="w-5 h-5 text-red-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>{{ $page.props.flash.error }}</span>
                    </div>
                    <button type="button" @click="$page.props.flash.error = null" class="text-red-500 hover:text-red-700 text-lg leading-none cursor-pointer">&times;</button>
                </div>

                <slot />
            </main>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { Link, router, usePage, useForm } from '@inertiajs/vue3'
import {
    LayoutDashboard,
    Users,
    RefreshCw,
    Gavel,
    UserCog,
    Wallet,
    ShieldCheck,
    Tags,
    IdCard,
    CalendarClock,
    Coins,
    Building2,
    Settings,
    Scale,
    CreditCard,
    History,
} from 'lucide-vue-next'
import ProgressBar from '@/Components/ProgressBar.vue'
import ProfileDropdown from '@/Components/ProfileDropdown.vue'
import SidebarMenuGroup from '@/Components/SidebarMenuGroup.vue'

const page = usePage()

// Bandeau Mode Administration Association (Super Administrateur).
const adminAssoc = computed(() => page.props.adminAssociation || {})
const adminAssocActive = computed(() => !!adminAssoc.value.active)

function changerAssociation(associationId) {
    if (!associationId) return
    router.post('/super-admin/administration-association/selectionner', {
        association_id: Number(associationId),
    })
}

function quitterAdminAssoc() {
    router.post('/super-admin/administration-association/quitter')
}

const currentUser = computed(() => {
    if (page.props.auth?.user) {
        return page.props.auth.user
    }
    return {
        id: 1,
        name: 'Aya Konan',
        email: 'aya.konan@mail.ci',
        role: 'gestionnaire',
    }
})

const userInitials = computed(() => {
    const name = currentUser.value.name || 'U'
    const parts = name.split(' ')
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase()
    }
    return name.slice(0, 2).toUpperCase()
})

const dashboardItem = {
    href: '/dashboard',
    label: 'Tableau de bord',
    icon: LayoutDashboard,
}

const isAdmin = computed(() =>
    currentUser.value.role === 'administrateur'
    || currentUser.value.is_association_admin
    || currentUser.value.is_super_admin
)

const showDashboard = computed(() => true)

const menuGroups = computed(() => {
    const userPerms = page.props.auth?.user?.permissions || {}
    const admin = isAdmin.value
    const groups = []

    // Gestion : opérations quotidiennes de l'association
    const gestion = []
    if (admin || userPerms.voir_membres || userPerms.creer_membre || userPerms.consulter) {
        gestion.push({ href: '/membres', label: 'Membres', icon: Users })
    }
    if (admin || userPerms.voir_cycles || userPerms.creer_cycle || userPerms.demarrer_cycle || userPerms.consulter) {
        gestion.push({ href: '/cycles', label: 'Cycles', icon: RefreshCw })
    }
    if (admin || userPerms['penalite.consulter']) {
        gestion.push({ href: '/penalites', label: 'Pénalités', icon: Gavel })
    }
    if (gestion.length > 0) {
        groups.push({ key: 'gestion', label: 'Gestion', icon: Users, items: gestion })
    }

    // Administration : utilisateurs et paramètres de l'association
    const administration = []
    if (admin || userPerms.voir_utilisateurs || userPerms.creer_utilisateur) {
        administration.push({ href: '/utilisateurs', label: 'Utilisateurs', icon: UserCog })
    }
    if (admin || userPerms.voir_moyens_paiement || userPerms.consulter_moyens_paiement) {
        administration.push({ href: '/administration/moyens-paiement', label: 'Moyens de paiement', icon: Wallet })
    }
    if (admin || userPerms.voir_roles) {
        administration.push({ href: '/administration/roles', label: 'Rôles & Droits', icon: ShieldCheck })
    }
    if (admin || userPerms.voir_statuts_membres) {
        administration.push({ href: '/administration/statuts-membres', label: 'Statuts Membres', icon: Tags })
    }
    if (admin || userPerms.voir_types_pieces || userPerms.creer_type_piece || userPerms.modifier_type_piece || userPerms.activer_type_piece || userPerms.desactiver_type_piece || userPerms.supprimer_type_piece) {
        administration.push({ href: '/administration/types-pieces', label: 'Types de Pièces', icon: IdCard })
    }
    if (admin || userPerms.voir_periodicites) {
        administration.push({ href: '/administration/periodicites', label: 'Périodicités', icon: CalendarClock })
    }
    if (admin || userPerms.voir_devises) {
        administration.push({ href: '/administration/devises', label: 'Devises', icon: Coins })
    }
    if (admin || userPerms.voir_cautions) {
        administration.push({ href: '/administration/modeles-cautions', label: 'Modèles de cautions', icon: ShieldCheck })
    }
    if (admin || userPerms.voir_charte || userPerms.gerer_charte || userPerms.telecharger_documents_charte) {
        administration.push({ href: '/administration/charte', label: 'Charte & Organisation', icon: Building2 })
    }
    if (admin || userPerms.voir_abonnement) {
        administration.push({ href: '/mon-abonnement', label: 'Mon abonnement', icon: CreditCard })
    }
    if (admin || userPerms.voir_journal_audit) {
        administration.push({ href: '/administration/audit-logs', label: 'Modifications du système', icon: History })
    }
    if (administration.length > 0) {
        groups.push({ key: 'administration', label: 'Administration', icon: ShieldCheck, items: administration })
    }

    // Paramétrage des pénalités : catalogue et règles
    const penalites = []
    if (admin || userPerms['parametre_penalite.gerer'] || userPerms.voir_parametres_penalites || userPerms.creer_parametre_penalite || userPerms.modifier_parametre_penalite || userPerms.activer_parametre_penalite || userPerms.desactiver_parametre_penalite || userPerms.supprimer_parametre_penalite) {
        penalites.push({ href: '/administration/parametres-penalites', label: 'Paramètres Pénalités', icon: Settings })
    }
    if (admin || userPerms['regle_penalite.gerer'] || userPerms.voir_regles_penalites || userPerms.creer_regle_penalite || userPerms.modifier_regle_penalite || userPerms.activer_regle_penalite || userPerms.desactiver_regle_penalite) {
        penalites.push({ href: '/administration/penalites-regles', label: 'Règles Pénalités', icon: Scale })
    }
    if (penalites.length > 0) {
        groups.push({ key: 'penalites-config', label: 'Paramètres des pénalités', icon: Gavel, items: penalites })
    }

    return groups
})

const allMenuItems = computed(() => [
    { ...dashboardItem, category: 'Navigation' },
    ...menuGroups.value.flatMap((group) =>
        group.items.map((item) => ({ ...item, category: group.label }))
    ),
])

const openGroups = ref({})
const showSidebar = ref(false)

const activeGroupKey = computed(() =>
    menuGroups.value.find((group) => group.items.some((item) => isActive(item.href)))?.key ?? null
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
        showSidebar.value = false
        const key = activeGroupKey.value
        if (key && !openGroups.value[key]) {
            openGroups.value = { ...openGroups.value, [key]: true }
        }
    },
    { immediate: true }
)

function isActive(href) {
    const url = page.url
    if (href === '/dashboard') return url === '/dashboard' || url.startsWith('/dashboard')
    return url.startsWith(href)
}

// Recherche dans la Navbar (Demande 2)
const navSearch = ref('')
const showSearchDropdown = ref(false)

const filteredMenuItems = computed(() => {
    if (!navSearch.value.trim()) return []
    const q = navSearch.value.toLowerCase().trim()
    return allMenuItems.value.filter(item =>
        item.label.toLowerCase().includes(q) || (item.category && item.category.toLowerCase().includes(q))
    )
})

function selectMenuItem(item) {
    showSearchDropdown.value = false
    navSearch.value = ''
    router.visit(item.href)
}

// Profil & Modal
const showProfileModal = ref(false)
const isEditingProfile = ref(false)
const isLoggingOut = ref(false)

const profileForm = useForm({
    name: '',
    email: '',
    password: '',
})

function startEditProfile() {
    profileForm.name = currentUser.value.name
    profileForm.email = currentUser.value.email
    profileForm.password = ''
    isEditingProfile.value = true
}

function submitProfileUpdate() {
    profileForm.post(`/users/${currentUser.value.id}/updateall`, {
        onSuccess: () => {
            showProfileModal.value = false
            isEditingProfile.value = false
            window.location.href = '/'
        }
    })
}

async function handleLogout() {
    isLoggingOut.value = true
    try {
        await fetch('/logout', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            }
        })
    } catch (e) {
    } finally {
        isLoggingOut.value = false
        window.location.href = '/'
    }
}

// ======================================================
// Notifications (Demande 3 — cloche navbar)
// ======================================================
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
    // Si la notification concerne un cycle, naviguer dessus
    if (notif.cycle_id) {
        showNotifDropdown.value = false
        router.visit(`/cycles/${notif.cycle_id}`)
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

// Fermer le dropdown notifications si clic en dehors
function handleClickOutsideNotif(e) {
    if (notifDropdownRef.value && !notifDropdownRef.value.contains(e.target)) {
        showNotifDropdown.value = false
    }
}

// Polling des notifications toutes les 60 secondes
let notifInterval = null
onMounted(() => {
    fetchNotifications()
    notifInterval = setInterval(fetchNotifications, 60000)
    document.addEventListener('click', handleClickOutsideNotif)
})
onUnmounted(() => {
    if (notifInterval) clearInterval(notifInterval)
    document.removeEventListener('click', handleClickOutsideNotif)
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
