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

                <!-- 1. VUE CONSULTATION & OPTIONS -->
                <div v-if="!isEditing" class="p-5 space-y-4">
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
                        <button
                            type="button"
                            @click.stop="startEdit"
                            class="w-full py-2.5 px-4 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-800 font-bold text-xs transition-colors flex items-center justify-center gap-2 cursor-pointer"
                        >
                            <svg class="w-4 h-4 text-[#1B6B4A]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                            <span>Modifier mes informations</span>
                        </button>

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

                <!-- 2. VUE MODIFICATION DU PROFIL (DANS LE MÊME VOLET DROITE) -->
                <div v-else class="p-5">
                    <div class="flex items-center justify-between pb-3 mb-3 border-b border-gray-100">
                        <span class="text-xs font-bold text-gray-800">Édition du profil</span>
                        <button
                            type="button"
                            @click="isEditing = false"
                            class="text-xs text-gray-400 hover:text-gray-600 font-semibold cursor-pointer"
                        >
                            Retour
                        </button>
                    </div>

                    <form @submit.prevent="submitProfileUpdate" class="space-y-3.5">
                        <!-- Champs spécifiques Membre -->
                        <template v-if="isMember">
                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Nom</label>
                                    <input v-model="memberForm.nom" type="text" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none" />
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Prénom</label>
                                    <input v-model="memberForm.prenom" type="text" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none" />
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Téléphone</label>
                                    <input v-model="memberForm.telephone" type="text" maxlength="10" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none" />
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Adresse</label>
                                    <input v-model="memberForm.adresse" type="text" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none" />
                                </div>
                            </div>
                        </template>

                        <!-- Champs Utilisateur / Admin -->
                        <template v-else>
                            <!-- Nom -->
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Nom complet</label>
                                <input
                                    v-model="form.name"
                                    type="text"
                                    required
                                    class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                                />
                                <p v-if="form.errors.name" class="text-[11px] text-red-600 mt-0.5">{{ form.errors.name }}</p>
                            </div>

                            <!-- Email -->
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Adresse email</label>
                                <input
                                    v-model="form.email"
                                    type="email"
                                    required
                                    class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                                />
                                <p v-if="form.errors.email" class="text-[11px] text-red-600 mt-0.5">{{ form.errors.email }}</p>
                            </div>
                        </template>

                        <!-- Ancien mot de passe (Requis pour tout changement de mot de passe) -->
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">
                                Ancien mot de passe
                                <span v-if="form.password" class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input
                                    v-model="form.old_password"
                                    :type="showOldPassword ? 'text' : 'password'"
                                    :required="!!form.password"
                                    placeholder="Requis si nouveau mot de passe saisi"
                                    class="w-full pl-3 pr-9 py-2 rounded-lg border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                                />
                                <button
                                    type="button"
                                    @click="showOldPassword = !showOldPassword"
                                    class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-gray-400 hover:text-gray-600 focus:outline-none cursor-pointer"
                                    :title="showOldPassword ? 'Masquer' : 'Afficher'"
                                >
                                    <svg v-if="!showOldPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <svg v-else class="w-4 h-4 text-[#1B6B4A]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                    </svg>
                                </button>
                            </div>
                            <p v-if="form.errors.old_password" class="text-[11px] text-red-600 mt-0.5">{{ form.errors.old_password }}</p>
                        </div>

                        <!-- Nouveau mot de passe -->
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Nouveau mot de passe (optionnel)</label>
                            <div class="relative">
                                <input
                                    v-model="form.password"
                                    :type="showNewPassword ? 'text' : 'password'"
                                    placeholder="8 caractères min. (optionnel)"
                                    class="w-full pl-3 pr-9 py-2 rounded-lg border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                                />
                                <button
                                    type="button"
                                    @click="showNewPassword = !showNewPassword"
                                    class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-gray-400 hover:text-gray-600 focus:outline-none cursor-pointer"
                                    :title="showNewPassword ? 'Masquer' : 'Afficher'"
                                >
                                    <svg v-if="!showNewPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <svg v-else class="w-4 h-4 text-[#1B6B4A]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                    </svg>
                                </button>
                            </div>
                            <p v-if="form.errors.password" class="text-[11px] text-red-600 mt-0.5">{{ form.errors.password }}</p>
                        </div>

                        <!-- Boutons Enregistrer / Annuler -->
                        <div class="flex items-center gap-2 pt-2">
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="flex-1 py-2 rounded-lg bg-[#1B6B4A] hover:bg-[#155A3E] text-white font-bold text-xs transition-colors disabled:opacity-50 cursor-pointer shadow-xs"
                            >
                                {{ form.processing ? 'Enregistrement...' : 'Enregistrer' }}
                            </button>
                            <button
                                type="button"
                                @click="isEditing = false"
                                class="px-3 py-2 rounded-lg border border-gray-300 hover:bg-gray-50 text-gray-700 text-xs font-semibold transition-colors cursor-pointer"
                            >
                                Annuler
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { usePage, useForm } from '@inertiajs/vue3'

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

const userInitials = computed(() => {
    const name = currentUser.value.name || 'U'
    const parts = name.trim().split(' ')
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase()
    }
    return name.slice(0, 2).toUpperCase()
})

const isOpen = ref(false)
const isEditing = ref(false)
const isLoggingOut = ref(false)
const showOldPassword = ref(false)
const showNewPassword = ref(false)
const dropdownRef = ref(null)

const form = useForm({
    name: '',
    email: '',
    old_password: '',
    password: '',
})

const memberForm = useForm({
    nom: '',
    prenom: '',
    telephone: '',
    adresse: '',
    old_password: '',
    new_password: '',
})

function toggleDropdown() {
    isOpen.value = !isOpen.value
    if (!isOpen.value) {
        isEditing.value = false
    }
}

function startEdit() {
    if (isMember.value) {
        memberForm.nom = currentUser.value.nom || ''
        memberForm.prenom = currentUser.value.prenom || ''
        memberForm.telephone = currentUser.value.telephone || ''
        memberForm.adresse = currentUser.value.adresse || ''
        memberForm.old_password = ''
        memberForm.new_password = ''
        memberForm.clearErrors()
    } else {
        form.name = currentUser.value.name || ''
        form.email = currentUser.value.email || ''
        form.old_password = ''
        form.password = ''
        form.clearErrors()
    }
    isEditing.value = true
}

function submitProfileUpdate() {
    if (isMember.value) {
        memberForm.old_password = form.old_password
        memberForm.new_password = form.password
        memberForm.post('/membre/profil', {
            preserveScroll: true,
            onSuccess: () => {
                isEditing.value = false
                isOpen.value = false
            },
            onError: (errors) => {
                if (errors.old_password) form.setError('old_password', errors.old_password)
                if (errors.new_password) form.setError('password', errors.new_password)
            }
        })
        return
    }

    form.post(`/users/${currentUser.value.id}/updateall`, {
        preserveScroll: true,
        onSuccess: () => {
            isEditing.value = false
            isOpen.value = false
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
        window.location.href = '/login'
    }
}

function handleClickOutside(e) {
    if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
        isOpen.value = false
        isEditing.value = false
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
