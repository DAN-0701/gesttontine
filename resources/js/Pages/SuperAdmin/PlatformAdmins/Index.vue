<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Administrateurs Plateforme</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Comptes entreprise subordonnés au Super Administrateur, agissant dans la limite des permissions globales accordées.
                    </p>
                </div>

                <button
                    v-if="managementPermissions.can_create"
                    type="button"
                    @click="openCreate"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-xs transition-all cursor-pointer"
                >
                    <ShieldPlus class="w-4 h-4" />
                    <span>Nouvel Administrateur Plateforme</span>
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

            <!-- Table Administrateurs Plateforme -->
            <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-2xs">
                <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-gray-900">Liste des Administrateurs Plateforme ({{ filteredAdmins.length }})</h2>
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
                                        <Link
                                            v-if="!u.supprime && managementPermissions.can_manage_permissions"
                                            :href="`/super-admin/platform-admins/${u.id}/permissions`"
                                            class="px-2.5 py-1 rounded-lg bg-emerald-50 text-[#1B6B4A] hover:bg-emerald-100 font-bold"
                                        >
                                            Permissions
                                        </Link>
                                        <button
                                            v-if="!u.supprime && managementPermissions.can_edit"
                                            type="button"
                                            @click="openEdit(u)"
                                            class="px-2.5 py-1 rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 font-bold cursor-pointer"
                                        >
                                            Modifier
                                        </button>
                                        <button
                                            v-if="!u.supprime && managementPermissions.can_toggle"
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
                                            v-if="!u.supprime && managementPermissions.can_toggle"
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
                                            v-if="u.supprime && managementPermissions.can_toggle"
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
                                <td colspan="5" class="py-8 text-center text-gray-400">Aucun Administrateur Plateforme trouvé.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modal Création / Modification Administrateur Plateforme -->
            <div v-if="showCreateModal" class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50 backdrop-blur-xs">
                <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 shadow-xl border border-gray-100">
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-base font-bold text-gray-900">
                            {{ editing ? "Modifier l'Administrateur Plateforme" : 'Nouvel Administrateur Plateforme' }}
                        </h2>
                        <button type="button" @click="showCreateModal = false" class="text-gray-400 hover:text-gray-600 cursor-pointer">✕</button>
                    </div>
                    <form @submit.prevent="submitPlatformAdmin" class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-800 mb-1">Nom complet</label>
                                <input v-model="platformForm.name" type="text" required class="w-full px-3 py-2 border border-gray-300 rounded-xl text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none" />
                                <p v-if="platformForm.errors.name" class="text-[11px] text-red-600 mt-1">{{ platformForm.errors.name }}</p>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-800 mb-1">Adresse email</label>
                                <input v-model="platformForm.email" type="email" required class="w-full px-3 py-2 border border-gray-300 rounded-xl text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none" />
                                <p v-if="platformForm.errors.email" class="text-[11px] text-red-600 mt-1">{{ platformForm.errors.email }}</p>
                            </div>
                        </div>

                        <div
                            v-if="!editing"
                            class="rounded-xl bg-[#1B6B4A]/5 border border-[#1B6B4A]/20 px-3.5 py-2.5 text-[11px] text-gray-700 leading-relaxed flex items-start gap-2"
                        >
                            <Mail class="w-4 h-4 text-[#1B6B4A] shrink-0 mt-0.5" />
                            <span>
                                <strong class="text-[#1B6B4A]">Mot de passe temporaire :</strong>
                                un mot de passe temporaire sera généré et envoyé par e-mail à l'adresse indiquée.
                                Il devra être modifié à la première connexion, avec validation MFA.
                            </span>
                        </div>

                        <div v-if="!editing">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                <label class="block text-xs font-semibold text-gray-800">
                                    Permissions initiales accordées ({{ platformForm.permission_ids.length }}/{{ platformPermissions.length }})
                                </label>
                                <div class="flex items-center gap-2 text-[10px] font-bold text-[#1B6B4A]">
                                    <button type="button" @click="expandAllGroups(true)" class="hover:underline cursor-pointer">Tout déplier</button>
                                    <span>·</span>
                                    <button type="button" @click="expandAllGroups(false)" class="hover:underline cursor-pointer">Tout replier</button>
                                </div>
                            </div>
                            <div class="relative mb-2">
                                <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                                <input
                                    v-model="permSearch"
                                    type="text"
                                    placeholder="Filtrer les permissions..."
                                    class="w-full pl-9 pr-3 py-1.5 border border-gray-200 rounded-lg text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                                />
                            </div>
                            <div class="border border-gray-200 rounded-xl overflow-hidden max-h-72 overflow-y-auto">
                                <div
                                    v-for="group in filteredPermissionGroups"
                                    :key="group.key"
                                    class="border-b last:border-b-0 border-gray-100"
                                >
                                    <div class="px-3 py-2 bg-[#F5F5F0] flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <button
                                                type="button"
                                                @click="toggleGroupExpand(group.key)"
                                                class="p-0.5 rounded hover:bg-gray-200 text-gray-500 cursor-pointer shrink-0"
                                                :aria-label="isGroupExpanded(group.key) ? 'Replier le groupe' : 'Déplier le groupe'"
                                            >
                                                <ChevronDown :class="['w-4 h-4 transition-transform duration-150', isGroupExpanded(group.key) ? '' : '-rotate-90']" />
                                            </button>
                                            <input
                                                type="checkbox"
                                                :checked="isGroupAllSelected(group)"
                                                :ref="(el) => setGroupIndeterminate(el, group)"
                                                @change="toggleGroupSelection(group)"
                                                class="rounded border-gray-300 text-[#1B6B4A] focus:ring-[#1B6B4A] cursor-pointer"
                                            />
                                            <button
                                                type="button"
                                                @click="toggleGroupExpand(group.key)"
                                                class="text-xs font-bold text-gray-900 hover:underline cursor-pointer text-left"
                                            >
                                                {{ group.label }}
                                            </button>
                                        </div>
                                        <span class="text-[10px] font-semibold text-gray-500">
                                            {{ countSelectedInGroup(group) }}/{{ group.items.length }}
                                        </span>
                                    </div>
                                    <div v-show="isGroupExpanded(group.key)" class="px-4 py-2 space-y-1.5 bg-white">
                                        <label
                                            v-for="p in group.items"
                                            :key="p.id"
                                            class="flex items-center gap-2 text-xs text-gray-700 cursor-pointer py-0.5"
                                        >
                                            <input
                                                type="checkbox"
                                                :value="p.id"
                                                v-model="platformForm.permission_ids"
                                                class="rounded border-gray-300 text-[#1B6B4A] focus:ring-[#1B6B4A] cursor-pointer"
                                            />
                                            <span class="font-semibold">{{ p.description || p.nom }}</span>
                                            <span class="text-[10px] text-gray-400 font-mono">({{ p.nom }})</span>
                                        </label>
                                    </div>
                                </div>
                                <p v-if="filteredPermissionGroups.length === 0" class="p-4 text-center text-xs text-gray-400">
                                    Aucune permission ne correspond à votre recherche.
                                </p>
                            </div>
                            <p v-if="platformForm.errors.permission_ids" class="text-[11px] text-red-600 mt-1">
                                {{ platformForm.errors.permission_ids }}
                            </p>
                        </div>

                        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                            <button type="button" @click="showCreateModal = false" class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">Annuler</button>
                            <button type="submit" :disabled="platformForm.processing" class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer disabled:opacity-50">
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
import { Link, useForm, router, usePage } from '@inertiajs/vue3'
import { ShieldPlus, Search, Mail, ChevronDown } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import { groupPlatformPermissionsList } from '@/utils/permissions'
import { askConfirm, hasSuccessfulResponse } from '@/utils/confirm'

const props = defineProps({
    platformAdmins: { type: Array, default: () => [] },
    platformPermissions: { type: Array, default: () => [] },
    rolePermissionIds: { type: Array, default: () => [] },
    statuts: { type: Array, default: () => [] },
    managementPermissions: {
        type: Object,
        default: () => ({ can_create: true, can_edit: true, can_toggle: true, can_manage_permissions: true }),
    },
})

const page = usePage()
const currentUserId = computed(() => page.props.auth?.user?.id || null)

const search = ref('')
const statusFilter = ref('all')
const permSearch = ref('')
const expandedGroups = ref({})

const filteredAdmins = computed(() => {
    const q = search.value.trim().toLowerCase()
    return props.platformAdmins.filter((u) => {
        const matchText = !q || (u.name || '').toLowerCase().includes(q) || (u.email || '').toLowerCase().includes(q)
        const matchStatus =
            statusFilter.value === 'all' ||
            (statusFilter.value === 'supprime' && u.supprime) ||
            (statusFilter.value === 'actif' && !u.supprime && u.actif) ||
            (statusFilter.value === 'inactif' && !u.supprime && !u.actif)
        return matchText && matchStatus
    })
})

const filteredPermissionGroups = computed(() => {
    const q = permSearch.value.trim().toLowerCase()
    const base = q
        ? props.platformPermissions.filter((p) =>
            (p.nom || '').toLowerCase().includes(q) || (p.description || '').toLowerCase().includes(q)
        )
        : props.platformPermissions
    return groupPlatformPermissionsList(base)
})

const showCreateModal = ref(false)
const editing = ref(null)
const platformForm = useForm({ name: '', email: '', permission_ids: [] })

function isGroupExpanded(key) {
    return expandedGroups.value[key] !== false
}

function toggleGroupExpand(key) {
    expandedGroups.value[key] = !isGroupExpanded(key)
}

function expandAllGroups(expand) {
    const next = { ...expandedGroups.value }
    for (const group of filteredPermissionGroups.value) {
        next[group.key] = expand
    }
    expandedGroups.value = next
}

function setGroupIndeterminate(el, group) {
    if (!el) return
    const count = countSelectedInGroup(group)
    el.indeterminate = count > 0 && count < group.items.length
}

function countSelectedInGroup(group) {
    const selected = new Set(platformForm.permission_ids.map(Number))
    return group.items.filter((p) => selected.has(Number(p.id))).length
}

function isGroupAllSelected(group) {
    return group.items.length > 0 && countSelectedInGroup(group) === group.items.length
}

function toggleGroupSelection(group) {
    const groupIds = group.items.map((p) => Number(p.id))
    const selected = new Set(platformForm.permission_ids.map(Number))
    if (isGroupAllSelected(group)) {
        platformForm.permission_ids = Array.from(selected).filter((id) => !groupIds.includes(id))
    } else {
        for (const id of groupIds) {
            selected.add(id)
        }
        platformForm.permission_ids = Array.from(selected)
    }
}

function openCreate() {
    editing.value = null
    permSearch.value = ''
    expandedGroups.value = {}
    platformForm.reset()
    platformForm.permission_ids = (props.rolePermissionIds || []).map(Number)
    platformForm.clearErrors()
    showCreateModal.value = true
}

function openEdit(u) {
    editing.value = u
    platformForm.name = u.name
    platformForm.email = u.email
    platformForm.permission_ids = []
    platformForm.clearErrors()
    showCreateModal.value = true
}

function submitPlatformAdmin() {
    const url = editing.value ? `/super-admin/platform-admins/${editing.value.id}` : '/super-admin/platform-admins'
    const runSubmit = () => {
        platformForm.post(url, {
            preserveScroll: true,
            onSuccess: (page) => {
                if (hasSuccessfulResponse(page)) {
                    showCreateModal.value = false
                    platformForm.reset()
                }
            },
        })
    }

    if (!editing.value) {
        runSubmit()
        return
    }

    askConfirm({
        title: 'Enregistrer les modifications ?',
        message: `Les informations de ${platformForm.name} seront mises à jour.`,
        confirmText: 'Enregistrer',
        cancelText: 'Annuler',
        action: runSubmit,
    })
}

function toggleAccount(u) {
    const actionLabel = u.actif ? 'désactiver' : 'activer'
    askConfirm({
        title: `${u.actif ? 'Désactiver' : 'Activer'} ce compte ?`,
        message: `Voulez-vous vraiment ${actionLabel} le compte de ${u.name} (${u.email}) ?`,
        confirmText: u.actif ? 'Désactiver' : 'Activer',
        isDanger: !!u.actif,
        action: () => {
            router.post(`/super-admin/platform-admins/${u.id}/toggle`, {}, { preserveScroll: true })
        },
    })
}

function destroyAccount(u) {
    askConfirm({
        title: 'Supprimer cet Administrateur Plateforme ?',
        message: `Le compte de ${u.name} sera désactivé et retiré de la liste active (suppression logique).`,
        confirmText: 'Supprimer',
        isDanger: true,
        action: () => {
            router.post(`/super-admin/platform-admins/${u.id}/supprimer`, {}, { preserveScroll: true })
        },
    })
}

function restoreAccount(u) {
    askConfirm({
        title: 'Restaurer ce compte ?',
        message: `Le compte de ${u.name} sera restauré et réactivé.`,
        confirmText: 'Restaurer',
        action: () => {
            router.post(`/super-admin/platform-admins/${u.id}/restaurer`, {}, { preserveScroll: true })
        },
    })
}

function formatDate(d) {
    if (!d) return 'Jamais'
    return new Date(d).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })
}
</script>
