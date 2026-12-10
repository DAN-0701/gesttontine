<template>
    <SuperAdminLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2.5">
                        <Shield class="w-6 h-6 text-[#1B6B4A]" />
                        <span>Rôles Utilisateurs Globaux</span>
                    </h1>
                    <p class="text-xs text-gray-500 mt-1">Créez, modifiez, activez ou supprimez les rôles proposés par défaut à toutes les associations. Un rôle créé par une association reste prioritaire dans celle-ci.</p>
                </div>

                <button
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
                        role.statut ? 'border-gray-200' : 'border-amber-200 bg-amber-50/20 opacity-85'
                    ]"
                >
                    <!-- Vue compacte -->
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="text-sm font-extrabold text-gray-900 capitalize">{{ role.nom }}</h3>
                                <span :class="[
                                    'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase',
                                    role.statut ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'
                                ]">
                                    {{ role.statut ? 'Actif' : 'Suspendu' }}
                                </span>
                                <span class="px-2 py-0.5 rounded-full bg-[#F5F5F0] text-gray-700 text-[10px] font-bold">
                                    {{ role.permissions.length }} permission{{ role.permissions.length > 1 ? 's' : '' }}
                                </span>
                            </div>
                            <p class="text-xs text-gray-500 mt-1 line-clamp-1">{{ role.description || 'Rôle global' }}</p>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            <button
                                type="button"
                                @click="openEdit(role)"
                                title="Modifier le rôle"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-gray-300 text-[11px] font-bold text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                <Pencil class="w-3 h-3" />
                                <span>Modifier</span>
                            </button>
                            <button
                                type="button"
                                @click="toggleRole(role)"
                                :class="role.statut
                                    ? 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100'
                                    : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-[11px] font-bold cursor-pointer"
                            >
                                <Ban v-if="role.statut" class="w-3 h-3" />
                                <CheckCircle2 v-else class="w-3 h-3" />
                                <span>{{ role.statut ? 'Désactiver' : 'Activer' }}</span>
                            </button>
                            <button
                                type="button"
                                @click="supprimerRole(role)"
                                title="Supprimer le rôle"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-red-200 bg-red-50 text-red-700 hover:bg-red-100 text-[11px] font-bold cursor-pointer"
                            >
                                <Trash2 class="w-3 h-3" />
                                <span>Supprimer</span>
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

                        <div class="flex justify-end pt-1">
                            <button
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
                            <span>{{ editingRole ? `Modifier le rôle : ${editingRole.nom}` : 'Créer un nouveau rôle' }}</span>
                        </h3>
                        <button type="button" @click="showModal = false" class="text-gray-400 hover:text-gray-600 cursor-pointer">
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <form @submit.prevent="submitRole" class="space-y-4 overflow-y-auto pr-1 flex-1">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nom du rôle *</label>
                            <input v-model="roleForm.nom" type="text" required placeholder="Ex: auditeur" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Description</label>
                            <input v-model="roleForm.description" type="text" placeholder="Description courte..." class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" />
                        </div>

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
    </SuperAdminLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import { Shield, Plus, Pencil, Ban, CheckCircle2, ChevronDown, Save, X, Trash2 } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'

const props = defineProps({
    roles: Array,
    permissions: Array,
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

const GROUP_DEFINITIONS = [
    { key: 'membres', label: 'Membres', names: ['voir_membres', 'creer_membre', 'modifier_membre', 'supprimer_membre'] },
    { key: 'cycles', label: 'Cycles & Tours', names: ['voir_cycles', 'creer_cycle', 'demarrer_cycle', 'cloturer_cycle', 'cloturer_tour', 'changer_beneficiaire', 'relancer_cycle', 'retirer_membre'] },
    { key: 'paiements', label: 'Paiements, Cotisations & Cautions', names: ['voir_cotisations', 'enregistrer_paiement', 'enregistrer_paiement_manuel', 'corriger_paiement', 'annuler_paiement', 'utiliser_caution'] },
    { key: 'penalites', label: 'Pénalités', names: ['penalite.consulter', 'penalite.appliquer', 'penalite.annuler', 'parametre_penalite.gerer', 'regle_penalite.gerer', 'payer_penalite', 'annuler_penalite', 'voir_parametres_penalites', 'voir_regles_penalites'] },
    { key: 'moyens_paiement', label: 'Moyens de paiement', names: ['voir_moyens_paiement', 'consulter_moyens_paiement', 'creer_moyen_paiement', 'modifier_moyen_paiement', 'activer_moyen_paiement', 'desactiver_moyen_paiement'] },
    { key: 'administration', label: 'Administration & Consultation', names: ['voir_utilisateurs', 'creer_utilisateur', 'modifier_utilisateur', 'voir_roles', 'gerer_roles', 'voir_statuts_utilisateurs', 'creer_statut_user', 'modifier_statut_user', 'voir_charte', 'gerer_charte', 'voir_abonnement', 'consulter', 'voir_journal_audit'] },
    { key: 'parametrage', label: 'Paramétrage (statuts, pièces, périodicités, devises)', names: ['voir_statuts_membres', 'creer_statut_membre', 'modifier_statut_membre', 'voir_types_pieces', 'creer_type_piece', 'modifier_type_piece', 'voir_periodicites', 'creer_periodicite', 'modifier_periodicite', 'voir_devises', 'modifier_devise'] },
    { key: 'cautions', label: 'Modèles de cautions', names: ['voir_cautions', 'creer_caution', 'modifier_caution'] },
]

function groupPermissionsList(perms) {
    const usedIds = new Set()
    const groups = []

    for (const def of GROUP_DEFINITIONS) {
        const items = (perms || []).filter(p => {
            if (def.names.includes(p.nom)) {
                usedIds.add(p.id)
                return true
            }
            return false
        })
        if (items.length > 0) {
            groups.push({ key: def.key, label: def.label, items })
        }
    }

    const others = (perms || []).filter(p => !usedIds.has(p.id))
    if (others.length > 0) {
        groups.push({ key: 'autres', label: 'Autres permissions', items: others })
    }

    return groups
}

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
    editingRole.value = role
    roleForm.nom = role.nom
    roleForm.description = role.description || ''
    roleForm.permission_ids = (role.permissions || []).map(p => p.id)
    expandedGroups.value = {}
    showModal.value = true
}

function submitRole() {
    const url = editingRole.value
        ? `/super-admin/roles/${editingRole.value.id}`
        : '/super-admin/roles'

    roleForm.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false
            editingRole.value = null
            roleForm.reset()
        },
    })
}

function toggleRole(role) {
    router.post(`/super-admin/roles/${role.id}/toggle`, {}, { preserveScroll: true })
}

function supprimerRole(role) {
    if (confirm(`Supprimer le rôle global « ${role.nom} » ? (suppression logique)`)) {
        router.post(`/super-admin/roles/${role.id}/supprimer`, {}, { preserveScroll: true })
    }
}
</script>
