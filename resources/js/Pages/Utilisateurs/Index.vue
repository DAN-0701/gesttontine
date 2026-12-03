<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-8">
            <!-- Header avec titre et bouton Nouvel Utilisateur -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 flex items-center gap-2.5">
                        <Users class="w-6 h-6 text-[#1B6B4A]" />
                        <span>Utilisateurs de l'Association</span>
                    </h1>
                    <p class="text-sm text-gray-500 mt-1">
                        Gestion des comptes utilisateurs, rôles attribués, statuts et permissions individuelles.
                    </p>
                </div>
                <button
                    v-if="canCreateUser"
                    type="button"
                    @click="showCreateModal = true"
                    class="px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-xs shadow-md transition-all flex items-center gap-2 cursor-pointer"
                >
                    <UserPlus class="w-4 h-4" />
                    <span>Nouvel Utilisateur</span>
                </button>
            </div>

            <!-- SECTION 1 : Liste des utilisateurs avec filtres -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 space-y-4">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                    <h2 class="text-sm font-bold text-gray-800 flex items-center gap-2">
                        <Users class="w-4 h-4 text-[#1B6B4A]" />
                        <span>Liste des utilisateurs ({{ filteredUsers.length }})</span>
                    </h2>

                    <!-- Barre de recherche et filtres -->
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative">
                            <Search class="w-3.5 h-3.5 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Rechercher par nom ou email..."
                                class="pl-8 pr-3 py-1.5 border border-gray-200 rounded-xl text-xs bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] w-56"
                            />
                        </div>

                        <select
                            v-model="roleFilter"
                            class="px-3 py-1.5 border border-gray-200 rounded-xl text-xs bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] capitalize"
                        >
                            <option value="">Tous les rôles</option>
                            <option v-for="r in distinctRoleNames" :key="r" :value="r">{{ r }}</option>
                        </select>

                        <select
                            v-model="statutFilter"
                            class="px-3 py-1.5 border border-gray-200 rounded-xl text-xs bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option value="">Tous les statuts</option>
                            <option v-for="st in distinctStatutNames" :key="st" :value="st">{{ st }}</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="text-gray-400 border-b border-gray-100 uppercase text-[10px] font-bold">
                                <th class="pb-3 pr-3">Nom</th>
                                <th class="pb-3 pr-3">Email</th>
                                <th class="pb-3 pr-3">Rôle actuel</th>
                                <th class="pb-3 pr-3">Statut</th>
                                <th class="pb-3 pr-3">Date création</th>
                                <th class="pb-3 pr-3">Dernière connexion</th>
                                <th class="pb-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            <tr
                                v-for="u in filteredUsers"
                                :key="u.id"
                                class="hover:bg-gray-50/70 transition-colors"
                            >
                                <td class="py-3.5 pr-3 font-bold text-gray-900">{{ u.name }}</td>
                                <td class="py-3.5 pr-3 text-gray-600 font-mono">{{ u.email }}</td>
                                <td class="py-3.5 pr-3">
                                    <span :class="['inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold capitalize', roleBadgeClass(u.role)]">
                                        <Shield class="w-3 h-3" />
                                        <span>{{ u.role }}</span>
                                    </span>
                                </td>
                                <td class="py-3.5 pr-3">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        {{ u.statut_nom || 'Actif' }}
                                    </span>
                                </td>
                                <td class="py-3.5 pr-3 text-gray-500">
                                    <span class="inline-flex items-center gap-1">
                                        <Calendar class="w-3 h-3 text-gray-400" />
                                        {{ u.created_at || '-' }}
                                    </span>
                                </td>
                                <td class="py-3.5 pr-3 text-gray-500">
                                    <span class="inline-flex items-center gap-1">
                                        <Clock class="w-3 h-3 text-gray-400" />
                                        {{ u.last_login_at || 'Jamais' }}
                                    </span>
                                </td>
                                <td class="py-3.5 text-right">
                                    <div v-if="isAdmin" class="inline-flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="openRoleModal(u)"
                                            class="inline-flex items-center gap-1 text-[11px] text-amber-700 bg-amber-50 hover:bg-amber-100 font-bold px-2.5 py-1 rounded-lg transition-colors cursor-pointer"
                                        >
                                            <ShieldCheck class="w-3.5 h-3.5" />
                                            <span>Rôle</span>
                                        </button>
                                        <Link
                                            :href="`/administration/utilisateurs/${u.id}/permissions`"
                                            class="inline-flex items-center gap-1 text-[11px] text-[#1B6B4A] font-bold px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 transition-colors"
                                        >
                                            <SlidersHorizontal class="w-3.5 h-3.5" />
                                            <span>Droits</span>
                                        </Link>
                                    </div>
                                    <span v-else class="text-xs text-gray-400 font-medium">Standard</span>
                                </td>
                            </tr>
                            <tr v-if="filteredUsers.length === 0">
                                <td colspan="7" class="py-8 text-center text-gray-400">
                                    Aucun utilisateur ne correspond aux critères de recherche.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- SECTION 2 : Statuts Utilisateurs -->
            <div v-if="isAdmin" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-5">
                    <h2 class="text-sm font-bold text-gray-800 flex items-center gap-2">
                        <CheckCircle2 class="w-4 h-4 text-[#1B6B4A]" />
                        <span>Statuts Utilisateurs</span>
                    </h2>

                    <form @submit.prevent="submitStatut" class="flex items-center gap-2 flex-wrap">
                        <input
                            v-model="statutForm.code_statut"
                            type="text"
                            required
                            placeholder="Code (ex: en_conge)"
                            class="px-3 py-2 border border-gray-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <input
                            v-model="statutForm.description_statut"
                            type="text"
                            required
                            placeholder="Description (ex: En congé temporaire)"
                            class="px-3 py-2 border border-gray-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <button
                            type="submit"
                            :disabled="statutForm.processing"
                            class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs transition-colors disabled:opacity-50 cursor-pointer whitespace-nowrap"
                        >
                            <Plus class="w-3.5 h-3.5" />
                            <span>Ajouter statut</span>
                        </button>
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Code Statut</th>
                                <th class="p-3.5">Description</th>
                                <th class="p-3.5">Origine</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="s in (statutsUsers || [])" :key="s.id" class="hover:bg-gray-50/50">
                                <td class="p-3.5 font-bold text-gray-900 capitalize">{{ s.code_statut }}</td>
                                <td class="p-3.5">{{ s.description_statut }}</td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        s.association_id ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-700'
                                    ]">
                                        {{ s.association_id ? 'Personnalisé' : 'Standard' }}
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="!statutsUsers || statutsUsers.length === 0">
                                <td colspan="3" class="p-6 text-center text-gray-400">
                                    Aucun statut utilisateur créé. Utilisez le formulaire ci-dessus.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- MODAL ATTRIBUTION / MODIFICATION DE RÔLE -->
            <div
                v-if="showRoleModal && selectedUser"
                class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50 backdrop-blur-xs"
                @click.self="showRoleModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <div>
                            <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">
                                <ShieldCheck class="w-4 h-4 text-[#1B6B4A]" />
                                <span>Attribuer un rôle</span>
                            </h2>
                            <p class="text-xs text-gray-500 mt-0.5">{{ selectedUser.name }} ({{ selectedUser.email }})</p>
                        </div>
                        <button type="button" @click="showRoleModal = false" class="text-gray-400 hover:text-gray-600 cursor-pointer">
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <div class="p-3.5 rounded-xl bg-[#F8F9FA] border border-gray-200 flex items-center justify-between">
                        <span class="text-xs font-semibold text-gray-600">Rôle actuel :</span>
                        <span :class="['inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold capitalize', roleBadgeClass(selectedUser.role)]">
                            <Shield class="w-3.5 h-3.5" />
                            <span>{{ selectedUser.role }}</span>
                        </span>
                    </div>

                    <form @submit.prevent="submitRoleAssignment" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Nouveau rôle *</label>
                            <select
                                v-model="roleAssignForm.role_id"
                                required
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] capitalize"
                            >
                                <option v-for="r in rolesList" :key="r.id" :value="r.id">
                                    {{ r.nom }} {{ r.id === selectedUser.role_id ? '(Actuel)' : '' }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Statut du compte</label>
                            <select
                                v-model="roleAssignForm.statut_id"
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] capitalize"
                            >
                                <option :value="null">Actif (par défaut)</option>
                                <option v-for="s in statutsUsers" :key="s.id" :value="s.id">
                                    {{ s.code_statut }} - {{ s.description_statut || s.code_statut }}
                                </option>
                            </select>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                            <button type="button" @click="showRoleModal = false" class="inline-flex items-center gap-1.5 px-4 py-2 border border-gray-300 hover:bg-gray-50 text-gray-700 text-xs font-semibold rounded-lg cursor-pointer">
                                <X class="w-3.5 h-3.5" />
                                <span>Annuler</span>
                            </button>
                            <button type="submit" :disabled="roleAssignForm.processing" class="inline-flex items-center gap-1.5 px-5 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-lg disabled:opacity-50 cursor-pointer">
                                <Save class="w-3.5 h-3.5" />
                                <span>Enregistrer</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Modal Création Utilisateur -->
            <div
                v-if="showCreateModal"
                class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50 backdrop-blur-xs"
                @click.self="showCreateModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <div>
                            <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">
                                <UserPlus class="w-4 h-4 text-[#1B6B4A]" />
                                <span>Créer un nouvel utilisateur</span>
                            </h2>
                            <p class="text-xs text-gray-500 mt-0.5">Attribuez un rôle et les identifiants de connexion.</p>
                        </div>
                        <button type="button" @click="showCreateModal = false" class="text-gray-400 hover:text-gray-600 p-1 cursor-pointer">
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <form @submit.prevent="submit" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Nom complet <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.name"
                                type="text"
                                required
                                placeholder="ex: Aya Konan"
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            />
                            <p v-if="form.errors.name" class="mt-1 text-xs text-red-600">{{ form.errors.name }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Email de connexion <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.email"
                                type="email"
                                required
                                placeholder="ex: aya.konan@mail.ci"
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            />
                            <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">{{ form.errors.email }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Mot de passe <span class="text-red-500 font-bold">*</span></label>
                            <div class="relative">
                                <input
                                    v-model="form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    placeholder="•••••••• (min. 8 caractères)"
                                    minlength="8"
                                    class="w-full pl-3.5 pr-10 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                                />
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600 focus:outline-none cursor-pointer"
                                    :title="showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'"
                                >
                                    <Eye v-if="!showPassword" class="w-4 h-4" />
                                    <EyeOff v-else class="w-4 h-4 text-[#1B6B4A]" />
                                </button>
                            </div>
                            <p v-if="form.errors.password" class="mt-1 text-xs text-red-600">{{ form.errors.password }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Rôle initial <span class="text-red-500 font-bold">*</span></label>
                            <select
                                v-model="form.role_id"
                                required
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] capitalize"
                            >
                                <option v-for="r in rolesList" :key="r.id" :value="r.id">
                                    {{ r.nom }} - {{ r.description || 'Rôle standard' }}
                                </option>
                            </select>
                            <p v-if="form.errors.role_id" class="mt-1 text-xs text-red-600">{{ form.errors.role_id }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Statut</label>
                            <select
                                v-model="form.statut_id"
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] capitalize"
                            >
                                <option :value="null">Actif (par défaut)</option>
                                <option v-for="s in statutsUsers" :key="s.id" :value="s.id">
                                    {{ s.code_statut }} - {{ s.description_statut || s.code_statut }}
                                </option>
                            </select>
                        </div>

                        <div class="flex items-center gap-3 pt-3 border-t border-gray-100">
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="flex-1 inline-flex items-center justify-center gap-1.5 py-2.5 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-sm font-semibold rounded-lg shadow-sm transition-colors disabled:opacity-50 cursor-pointer"
                            >
                                <Save class="w-4 h-4" />
                                <span>{{ form.processing ? 'Création...' : 'Créer l\'utilisateur' }}</span>
                            </button>
                            <button
                                type="button"
                                @click="showCreateModal = false"
                                class="inline-flex items-center gap-1.5 px-4 py-2.5 border border-gray-300 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-lg transition-colors cursor-pointer"
                            >
                                <X class="w-4 h-4" />
                                <span>Annuler</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Link, useForm, usePage } from '@inertiajs/vue3'
import {
    Users, UserPlus, Search, Shield, ShieldCheck, SlidersHorizontal,
    Calendar, Clock, CheckCircle2, Plus, Save, X, Eye, EyeOff
} from 'lucide-vue-next'
import AppLayout from '@/Layouts/AppLayout.vue'

const page = usePage()

const props = defineProps({
    users: Array,
    roles: Array,
    statutsUsers: Array,
    membres: Array,
})

const showPassword = ref(false)
const showCreateModal = ref(false)
const showRoleModal = ref(false)
const selectedUser = ref(null)

const searchQuery = ref('')
const roleFilter = ref('')
const statutFilter = ref('')

const canCreateUser = computed(() => {
    if (page.props.auth?.user?.permissions) {
        return !!page.props.auth.user.permissions.creer_utilisateur
    }
    const role = page.props.auth?.user?.role
    return role === 'administrateur' || role === 'gestionnaire' || page.props.auth?.user?.is_association_admin
})

const isAdmin = computed(() => {
    return page.props.auth?.user?.role === 'administrateur' || page.props.auth?.user?.is_association_admin || page.props.auth?.user?.is_super_admin
})

const rolesList = computed(() => {
    if (props.roles && props.roles.length > 0) return props.roles
    return [
        { id: 1, nom: 'gestionnaire' },
        { id: 2, nom: 'tresorier' },
    ]
})

const distinctRoleNames = computed(() => {
    return [...new Set((props.users || []).map(u => u.role).filter(Boolean))]
})

const distinctStatutNames = computed(() => {
    return [...new Set((props.users || []).map(u => u.statut_nom || 'Actif'))]
})

const filteredUsers = computed(() => {
    const q = searchQuery.value.trim().toLowerCase()
    return (props.users || []).filter(u => {
        const matchesSearch = !q ||
            (u.name || '').toLowerCase().includes(q) ||
            (u.email || '').toLowerCase().includes(q)
        const matchesRole = !roleFilter.value || (u.role || '').toLowerCase() === roleFilter.value.toLowerCase()
        const matchesStatut = !statutFilter.value || (u.statut_nom || 'Actif') === statutFilter.value
        return matchesSearch && matchesRole && matchesStatut
    })
})

function roleBadgeClass(role) {
    const r = (role || '').toLowerCase()
    if (r === 'administrateur') return 'bg-purple-100 text-purple-700'
    if (r === 'gestionnaire') return 'bg-[#155A3E] text-white'
    if (r === 'tresorier' || r === 'trésorier') return 'bg-amber-100 text-amber-800'
    if (r === 'secretaire' || r === 'secrétaire') return 'bg-cyan-100 text-cyan-800'
    return 'bg-blue-100 text-blue-700'
}

const form = useForm({
    name: '',
    email: '',
    password: '',
    role_id: rolesList.value.length > 0 ? rolesList.value[0].id : null,
    statut_id: null,
})

const roleAssignForm = useForm({
    role_id: null,
    statut_id: null,
})

const statutForm = useForm({
    code_statut: '',
    description_statut: '',
})

function openRoleModal(u) {
    selectedUser.value = u
    roleAssignForm.role_id = u.role_id || (rolesList.value.find(r => r.nom === u.role)?.id ?? rolesList.value[0]?.id ?? null)
    roleAssignForm.statut_id = u.statut_id ?? null
    showRoleModal.value = true
}

function submitRoleAssignment() {
    if (!selectedUser.value) return
    roleAssignForm.post(`/utilisateurs/${selectedUser.value.id}/role`, {
        preserveScroll: true,
        onSuccess: () => {
            showRoleModal.value = false
            selectedUser.value = null
        },
    })
}

function submit() {
    form.post('/utilisateurs', {
        onSuccess: () => {
            form.reset()
            showCreateModal.value = false
        }
    })
}

function submitStatut() {
    statutForm.post('/administration/statuts-utilisateurs', {
        onSuccess: () => statutForm.reset(),
        preserveScroll: true,
    })
}
</script>
