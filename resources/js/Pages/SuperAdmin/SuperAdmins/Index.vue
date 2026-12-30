<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Super Administrateurs</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Gérez les comptes au sommet de la plateforme disposant de tous les droits sans restriction.
                    </p>
                </div>

                <button
                    type="button"
                    @click="openCreate"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-xs transition-all cursor-pointer"
                >
                    <UserPlus class="w-4 h-4" />
                    <span>Nouveau Super Administrateur</span>
                </button>
            </div>

            <!-- Recherche et filtres -->
            <div class="bg-white rounded-2xl border border-gray-200 p-4 flex flex-col sm:flex-row gap-3 shadow-2xs">
                <div class="relative flex-1">
                    <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Rechercher par nom ou adresse e-mail..."
                        class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                    />
                </div>
                <select
                    v-model="statusFilter"
                    class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                >
                    <option value="all">Tous les statuts</option>
                    <option value="actif">Actifs</option>
                    <option value="inactif">Désactivés</option>
                    <option value="supprime">Supprimés</option>
                </select>
            </div>

            <!-- Table Super Administrateurs -->
            <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-2xs">
                <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-gray-900">Liste des Super Administrateurs ({{ filteredAdmins.length }})</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-[10px] uppercase font-bold text-gray-500">
                            <tr>
                                <th class="py-3 px-4">Nom</th>
                                <th class="py-3 px-4">Email</th>
                                <th class="py-3 px-4">Statut</th>
                                <th class="py-3 px-4">Dernière connexion</th>
                                <th class="py-3 px-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="u in filteredAdmins" :key="u.id" class="hover:bg-[#F8F9FA]">
                                <td class="py-3 px-4 font-bold text-gray-900">
                                    {{ u.name }}
                                    <span v-if="u.id === currentUserId" class="ml-1.5 text-[10px] px-1.5 py-0.5 rounded bg-emerald-100 text-[#1B6B4A] font-bold">Vous</span>
                                </td>
                                <td class="py-3 px-4 text-gray-600">{{ u.email }}</td>
                                <td class="py-3 px-4">
                                    <span v-if="u.supprime" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-700">Supprimé</span>
                                    <span v-else-if="u.actif" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-[#1B6B4A]">{{ u.statut_nom }}</span>
                                    <span v-else class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">{{ u.statut_nom }}</span>
                                </td>
                                <td class="py-3 px-4 text-gray-500">{{ formatDate(u.last_login_at) }}</td>
                                <td class="py-3 px-4 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            v-if="!u.supprime"
                                            type="button"
                                            @click="openEdit(u)"
                                            class="px-2.5 py-1 rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 font-bold cursor-pointer"
                                        >
                                            Modifier
                                        </button>
                                        <button
                                            v-if="!u.supprime"
                                            type="button"
                                            :disabled="u.id === currentUserId"
                                            :title="u.id === currentUserId ? 'Vous ne pouvez pas désactiver votre propre compte' : ''"
                                            @click="u.id !== currentUserId && toggleAccount(u)"
                                            :class="[
                                                'px-2.5 py-1 rounded-lg font-bold',
                                                u.id === currentUserId
                                                    ? 'bg-gray-100 text-gray-400 cursor-not-allowed opacity-60'
                                                    : u.actif
                                                        ? 'bg-amber-50 text-amber-700 hover:bg-amber-100 cursor-pointer'
                                                        : 'bg-emerald-50 text-[#1B6B4A] hover:bg-emerald-100 cursor-pointer'
                                            ]"
                                        >
                                            {{ u.actif ? 'Désactiver' : 'Activer' }}
                                        </button>
                                        <button
                                            v-if="!u.supprime"
                                            type="button"
                                            :disabled="u.id === currentUserId"
                                            :title="u.id === currentUserId ? 'Vous ne pouvez pas supprimer votre propre compte' : ''"
                                            @click="u.id !== currentUserId && destroyAccount(u)"
                                            :class="[
                                                'px-2.5 py-1 rounded-lg font-bold',
                                                u.id === currentUserId
                                                    ? 'bg-gray-100 text-gray-400 cursor-not-allowed opacity-60'
                                                    : 'bg-red-50 text-red-700 hover:bg-red-100 cursor-pointer'
                                            ]"
                                        >
                                            Supprimer
                                        </button>
                                        <button
                                            v-if="u.supprime"
                                            type="button"
                                            @click="restoreAccount(u)"
                                            class="px-2.5 py-1 rounded-lg bg-emerald-50 text-[#1B6B4A] hover:bg-emerald-100 font-bold cursor-pointer"
                                        >
                                            Restaurer
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!filteredAdmins.length">
                                <td colspan="5" class="py-8 text-center text-gray-400">Aucun Super Administrateur trouvé.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modal Création / Modification -->
            <div v-if="showModal" class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50 backdrop-blur-xs">
                <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-gray-100">
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-base font-bold text-gray-900">
                            {{ editing ? 'Modifier le Super Administrateur' : 'Nouveau Super Administrateur' }}
                        </h2>
                        <button type="button" @click="showModal = false" class="text-gray-400 hover:text-gray-600 cursor-pointer">✕</button>
                    </div>
                    <form @submit.prevent="submit" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Nom complet</label>
                            <input v-model="form.name" type="text" required class="w-full px-3 py-2 border border-gray-300 rounded-xl text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none" />
                            <p v-if="form.errors.name" class="text-[11px] text-red-600 mt-1">{{ form.errors.name }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Adresse email</label>
                            <input v-model="form.email" type="email" required class="w-full px-3 py-2 border border-gray-300 rounded-xl text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none" />
                            <p v-if="form.errors.email" class="text-[11px] text-red-600 mt-1">{{ form.errors.email }}</p>
                        </div>
                        <p v-if="!editing" class="text-[11px] text-gray-500">
                            Un mot de passe temporaire sera généré et envoyé par e-mail avec changement obligatoire à la première connexion.
                        </p>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="showModal = false" class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">Annuler</button>
                            <button type="submit" :disabled="form.processing" class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer disabled:opacity-50">
                                {{ editing ? 'Enregistrer' : 'Créer' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useForm, router, usePage } from '@inertiajs/vue3'
import { UserPlus, Search } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import { askConfirm } from '@/utils/confirm'

const props = defineProps({
    superAdmins: { type: Array, default: () => [] },
    statuts: { type: Array, default: () => [] },
})

const page = usePage()
const currentUserId = computed(() => page.props.auth?.user?.id || null)

const search = ref('')
const statusFilter = ref('all')

const filteredAdmins = computed(() => {
    const q = search.value.trim().toLowerCase()
    return props.superAdmins.filter((u) => {
        const matchText = !q || (u.name || '').toLowerCase().includes(q) || (u.email || '').toLowerCase().includes(q)
        const matchStatus =
            statusFilter.value === 'all' ||
            (statusFilter.value === 'supprime' && u.supprime) ||
            (statusFilter.value === 'actif' && !u.supprime && u.actif) ||
            (statusFilter.value === 'inactif' && !u.supprime && !u.actif)
        return matchText && matchStatus
    })
})

const showModal = ref(false)
const editing = ref(null)
const form = useForm({ name: '', email: '' })

function openCreate() {
    editing.value = null
    form.reset()
    form.clearErrors()
    showModal.value = true
}

function openEdit(u) {
    editing.value = u
    form.name = u.name
    form.email = u.email
    form.clearErrors()
    showModal.value = true
}

function submit() {
    const url = editing.value ? `/super-admin/super-admins/${editing.value.id}` : '/super-admin/super-admins'
    const runSubmit = () => {
        form.post(url, {
            preserveScroll: true,
            onSuccess: () => {
                showModal.value = false
                form.reset()
            },
        })
    }

    if (!editing.value) {
        runSubmit()
        return
    }

    askConfirm({
        title: 'Enregistrer les modifications ?',
        message: `Mettre à jour les informations de ${form.name} ?`,
        confirmText: 'Enregistrer',
        cancelText: 'Annuler',
        action: runSubmit,
    })
}

function toggleAccount(u) {
    askConfirm({
        title: u.actif ? 'Désactiver ce compte ?' : 'Activer ce compte ?',
        message: `Voulez-vous vraiment ${u.actif ? 'désactiver' : 'activer'} le compte de ${u.name} ?`,
        confirmText: u.actif ? 'Désactiver' : 'Activer',
        isDanger: !!u.actif,
        action: () => router.post(`/super-admin/super-admins/${u.id}/toggle`, {}, { preserveScroll: true }),
    })
}

function destroyAccount(u) {
    askConfirm({
        title: 'Supprimer ce compte ?',
        message: `Voulez-vous vraiment supprimer le compte de ${u.name} ?`,
        confirmText: 'Supprimer',
        isDanger: true,
        action: () => router.post(`/super-admin/super-admins/${u.id}/supprimer`, {}, { preserveScroll: true }),
    })
}

function restoreAccount(u) {
    askConfirm({
        title: 'Restaurer ce compte ?',
        message: `Voulez-vous restaurer le compte de ${u.name} ?`,
        confirmText: 'Restaurer',
        action: () => router.post(`/super-admin/super-admins/${u.id}/restaurer`, {}, { preserveScroll: true }),
    })
}

function formatDate(d) {
    if (!d) return 'Jamais'
    return new Date(d).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })
}
</script>
