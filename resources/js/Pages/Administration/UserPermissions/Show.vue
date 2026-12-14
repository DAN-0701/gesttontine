<template>
    <AppLayout>
        <div class="max-w-4xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Permissions Individuelles</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Utilisateur : <strong class="text-gray-900">{{ targetUser.name }}</strong> ({{ targetUser.email }}) ·
                        Rôle : <span class="capitalize font-semibold">{{ targetUser.role_model ? targetUser.role_model.nom : targetUser.role }}</span>
                    </p>
                </div>
                <Link href="/utilisateurs" class="text-xs text-[#1B6B4A] hover:underline font-bold">
                    ← Retour aux utilisateurs
                </Link>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                <p class="text-xs text-gray-600 leading-relaxed">
                    Vous pouvez accorder explicitement une permission supplémentaire ou révoquer un droit accordé par le rôle de base de cet utilisateur.
                </p>

                <!-- Recherche de permission -->
                <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                    <div class="relative flex-1">
                        <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher une permission (nom, description)..."
                            class="w-full pl-9 pr-3.5 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <span class="text-[11px] font-semibold text-gray-500 whitespace-nowrap">
                        {{ visiblePermissionCount }} permission(s) affichée(s)
                    </span>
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
                        <button
                            type="button"
                            @click="toggleGroupExpand(group.key)"
                            class="w-full flex items-center justify-between gap-3 px-4 py-3 bg-[#F5F5F0] hover:bg-[#EFEFEA] transition-colors cursor-pointer text-left"
                        >
                            <span class="flex items-center gap-2 min-w-0">
                                <ChevronDown :class="['w-4 h-4 text-gray-500 transition-transform duration-150 shrink-0', isGroupExpanded(group.key) ? 'rotate-180' : '']" />
                                <span class="text-xs font-bold text-gray-900 truncate">{{ group.label }}</span>
                            </span>
                            <span class="text-[10px] font-bold text-gray-500 whitespace-nowrap">
                                {{ groupActiveCount(group) }}/{{ group.items.length }} active(s)
                            </span>
                        </button>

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
                                            isGrantedByRole(p) ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500'
                                        ]">
                                            {{ isGrantedByRole(p) ? 'Accordée par le rôle' : 'Non accordée par le rôle' }}
                                        </span>
                                        <span
                                            v-if="userPerms[p.id] !== undefined"
                                            :class="[
                                                'text-[10px] font-bold px-2 py-0.5 rounded-full',
                                                userPerms[p.id].autorise ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                            ]"
                                        >
                                            {{ userPerms[p.id].autorise ? 'Droit individuel : accordé' : 'Droit individuel : révoqué' }}
                                        </span>
                                        <span :class="[
                                            'text-[10px] font-bold px-2 py-0.5 rounded-full',
                                            isEffectivelyActive(p) ? 'bg-emerald-600 text-white' : 'bg-gray-200 text-gray-600'
                                        ]">
                                            {{ isEffectivelyActive(p) ? 'Actif' : 'Inactif' }}
                                        </span>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 shrink-0">
                                    <button
                                        type="button"
                                        @click="togglePermission(p.id, true)"
                                        :class="[
                                            'px-2.5 py-1 rounded-lg border text-[10px] font-bold transition-colors cursor-pointer',
                                            userPerms[p.id] !== undefined && userPerms[p.id].autorise
                                                ? 'bg-emerald-600 text-white border-emerald-600'
                                                : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50'
                                        ]"
                                    >
                                        Autoriser
                                    </button>
                                    <button
                                        type="button"
                                        @click="togglePermission(p.id, false)"
                                        :class="[
                                            'px-2.5 py-1 rounded-lg border text-[10px] font-bold transition-colors cursor-pointer',
                                            userPerms[p.id] !== undefined && !userPerms[p.id].autorise
                                                ? 'bg-red-600 text-white border-red-600'
                                                : 'border-red-200 text-red-600 hover:bg-red-50'
                                        ]"
                                    >
                                        Révoquer
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { ChevronDown } from 'lucide-vue-next'
import AppLayout from '@/Layouts/AppLayout.vue'

const props = defineProps({
    targetUser: Object,
    allPermissions: {
        type: Array,
        default: () => [],
    },
    userPerms: {
        type: Object,
        default: () => ({}),
    },
    rolePermissionIds: {
        type: Array,
        default: () => [],
    },
    roleHasAllPermissions: {
        type: Boolean,
        default: false,
    },
})

const search = ref('')
const expandedGroups = ref({})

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

const rolePermissionIds = computed(() => (props.rolePermissionIds || []).map(Number))

const filteredGroups = computed(() => {
    const term = search.value.trim().toLowerCase()

    let baseGroups = props.allPermissions
    if (term !== '') {
        baseGroups = props.allPermissions.filter((p) => {
            const haystack = `${p.nom || ''} ${p.description || ''}`.toLowerCase()
            return haystack.includes(term)
        })
    }

    const usedIds = new Set()
    const groups = []

    for (const def of GROUP_DEFINITIONS) {
        const items = baseGroups.filter((p) => {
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

    const others = baseGroups.filter((p) => !usedIds.has(p.id))
    if (others.length > 0) {
        groups.push({ key: 'autres', label: 'Autres permissions', items: others })
    }

    return groups
})

const visiblePermissionCount = computed(() =>
    filteredGroups.value.reduce((total, group) => total + group.items.length, 0)
)

// Les groupes sont ouverts par défaut, et le sont automatiquement pendant une recherche.
function isGroupExpanded(key) {
    if (search.value.trim() !== '') {
        return true
    }

    return expandedGroups.value[key] !== false
}

function toggleGroupExpand(key) {
    expandedGroups.value[key] = !isGroupExpanded(key)
}

function isGrantedByRole(permission) {
    return props.roleHasAllPermissions || rolePermissionIds.value.includes(Number(permission.id))
}

function isEffectivelyActive(permission) {
    const override = props.userPerms?.[permission.id]

    if (override !== undefined && override !== null) {
        return !!override.autorise
    }

    return isGrantedByRole(permission)
}

function groupActiveCount(group) {
    return group.items.filter((p) => isEffectivelyActive(p)).length
}

function togglePermission(permissionId, autorise) {
    router.post(`/administration/utilisateurs/${props.targetUser.id}/permissions`, {
        permission_id: permissionId,
        autorise: autorise,
    }, { preserveScroll: true })
}
</script>
