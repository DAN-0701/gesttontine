<template>
    <SuperAdminLayout>
        <div class="max-w-5xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
                <div>
                    <Link href="/super-admin/platform-admins" class="text-xs text-[#1B6B4A] hover:underline font-bold inline-flex items-center gap-1">
                        ← Retour aux administrateurs plateforme
                    </Link>
                    <h1 class="text-2xl font-black text-gray-900 mt-2">
                        Permissions de {{ platformAdmin.name }}
                    </h1>
                    <p class="text-xs text-gray-500 mt-1">
                        {{ platformAdmin.email }} · Permissions globales accordées ou refusées par le Super Administrateur ou un administrateur habilité.
                    </p>
                </div>
                <span
                    :class="[
                        'px-2.5 py-1 rounded-full text-[10px] font-bold shrink-0',
                        platformAdmin.supprime
                            ? 'bg-red-100 text-red-700'
                            : platformAdmin.actif
                                ? 'bg-emerald-100 text-[#1B6B4A]'
                                : 'bg-amber-100 text-amber-800'
                    ]"
                >
                    {{ platformAdmin.supprime ? 'Supprimé' : platformAdmin.actif ? 'Actif' : 'Désactivé' }}
                </span>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                <p class="text-xs text-gray-600 leading-relaxed">
                    Toutes les permissions globales du rôle <span class="font-mono font-semibold">platform_admin</span> sont présentées par groupe avec leur état effectif.
                    Les permissions de niveau plateforme (<span class="font-mono">*_plateforme</span>) s'appliquent globalement dans toute l'application ;
                    les permissions associatives s'appliquent lorsque l'administrateur intervient dans une association sélectionnée, sauf refus explicite.
                    Vous pouvez accorder, refuser ou réinitialiser chaque permission individuellement ou par groupe.
                </p>
                <p v-if="!canEdit" class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2.5">
                    Consultation uniquement : vous ne pouvez pas modifier les permissions de cet Administrateur Plateforme
                    (compte protégé ou permission « Gérer les permissions des administrateurs plateforme » requise).
                </p>

                <div class="relative">
                    <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Rechercher une permission (nom, description)..."
                        class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                    />
                </div>

                <div v-if="filteredGroups.length === 0" class="py-10 text-center text-sm text-gray-400">
                    Aucune permission ne correspond à votre recherche.
                </div>

                <div v-else class="space-y-3">
                    <div
                        v-for="group in filteredGroups"
                        :key="group.key"
                        class="border border-gray-200 rounded-xl overflow-hidden"
                    >
                        <div class="px-4 py-3 bg-[#F5F5F0] flex flex-wrap items-center justify-between gap-2">
                            <button
                                type="button"
                                @click="toggleGroupExpand(group.key)"
                                class="flex items-center gap-2 text-left cursor-pointer"
                            >
                                <ChevronDown :class="['w-4 h-4 text-gray-500 transition-transform duration-150', isGroupExpanded(group.key) ? 'rotate-180' : '']" />
                                <span class="text-xs font-bold text-gray-900">{{ group.label }}</span>
                                <span class="text-[10px] font-bold text-gray-500">
                                    {{ groupActiveCount(group) }}/{{ group.items.length }} accordée(s)
                                </span>
                            </button>
                            <div class="flex items-center gap-1.5" v-if="canEdit && !platformAdmin.supprime">
                                <button
                                    type="button"
                                    @click="setGroupPermissions(group, true)"
                                    class="px-2.5 py-1 rounded-lg bg-emerald-50 text-[#1B6B4A] hover:bg-emerald-100 text-[10px] font-bold cursor-pointer"
                                >
                                    Tout accorder
                                </button>
                                <button
                                    type="button"
                                    @click="setGroupPermissions(group, false)"
                                    class="px-2.5 py-1 rounded-lg bg-red-50 text-red-700 hover:bg-red-100 text-[10px] font-bold cursor-pointer"
                                >
                                    Tout refuser
                                </button>
                                <button
                                    v-if="groupHasResettableOverrides(group)"
                                    type="button"
                                    @click="resetGroupPermissions(group)"
                                    class="px-2.5 py-1 rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 text-[10px] font-bold cursor-pointer"
                                >
                                    Réinitialiser le groupe
                                </button>
                            </div>
                        </div>

                        <div v-show="isGroupExpanded(group.key)" class="divide-y divide-gray-100 bg-white">
                            <div
                                v-for="p in group.items"
                                :key="p.id"
                                class="py-3 px-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 hover:bg-gray-50/60"
                            >
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-gray-900">{{ p.description || p.nom }}</p>
                                    <p class="text-[11px] text-gray-400 font-mono">{{ p.nom }}</p>
                                    <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                                        <span :class="[
                                            'text-[10px] font-bold px-2 py-0.5 rounded-full',
                                            effectiveState(p).badgeClass
                                        ]">
                                            {{ effectiveState(p).label }}
                                        </span>
                                        <span
                                            v-if="effectiveState(p).locked"
                                            class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800"
                                        >
                                            Verrouillée Super Admin
                                        </span>
                                        <span
                                            v-if="isNonInheritable(p)"
                                            class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600"
                                        >
                                            Délégation explicite requise
                                        </span>
                                    </div>
                                </div>

                                <div v-if="canEdit && !platformAdmin.supprime" class="flex flex-wrap items-center gap-2 shrink-0">
                                    <button
                                        type="button"
                                        :disabled="isLockedForActor(p)"
                                        @click="setPermission(p.id, true)"
                                        :class="[
                                            'px-2.5 py-1 rounded-lg border text-[10px] font-bold',
                                            isLockedForActor(p) ? 'opacity-40 cursor-not-allowed border-gray-200 text-gray-400' : 'cursor-pointer',
                                            !isLockedForActor(p) && effectiveState(p).granted
                                                ? 'bg-emerald-600 text-white border-emerald-600'
                                                : !isLockedForActor(p) ? 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' : ''
                                        ]"
                                    >
                                        Accorder
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="isLockedForActor(p)"
                                        @click="setPermission(p.id, false)"
                                        :class="[
                                            'px-2.5 py-1 rounded-lg border text-[10px] font-bold',
                                            isLockedForActor(p) ? 'opacity-40 cursor-not-allowed border-gray-200 text-gray-400' : 'cursor-pointer',
                                            !isLockedForActor(p) && !effectiveState(p).granted
                                                ? 'bg-red-600 text-white border-red-600'
                                                : !isLockedForActor(p) ? 'border-red-200 text-red-600 hover:bg-red-50' : ''
                                        ]"
                                    >
                                        Refuser
                                    </button>
                                    <button
                                        v-if="effectiveState(p).hasOverride"
                                        type="button"
                                        :disabled="isLockedForActor(p)"
                                        @click="resetPermission(p.id)"
                                        :class="[
                                            'px-2.5 py-1 rounded-lg border text-[10px] font-bold',
                                            isLockedForActor(p)
                                                ? 'opacity-40 cursor-not-allowed border-gray-200 text-gray-400'
                                                : 'border-gray-300 text-gray-700 hover:bg-gray-100 cursor-pointer'
                                        ]"
                                    >
                                        Réinitialiser
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { ChevronDown, Search } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import { groupPlatformPermissionsList } from '@/utils/permissions'
import { askConfirm } from '@/utils/confirm'

const props = defineProps({
    platformAdmin: { type: Object, required: true },
    platformPermissions: { type: Array, default: () => [] },
    rolePermissionIds: { type: Array, default: () => [] },
    nonInheritablePermissions: { type: Array, default: () => [] },
    canEdit: { type: Boolean, default: true },
    canManagePermissions: { type: Boolean, default: true },
    isSuperAdmin: { type: Boolean, default: false },
})

const search = ref('')
const expandedGroups = ref({})

const rolePermissionIds = computed(() => new Set((props.rolePermissionIds || []).map(Number)))
const nonInheritableSet = computed(() => new Set(props.nonInheritablePermissions || []))

const filteredGroups = computed(() => {
    const term = search.value.trim().toLowerCase()
    const base = term
        ? props.platformPermissions.filter((p) =>
            `${p.nom || ''} ${p.description || ''}`.toLowerCase().includes(term)
        )
        : props.platformPermissions
    return groupPlatformPermissionsList(base)
})

function isGroupExpanded(key) {
    return expandedGroups.value[key] !== false
}

function toggleGroupExpand(key) {
    expandedGroups.value[key] = !isGroupExpanded(key)
}

function isNonInheritable(permission) {
    return nonInheritableSet.value.has(permission.nom)
}

function isLockedForActor(permission) {
    if (props.isSuperAdmin) return false
    const override = props.platformAdmin.user_perms?.[permission.id]
    return !!(override && override.locked_by_superadmin)
}

function effectiveState(permission) {
    const override = props.platformAdmin.user_perms?.[permission.id]
    if (override !== undefined && override !== null) {
        if (override.autorise) {
            return {
                granted: true,
                hasOverride: true,
                locked: !!override.locked_by_superadmin,
                label: 'Accordée — Individuelle',
                badgeClass: 'bg-teal-100 text-teal-800',
            }
        }
        return {
            granted: false,
            hasOverride: true,
            locked: !!override.locked_by_superadmin,
            label: 'Refusée — Individuelle',
            badgeClass: 'bg-red-100 text-red-800',
        }
    }

    if (rolePermissionIds.value.has(Number(permission.id)) && !isNonInheritable(permission)) {
        return {
            granted: true,
            hasOverride: false,
            locked: false,
            label: 'Accordée — Héritée du rôle',
            badgeClass: 'bg-emerald-100 text-emerald-800',
        }
    }

    return {
        granted: false,
        hasOverride: false,
        locked: false,
        label: 'Non attribuée',
        badgeClass: 'bg-gray-100 text-gray-600',
    }
}

function groupActiveCount(group) {
    return group.items.filter((p) => effectiveState(p).granted).length
}

function groupHasResettableOverrides(group) {
    return group.items.some((p) => effectiveState(p).hasOverride && !isLockedForActor(p))
}

function setPermission(permissionId, autorise) {
    const perm = props.platformPermissions.find((p) => Number(p.id) === Number(permissionId))
    const label = perm ? (perm.description || perm.nom) : `Permission #${permissionId}`
    askConfirm({
        title: autorise ? 'Accorder cette permission ?' : 'Retirer cette permission ?',
        message: `Voulez-vous ${autorise ? 'accorder' : 'retirer'} « ${label} » à ${props.platformAdmin.name} ?`,
        confirmText: autorise ? 'Accorder' : 'Retirer',
        isDanger: !autorise,
        action: () => {
            router.post(`/super-admin/platform-admins/${props.platformAdmin.id}/permissions`, {
                permission_id: permissionId,
                autorise,
            }, { preserveScroll: true })
        },
    })
}

function setGroupPermissions(group, autorise) {
    askConfirm({
        title: autorise ? `Accorder tout le groupe « ${group.label} » ?` : `Retirer tout le groupe « ${group.label} » ?`,
        message: `Cela va ${autorise ? 'accorder' : 'retirer'} ${group.items.length} permission(s) pour ${props.platformAdmin.name}.`,
        confirmText: autorise ? 'Tout accorder' : 'Tout retirer',
        isDanger: !autorise,
        action: () => {
            router.post(`/super-admin/platform-admins/${props.platformAdmin.id}/permissions/groupe`, {
                permission_ids: group.items.map((p) => p.id),
                autorise,
            }, { preserveScroll: true })
        },
    })
}

function resetPermission(permissionId) {
    const perm = props.platformPermissions.find((p) => Number(p.id) === Number(permissionId))
    const label = perm ? (perm.description || perm.nom) : `Permission #${permissionId}`
    askConfirm({
        title: 'Réinitialiser cette permission ?',
        message: `« ${label} » reviendra à la valeur par défaut du rôle platform_admin pour ${props.platformAdmin.name}.`,
        confirmText: 'Réinitialiser',
        action: () => {
            router.post(`/super-admin/platform-admins/${props.platformAdmin.id}/permissions/reset`, {
                permission_id: permissionId,
            }, { preserveScroll: true })
        },
    })
}

function resetGroupPermissions(group) {
    const ids = group.items
        .filter((p) => effectiveState(p).hasOverride && !isLockedForActor(p))
        .map((p) => p.id)
    if (!ids.length) return
    askConfirm({
        title: `Réinitialiser le groupe « ${group.label} » ?`,
        message: `${ids.length} décision(s) individuelle(s) seront supprimées pour revenir aux valeurs du rôle platform_admin.`,
        confirmText: 'Réinitialiser',
        action: () => {
            router.post(`/super-admin/platform-admins/${props.platformAdmin.id}/permissions/reset`, {
                permission_ids: ids,
            }, { preserveScroll: true })
        },
    })
}
</script>
