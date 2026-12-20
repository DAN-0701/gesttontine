<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2.5">
                        <Shield class="w-6 h-6 text-[#1B6B4A]" />
                        <span>Rôles de l'Association</span>
                    </h1>
                    <p class="text-xs text-gray-500 mt-1">Créez, modifiez ou suspendez les rôles de votre association avec leurs permissions par groupe.</p>
                </div>

                <button
                    v-if="canManageRoles"
                    type="button"
                    @click="openCreate"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm transition-all cursor-pointer"
                >
                    <Plus class="w-4 h-4" />
                    <span>Nouveau Rôle</span>
                </button>
            </div>

            <!-- Cartes compactes et repliables -->
            <div class="grid md:grid-cols-2 gap-4 items-start">
                <div
                    v-for="role in roles"
                    :key="role.id"
                    :class="[
                        'bg-white rounded-2xl border p-4 shadow-2xs transition-all',
                        roleIsAvailable(role) ? 'border-gray-200' : 'border-amber-200 bg-amber-50/20 opacity-85'
                    ]"
                >
                    <!-- Vue compacte -->
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="text-sm font-extrabold text-gray-900 capitalize">{{ role.nom }}</h3>
                                <span :class="role.is_global
                                    ? 'bg-blue-100 text-blue-800'
                                    : 'bg-gray-100 text-gray-700'"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase"
                                >
                                    {{ role.is_global ? 'Base' : 'Local' }}
                                </span>
                                <span :class="[
                                    'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase',
                                    roleIsAvailable(role) ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'
                                ]">
                                    {{ roleStatusLabel(role) }}
                                </span>
                                <span
                                    v-if="role.is_global && role.permissions_customized"
                                    class="px-2 py-0.5 rounded-full bg-violet-100 text-violet-800 text-[10px] font-bold uppercase"
                                >
                                    Permissions personnalisées
                                </span>
                                <span class="px-2 py-0.5 rounded-full bg-[#F5F5F0] text-gray-700 text-[10px] font-bold">
                                    {{ role.permissions.length }} permission{{ role.permissions.length > 1 ? 's' : '' }}
                                </span>
                            </div>
                            <p class="text-xs text-gray-500 mt-1 line-clamp-1">
                                {{ role.description || (role.is_global ? 'Rôle proposé par la plateforme' : 'Rôle association') }}
                                <span v-if="role.is_global && roles.some(local => !local.is_global && local.nom === role.nom)" class="font-semibold text-blue-700">
                                    · Remplacé par le rôle local de même nom
                                </span>
                            </p>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            <button
                                v-if="canCustomizeRoles && role.is_global && role.statut"
                                type="button"
                                @click="openEdit(role)"
                                title="Personnaliser les permissions pour cette association"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-[#1B6B4A] hover:bg-[#145338] text-white text-[11px] font-bold cursor-pointer"
                            >
                                <Pencil class="w-3 h-3" />
                                <span>Personnaliser</span>
                            </button>
                            <button
                                v-if="canCustomizeRoles && !role.is_global"
                                type="button"
                                @click="openEdit(role)"
                                title="Modifier le rôle"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-gray-300 text-[11px] font-bold text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                <Pencil class="w-3 h-3" />
                                <span>Modifier</span>
                            </button>
                            <button
                                v-if="canManageRoles"
                                type="button"
                                @click="toggleRole(role)"
                                :disabled="role.is_global && !role.statut"
                                :title="role.is_global ? 'Activer ou désactiver ce rôle pour cette association' : ''"
                                :class="roleIsAvailable(role)
                                    ? 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100'
                                    : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-[11px] font-bold enabled:cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <Ban v-if="roleIsAvailable(role)" class="w-3 h-3" />
                                <CheckCircle2 v-else class="w-3 h-3" />
                                <span>{{ role.is_global
                                    ? (!role.statut ? 'Indisponible' : (role.association_actif ? 'Désactiver ici' : 'Réactiver ici'))
                                    : (role.statut ? 'Suspendre' : 'Réactiver') }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Bouton Déplier / Replier -->
                    <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between">
                        <button
                            type="button"
                            @click="toggleCardExpand(role.id)"
                            class="inline-flex items-center gap-1.5 text-xs font-bold text-[#1B6B4A] hover:text-[#145338] cursor-pointer"
                        >
                            <ChevronDown :class="['w-4 h-4 transition-transform duration-150', expandedCards[role.id] ? 'rotate-180' : '']" />
                            <span>{{ expandedCards[role.id] ? 'Masquer les permissions' : 'Voir les permissions' }}</span>
                        </button>
                    </div>

                    <!-- Contenu déplié : Permissions groupées -->
                    <div v-if="expandedCards[role.id]" class="mt-3 pt-3 border-t border-gray-100 space-y-2.5">
                        <div v-if="groupedRolePermissions(role).length === 0" class="text-xs text-gray-400 italic py-1">
                            Aucune permission assignée à ce rôle.
                        </div>
                        <div
                            v-for="grp in groupedRolePermissions(role)"
                            :key="grp.key"
                            class="bg-[#F8F9FA] rounded-xl p-2.5 border border-gray-100"
                        >
                            <p class="text-[11px] font-bold text-gray-800 mb-1.5">{{ grp.label }} ({{ grp.items.length }})</p>
                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="p in grp.items"
                                    :key="p.id"
                                    class="px-2 py-0.5 rounded-md bg-white border border-gray-200 text-gray-700 text-[10px] font-medium"
                                >
                                    {{ p.description || p.nom }}
                                </span>
                            </div>
                        </div>

                        <div class="flex justify-end gap-2 pt-1">
                            <button
                                v-if="canCustomizeRoles && role.is_global && role.permissions_customized"
                                type="button"
                                @click="resetBaseRolePermissions(role)"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50 text-[11px] font-bold cursor-pointer"
                            >
                                <span>Restaurer les permissions de base</span>
                            </button>
                            <button
                                v-if="canCustomizeRoles && !role.is_global"
                                type="button"
                                @click="openEdit(role)"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#1B6B4A] hover:bg-[#145338] text-white text-[11px] font-bold cursor-pointer"
                            >
                                <Pencil class="w-3 h-3" />
                                <span>Modifier les permissions</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- MODAL CRÉATION / MODIFICATION RÔLE -->
            <div v-if="showModal" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl border border-gray-200 space-y-5 max-h-[90vh] flex flex-col">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100 shrink-0">
                        <h3 class="text-base font-bold text-gray-900 flex items-center gap-2">
                            <Shield class="w-4 h-4 text-[#1B6B4A]" />
                            <span>{{ editingRole?.is_global
                                ? `Personnaliser les permissions : ${editingRole.nom}`
                                : (editingRole ? `Modifier le rôle : ${editingRole.nom}` : 'Créer un nouveau rôle') }}</span>
                        </h3>
                        <button type="button" @click="showModal = false" class="text-gray-400 hover:text-gray-600 cursor-pointer">
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <form @submit.prevent="submitRole" class="space-y-4 overflow-y-auto pr-1 flex-1">
                        <div v-if="!editingRole?.is_global">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nom du rôle *</label>
                            <input v-model="roleForm.nom" type="text" required placeholder="Ex: auditeur" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" />
                        </div>
                        <div v-if="!editingRole?.is_global">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Description</label>
                            <input v-model="roleForm.description" type="text" placeholder="Description courte..." class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" />
                        </div>
                        <p v-if="editingRole?.is_global" class="rounded-lg bg-blue-50 border border-blue-100 p-3 text-xs text-blue-800">
                            Ces changements s'appliquent uniquement à votre association. Les permissions du rôle de base restent inchangées pour les autres associations.
                        </p>

                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <label class="block text-xs font-semibold text-gray-700">Permissions par groupe :</label>
                                <span class="text-[11px] text-gray-500">{{ roleForm.permission_ids.length }} sélectionnée(s)</span>
                            </div>

                            <div class="space-y-2">
                                <div
                                    v-for="group in permissionGroups"
                                    :key="group.key"
                                    class="border border-gray-200 rounded-xl overflow-hidden bg-gray-50"
                                >
                                    <div class="flex items-center justify-between px-3 py-2.5 bg-white">
                                        <label class="flex items-center gap-2.5 text-xs font-bold text-gray-800 cursor-pointer select-none flex-1">
                                            <input
                                                type="checkbox"
                                                :checked="isGroupAllSelected(group)"
                                                :indeterminate.prop="isGroupPartiallySelected(group)"
                                                @change="toggleGroupSelection(group)"
                                                class="rounded text-[#1B6B4A] focus:ring-[#1B6B4A] cursor-pointer"
                                            />
                                            <span>{{ group.label }}</span>
                                            <span class="text-[10px] font-semibold text-gray-400">
                                                ({{ countSelectedInGroup(group) }}/{{ group.items.length }})
                                            </span>
                                        </label>

                                        <button
                                            type="button"
                                            @click="toggleGroupExpand(group.key)"
                                            class="p-1 rounded-lg hover:bg-gray-100 text-gray-500 transition-transform cursor-pointer"
                                            :title="expandedGroups[group.key] ? 'Masquer les sous-droits' : 'Afficher les sous-droits'"
                                        >
                                            <ChevronDown :class="['w-4 h-4 transition-transform duration-150', expandedGroups[group.key] ? 'rotate-180' : '']" />
                                        </button>
                                    </div>

                                    <div v-show="expandedGroups[group.key]" class="px-4 py-2.5 space-y-1.5 border-t border-gray-100 bg-gray-50">
                                        <label
                                            v-for="p in group.items"
                                            :key="p.id"
                                            class="flex items-center gap-2 text-xs text-gray-700 cursor-pointer py-0.5"
                                        >
                                            <input
                                                type="checkbox"
                                                :value="p.id"
                                                v-model="roleForm.permission_ids"
                                                class="rounded text-[#1B6B4A] focus:ring-[#1B6B4A] cursor-pointer"
                                            />
                                            <span>{{ p.description || p.nom }}</span>
                                        </label>
                                    </div>
                                </div>
                                <p v-if="roleForm.errors.permission_ids" class="mt-2 text-xs text-red-600">
                                    {{ roleForm.errors.permission_ids }}
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                            <button type="button" @click="showModal = false" class="inline-flex items-center gap-1.5 px-4 py-2 border border-gray-300 rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">
                                <X class="w-3.5 h-3.5" />
                                <span>Annuler</span>
                            </button>
                            <button type="submit" :disabled="roleForm.processing" class="inline-flex items-center gap-1.5 px-5 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-lg disabled:opacity-50 cursor-pointer">
                                <Save class="w-3.5 h-3.5" />
                                <span>{{ editingRole ? 'Mettre à jour' : 'Enregistrer le rôle' }}</span>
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
import { router, useForm } from '@inertiajs/vue3'
import { Shield, Plus, Pencil, Ban, CheckCircle2, ChevronDown, Save, X } from 'lucide-vue-next'
import AppLayout from '@/Layouts/AppLayout.vue'
import { groupPermissionsList } from '@/utils/permissions'

const props = defineProps({
    roles: Array,
    permissions: Array,
    canCustomizeRoles: Boolean,
    canManageRoles: Boolean,
})

const showModal = ref(false)
const editingRole = ref(null)
const expandedGroups = ref({})
const expandedCards = ref({})

const roleForm = useForm({
    nom: '',
    description: '',
    permission_ids: [],
})

const permissionGroups = computed(() => groupPermissionsList(props.permissions))

function groupedRolePermissions(role) {
    return groupPermissionsList(role.permissions || [])
}

function toggleCardExpand(roleId) {
    expandedCards.value[roleId] = !expandedCards.value[roleId]
}

function toggleGroupExpand(key) {
    expandedGroups.value[key] = !expandedGroups.value[key]
}

function countSelectedInGroup(group) {
    const selected = new Set(roleForm.permission_ids)
    return group.items.filter(p => selected.has(p.id)).length
}

function isGroupAllSelected(group) {
    return group.items.length > 0 && countSelectedInGroup(group) === group.items.length
}

function isGroupPartiallySelected(group) {
    const count = countSelectedInGroup(group)
    return count > 0 && count < group.items.length
}

function toggleGroupSelection(group) {
    const groupIds = group.items.map(p => p.id)
    if (isGroupAllSelected(group)) {
        roleForm.permission_ids = roleForm.permission_ids.filter(id => !groupIds.includes(id))
    } else {
        const merged = new Set([...roleForm.permission_ids, ...groupIds])
        roleForm.permission_ids = Array.from(merged)
    }
}

function openCreate() {
    editingRole.value = null
    roleForm.reset()
    roleForm.permission_ids = []
    expandedGroups.value = {}
    showModal.value = true
}

function openEdit(role) {
    if (role.is_global && !role.statut) return
    editingRole.value = role
    roleForm.nom = role.nom
    roleForm.description = role.description || ''
    roleForm.permission_ids = (role.permissions || []).map(p => p.id)
    expandedGroups.value = {}
    showModal.value = true
}

function submitRole() {
    const url = editingRole.value?.is_global
        ? `/administration/roles/base/${editingRole.value.id}/permissions`
        : (editingRole.value
            ? `/administration/roles/${editingRole.value.id}`
            : '/administration/roles')

    roleForm.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false
            editingRole.value = null
            roleForm.reset()
        },
    })
}

function resetBaseRolePermissions(role) {
    router.post(`/administration/roles/base/${role.id}/permissions/reset`, {}, { preserveScroll: true })
}

function toggleRole(role) {
    const url = role.is_global
        ? `/administration/roles/base/${role.id}/toggle`
        : `/administration/roles/${role.id}/toggle`
    router.post(url, {}, { preserveScroll: true })
}

function roleIsAvailable(role) {
    return role.is_global
        ? role.statut && role.association_actif
        : role.statut
}

function roleStatusLabel(role) {
    if (!role.is_global) return role.statut ? 'Actif' : 'Suspendu'
    if (!role.statut) return 'Inactif plateforme'
    return role.association_actif ? 'Disponible ici' : 'Désactivé ici'
}
</script>
