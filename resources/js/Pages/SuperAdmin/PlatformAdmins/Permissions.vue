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
                    Chaque permission est présentée par groupe avec son état effectif (accordée ou refusée).
                    Vous pouvez accorder ou retirer une permission individuellement, ou agir sur l'ensemble d'un groupe.
                    Les décisions sont enregistrées dans le journal d'audit et s'appliquent dans toutes les associations.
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
                                            effectiveState(p).granted
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-red-100 text-red-800'
                                        ]">
                                            {{ effectiveState(p).granted ? 'Accordée' : 'Refusée' }}
                                        </span>
                                        <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">
                                            {{ effectiveState(p).source === 'superadmin' ? 'Décision explicite' : 'Héritée du rôle' }}
                                        </span>
                                    </div>
                                </div>

                                <div v-if="canEdit && !platformAdmin.supprime" class="flex items-center gap-2 shrink-0">
                                    <button
                                        type="button"
                                        @click="setPermission(p.id, true)"
                                        :class="[
                                            'px-2.5 py-1 rounded-lg border text-[10px] font-bold cursor-pointer',
                                            effectiveState(p).granted
                                                ? 'bg-emerald-600 text-white border-emerald-600'
                                                : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50'
                                        ]"
                                    >
                                        Accorder
                                    </button>
                                    <button
                                        type="button"
                                        @click="setPermission(p.id, false)"
                                        :class="[
                                            'px-2.5 py-1 rounded-lg border text-[10px] font-bold cursor-pointer',
                                            !effectiveState(p).granted
                                                ? 'bg-red-600 text-white border-red-600'
                                                : 'border-red-200 text-red-600 hover:bg-red-50'
                                        ]"
                                    >
                                        Refuser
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
    canEdit: { type: Boolean, default: true },
    canManagePermissions: { type: Boolean, default: true },
})

const search = ref('')
const expandedGroups = ref({})

const rolePermissionIds = computed(() => new Set((props.rolePermissionIds || []).map(Number)))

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

function effectiveState(permission) {
    const override = props.platformAdmin.user_perms?.[permission.id]
    if (override !== undefined && override !== null) {
        return { granted: !!override.autorise, source: 'superadmin' }
    }
    return { granted: rolePermissionIds.value.has(Number(permission.id)), source: 'role' }
}

function groupActiveCount(group) {
    return group.items.filter((p) => effectiveState(p).granted).length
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
</script>
