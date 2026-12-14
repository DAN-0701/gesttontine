<template>
    <div class="relative" ref="dropdownRef">
        <!-- Bouton Avatar Navbar -->
        <button
            type="button"
            @click.stop="toggleDropdown"
            class="flex items-center gap-2.5 p-1.5 pr-3 rounded-full border border-gray-200 bg-gray-50 hover:bg-white hover:border-[#1B6B4A] transition-all cursor-pointer group"
            title="Mon compte"
        >
            <div class="w-8 h-8 rounded-full bg-[#1B6B4A] text-white flex items-center justify-center font-bold text-xs shadow-xs">
                {{ userInitials }}
            </div>
            <div class="text-left hidden sm:block">
                <p class="text-xs font-bold text-gray-900 group-hover:text-[#1B6B4A] leading-tight">
                    {{ currentUser.name }}
                </p>
                <p class="text-[10px] text-gray-500 capitalize leading-tight">
                    {{ roleLabel }}
                </p>
            </div>
            <svg class="w-3.5 h-3.5 text-gray-400 group-hover:text-[#1B6B4A] transition-transform" :class="{ 'rotate-180': isOpen }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
        </button>

        <!-- Dropdown Panneau aligné à droite juste sous la navbar -->
        <Transition name="dropdown-fade">
            <div
                v-if="isOpen"
                class="absolute right-0 mt-2 w-80 md:w-96 bg-white border border-gray-200 rounded-2xl shadow-2xl z-50 overflow-hidden animate-in fade-in duration-150"
            >
                <!-- En-tête du volet -->
                <div class="px-5 py-4 bg-gradient-to-r from-gray-50 to-white border-b border-gray-100 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-full bg-[#1B6B4A] text-white flex items-center justify-center font-bold text-sm shadow-xs">
                            {{ userInitials }}
                        </div>
                        <div>
                            <h4 class="text-sm font-bold text-gray-900 leading-tight">{{ currentUser.name }}</h4>
                            <p class="text-xs text-gray-500 truncate max-w-[180px]">{{ currentUser.email }}</p>
                        </div>
                    </div>
                    <span
                        :class="[
                            'px-2.5 py-0.5 rounded-full text-[11px] font-bold capitalize',
                            currentUser.role === 'administrateur' || currentUser.is_super_admin
                                ? 'bg-purple-100 text-purple-700'
                                : currentUser.role === 'gestionnaire'
                                ? 'bg-[#155A3E] text-white'
                                : 'bg-blue-100 text-blue-700'
                        ]"
                    >
                        {{ roleLabel }}
                    </span>
                </div>

                <!-- Vue consultation & options (identique pour tous les comptes) -->
                <div class="p-5 space-y-4">
                    <div class="bg-gray-50 rounded-xl p-3.5 space-y-2 border border-gray-100 text-xs">
                        <div class="flex justify-between items-center">
                            <span class="text-gray-400 font-medium">Association</span>
                            <span class="font-semibold text-gray-800">{{ currentUser.association_nom || 'Plateforme SaaS Globale' }}</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-400 font-medium">Statut compte</span>
                            <span class="inline-flex items-center gap-1 font-semibold text-emerald-700">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                Actif
                            </span>
                        </div>
                    </div>

                    <!-- Boutons d'action -->
                    <div class="space-y-2 pt-2 border-t border-gray-100">
                        <Link
                            :href="profilUrl"
                            @click="isOpen = false"
                            class="w-full py-2.5 px-4 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-800 font-bold text-xs transition-colors flex items-center justify-between gap-2 cursor-pointer"
                        >
                            <span class="flex items-center gap-2">
                                <svg class="w-4 h-4 text-[#1B6B4A]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                                <span>Mon profil</span>
                            </span>
                            <svg class="w-3.5 h-3.5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                            </svg>
                        </Link>

                        <Link
                            :href="passwordUrl"
                            @click="isOpen = false"
                            class="w-full py-2.5 px-4 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-800 font-bold text-xs transition-colors flex items-center justify-between gap-2 cursor-pointer"
                        >
                            <span class="flex items-center gap-2">
                                <svg class="w-4 h-4 text-[#1B6B4A]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                                </svg>
                                <span>Changer mon mot de passe</span>
                            </span>
                            <svg class="w-3.5 h-3.5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                            </svg>
                        </Link>

                        <div class="pt-1 border-t border-gray-100">
                            <button
                                type="button"
                                @click="handleLogout"
                                :disabled="isLoggingOut"
                                class="w-full py-2.5 px-4 rounded-xl border border-red-200 text-red-600 hover:bg-red-50 font-bold text-xs transition-colors disabled:opacity-50 flex items-center justify-center gap-2 cursor-pointer"
                            >
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                </svg>
                                <span>{{ isLoggingOut ? 'Déconnexion...' : 'Se déconnecter' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>

<script setup>
import { computed, ref, onMounted, onUnmounted } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'

const page = usePage()

const isMember = computed(() => {
    return !page.props.auth?.user && !!page.props.auth?.member
})

const currentUser = computed(() => {
    if (page.props.auth?.user) {
        return page.props.auth.user
    }
    if (page.props.auth?.member) {
        return page.props.auth.member
    }
    return {
        id: null,
        name: 'Utilisateur',
        email: '',
        role: null,
        is_super_admin: false,
    }
})

const roleLabel = computed(() => {
    if (isMember.value) {
        const statut = currentUser.value.statut
        return statut ? `Membre · ${statut}` : 'Membre'
    }
    if (currentUser.value.is_super_admin) return 'Super Administrateur'
    if (currentUser.value.role === 'administrateur') return 'Administrateur'
    if (currentUser.value.role === 'gestionnaire') return 'Gestionnaire'
    return currentUser.value.role || 'Utilisateur'
})

const profilUrl = computed(() => (isMember.value ? '/membre/profil' : '/profil'))
const passwordUrl = computed(() => (isMember.value ? '/membre/profil?section=password' : '/profil?section=password'))

const userInitials = computed(() => {
    const name = currentUser.value.name || 'U'
    const parts = name.trim().split(' ')
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase()
    }
    return name.slice(0, 2).toUpperCase()
})

const isOpen = ref(false)
const isLoggingOut = ref(false)
const dropdownRef = ref(null)

function toggleDropdown() {
    isOpen.value = !isOpen.value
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
        window.location.href = '/login'
    }
}

function handleClickOutside(e) {
    if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
        isOpen.value = false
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
    transform: translateY(-8px);
}
</style>
