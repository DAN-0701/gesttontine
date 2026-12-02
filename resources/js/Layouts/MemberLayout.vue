<template>
    <div class="min-h-screen bg-[#F5F5F0] flex flex-col font-sans">
        <!-- 1. Top Navbar -->
        <header class="h-16 bg-white border-b border-gray-200 px-6 flex items-center justify-between sticky top-0 z-40">
            <!-- Brand & Espace Membre -->
            <div class="flex items-center gap-4">
                <Link href="/membre/dashboard" class="flex items-center gap-2 text-xl font-bold text-[#1B6B4A]">
                    <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>GestTontine</span>
                </Link>
                <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-800 text-xs font-bold border border-emerald-200">
                    Espace Membre
                </span>
            </div>

            <!-- Recherche & Profil -->
            <div class="flex items-center gap-4">
                <!-- Profil dropdown trigger -->
                <div class="relative">
                    <button
                        type="button"
                        @click="showProfileDrawer = !showProfileDrawer"
                        class="flex items-center gap-2 p-1.5 pr-3 rounded-full border border-gray-200 bg-gray-50 hover:bg-white hover:border-[#1B6B4A] transition-all cursor-pointer"
                    >
                        <div class="w-8 h-8 rounded-full bg-[#1B6B4A] text-white flex items-center justify-center font-bold text-xs">
                            {{ initials }}
                        </div>
                        <span class="text-xs font-bold text-gray-800">{{ memberName }}</span>
                        <svg class="w-3.5 h-3.5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                </div>
            </div>
        </header>

        <!-- Section Profil déroulante SOUS la navbar -->
        <Transition name="slide-down">
            <div v-if="showProfileDrawer" class="bg-white border-b border-gray-300 shadow-md p-6 z-30">
                <div class="max-w-4xl mx-auto flex flex-col md:flex-row gap-8 justify-between">
                    <div class="flex-1">
                        <h3 class="text-base font-bold text-gray-900 mb-1">Mon profil participant</h3>
                        <p class="text-xs text-gray-500 mb-4">Consultez et mettez à jour vos coordonnées personnelles.</p>

                        <form @submit.prevent="updateProfile" class="space-y-4">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Nom</label>
                                    <input v-model="profileForm.nom" type="text" required class="w-full px-3 py-2 border rounded-lg text-xs" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Prénom</label>
                                    <input v-model="profileForm.prenom" type="text" required class="w-full px-3 py-2 border rounded-lg text-xs" />
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Téléphone (10 chiffres)</label>
                                    <input v-model="profileForm.telephone" type="text" maxlength="10" required class="w-full px-3 py-2 border rounded-lg text-xs" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Adresse</label>
                                    <input v-model="profileForm.adresse" type="text" class="w-full px-3 py-2 border rounded-lg text-xs" />
                                </div>
                            </div>

                            <!-- Changement de mot de passe avec ancien mot de passe obligatoire -->
                            <div class="pt-3 border-t border-gray-100">
                                <p class="text-xs font-bold text-gray-800 mb-2">Changer mon mot de passe (optionnel)</p>
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Ancien mot de passe</label>
                                        <input v-model="profileForm.old_password" type="password" placeholder="Requis pour changer de mdp" class="w-full px-3 py-2 border rounded-lg text-xs" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Nouveau mot de passe</label>
                                        <input v-model="profileForm.new_password" type="password" placeholder="8 caractères minimum" class="w-full px-3 py-2 border rounded-lg text-xs" />
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center gap-3 pt-2">
                                <button type="submit" :disabled="profileForm.processing" class="px-5 py-2 rounded-lg bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer">
                                    {{ profileForm.processing ? 'Enregistrement...' : 'Enregistrer mes informations' }}
                                </button>
                                <button type="button" @click="showProfileDrawer = false" class="px-4 py-2 border border-gray-300 rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                    Fermer
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Déconnexion -->
                    <div class="w-full md:w-64 border-t md:border-t-0 md:border-l border-gray-200 md:pl-6 flex flex-col justify-between">
                        <div>
                            <p class="text-xs font-bold text-gray-900 mb-1">Session active</p>
                            <p class="text-xs text-gray-500">Connecté en tant que membre de votre tontine.</p>
                        </div>
                        <button
                            type="button"
                            @click="logout"
                            class="w-full mt-4 py-2.5 px-4 rounded-xl border border-red-200 text-red-600 hover:bg-red-50 text-xs font-bold transition-all flex items-center justify-center gap-2 cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                            </svg>
                            <span>Se déconnecter</span>
                        </button>
                    </div>
                </div>
            </div>
        </Transition>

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
import { ref, computed } from 'vue'
import { Link, usePage, useForm } from '@inertiajs/vue3'

const page = usePage()
const showProfileDrawer = ref(false)

const memberName = computed(() => {
    return page.props.auth?.member?.name || page.props.member?.nom || 'Mon Profil'
})

const initials = computed(() => {
    const n = memberName.value || 'MB'
    const parts = n.split(' ')
    return parts.length >= 2 ? (parts[0][0] + parts[1][0]).toUpperCase() : n.slice(0, 2).toUpperCase()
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

const profileForm = useForm({
    nom: page.props.member?.nom || '',
    prenom: page.props.member?.prenom || '',
    telephone: page.props.member?.telephone || '',
    adresse: page.props.member?.adresse || '',
    old_password: '',
    new_password: '',
})

function updateProfile() {
    profileForm.post('/membre/profil', {
        onSuccess: () => {
            profileForm.old_password = ''
            profileForm.new_password = ''
            showProfileDrawer.value = false
        }
    })
}

async function logout() {
    await fetch('/logout', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/json',
        }
    })
    window.location.href = '/login'
}
</script>
