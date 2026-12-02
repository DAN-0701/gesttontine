<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-8">
            <!-- Header avec titre et bouton Nouvel Utilisateur -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">Utilisateurs de l'Association</h1>
                    <p class="text-sm text-gray-500 mt-1">
                        Gestion des comptes utilisateurs, statuts et permissions individuelles.
                    </p>
                </div>
                <button
                    v-if="canCreateUser"
                    type="button"
                    @click="showCreateModal = true"
                    class="px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-xs shadow-md transition-all flex items-center gap-2 cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Nouvel Utilisateur</span>
                </button>
            </div>

            <!-- ============================================== -->
            <!--  SECTION 1 : Liste des utilisateurs             -->
            <!-- ============================================== -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                <h2 class="text-sm font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <svg class="w-4 h-4 text-[#1B6B4A]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                    Liste des utilisateurs
                </h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="text-gray-400 text-xs border-b border-gray-100">
                                <th class="pb-3 font-semibold">Nom</th>
                                <th class="pb-3 font-semibold">Email</th>
                                <th class="pb-3 font-semibold">Rôle</th>
                                <th class="pb-3 font-semibold">Statut</th>
                                <th class="pb-3 text-right font-semibold">Permissions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            <tr
                                v-for="u in (users || [])"
                                :key="u.id"
                                class="hover:bg-gray-50/50 transition-colors"
                            >
                                <td class="py-3.5 font-semibold text-gray-900">{{ u.name }}</td>
                                <td class="py-3.5 text-gray-600 font-mono text-xs">{{ u.email }}</td>
                                <td class="py-3.5">
                                    <span
                                        :class="[
                                            'inline-block px-3 py-0.5 rounded-full text-xs font-semibold capitalize',
                                            u.role === 'administrateur'
                                                ? 'bg-purple-100 text-purple-700'
                                                : u.role === 'gestionnaire'
                                                ? 'bg-[#155A3E] text-white'
                                                : 'bg-blue-100 text-blue-700'
                                        ]"
                                    >
                                        {{ u.role }}
                                    </span>
                                </td>
                                <td class="py-3.5">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        {{ u.statut_nom || 'Actif' }}
                                    </span>
                                </td>
                                <td class="py-3.5 text-right">
                                    <Link
                                        v-if="isAdmin"
                                        :href="`/administration/utilisateurs/${u.id}/permissions`"
                                        class="inline-flex items-center gap-1 text-xs text-[#1B6B4A] hover:underline font-bold px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 transition-colors"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                                        </svg>
                                        <span>Gérer les droits</span>
                                    </Link>
                                    <span v-else class="text-xs text-gray-400 font-medium">Standard</span>
                                </td>
                            </tr>
                            <tr v-if="!users || users.length === 0">
                                <td colspan="5" class="py-8 text-center text-gray-400">
                                    Aucun utilisateur enregistré dans cette association.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ============================================== -->
            <!--  SECTION 2 : Statuts Utilisateurs               -->
            <!-- ============================================== -->
            <div v-if="isAdmin" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-5">
                    <h2 class="text-sm font-bold text-gray-800 flex items-center gap-2">
                        <svg class="w-4 h-4 text-[#1B6B4A]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        Statuts Utilisateurs
                    </h2>

                    <!-- Formulaire inline de création de statut -->
                    <form @submit.prevent="submitStatut" class="flex items-center gap-2">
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
                            class="px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs transition-colors disabled:opacity-50 cursor-pointer whitespace-nowrap"
                        >
                            + Ajouter statut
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

            <!-- ============================================== -->
            <!--  Modal Création Utilisateur                     -->
            <!-- ============================================== -->
            <div
                v-if="showCreateModal"
                class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50 backdrop-blur-xs animate-in fade-in duration-150"
                @click.self="showCreateModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <div>
                            <h2 class="text-base font-bold text-gray-900">Créer un nouvel utilisateur</h2>
                            <p class="text-xs text-gray-500 mt-0.5">Attribuez un rôle et les identifiants de connexion.</p>
                        </div>
                        <button
                            type="button"
                            @click="showCreateModal = false"
                            class="text-gray-400 hover:text-gray-600 text-lg font-bold p-1 cursor-pointer"
                        >
                            &times;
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
                                    <svg v-if="!showPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <svg v-else class="w-4 h-4 text-[#1B6B4A]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                    </svg>
                                </button>
                            </div>
                            <p v-if="form.errors.password" class="mt-1 text-xs text-red-600">{{ form.errors.password }}</p>
                        </div>

                        <!-- Rôle dynamique -->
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

                        <!-- Statut Utilisateur -->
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
                                class="flex-1 py-2.5 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-sm font-semibold rounded-lg shadow-sm transition-colors disabled:opacity-50 cursor-pointer"
                            >
                                {{ form.processing ? 'Création...' : 'Créer l\'utilisateur' }}
                            </button>
                            <button
                                type="button"
                                @click="showCreateModal = false"
                                class="px-4 py-2.5 border border-gray-300 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-lg transition-colors cursor-pointer"
                            >
                                Annuler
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

const form = useForm({
    name: '',
    email: '',
    password: '',
    role_id: rolesList.value.length > 0 ? rolesList.value[0].id : null,
    statut_id: null,
})

const statutForm = useForm({
    code_statut: '',
    description_statut: '',
})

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
