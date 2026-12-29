<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Types de Pièces d'Identité</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Gérez dynamiquement les pièces acceptées pour les membres de l'association (pièces de base + pièces personnalisées).
                    </p>
                </div>

                <button
                    v-if="can('creer_type_piece')"
                    type="button"
                    @click="openAjouter"
                    class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs transition-colors cursor-pointer whitespace-nowrap"
                >
                    + Ajouter une pièce
                </button>
            </div>

            <!-- Tableau des pièces -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par code, nom ou description..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="origineFilter" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">Toutes les origines</option>
                        <option value="global">De base (Plateforme)</option>
                        <option value="local">Personnalisée</option>
                    </select>
                    <select v-model="statutFilter" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">Tous les statuts</option>
                        <option value="actif">Active</option>
                        <option value="inactif">Désactivée</option>
                    </select>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Code</th>
                                <th class="p-3.5">Nom de la pièce</th>
                                <th class="p-3.5">Description</th>
                                <th class="p-3.5">Origine</th>
                                <th class="p-3.5 text-center">Statut</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="p in filteredPieces" :key="p.id" class="hover:bg-gray-50/50">
                                <td class="p-3.5 font-mono font-bold text-gray-900">{{ p.code_piece }}</td>
                                <td class="p-3.5 font-semibold text-gray-900">{{ p.nom_piece }}</td>
                                <td class="p-3.5 text-gray-500">{{ p.description || '—' }}</td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        p.association_id ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-700'
                                    ]">
                                        {{ p.association_id ? 'Personnalisée' : 'De base (Plateforme)' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        p.statut ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ p.statut ? 'Active' : 'Désactivée' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <button
                                            v-if="p.peut_modifier && can('modifier_type_piece')"
                                            type="button"
                                            @click="openModifier(p)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                        >
                                            Modifier
                                        </button>
                                        <button
                                            v-if="p.statut ? can('desactiver_type_piece') : can('activer_type_piece')"
                                            type="button"
                                            @click="toggleStatut(p)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                        >
                                            {{ p.statut ? 'Désactiver' : 'Activer' }}
                                        </button>
                                        <button
                                            v-if="p.peut_modifier && can('supprimer_type_piece')"
                                            type="button"
                                            @click="supprimer(p)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-red-200 text-red-600 hover:bg-red-50 cursor-pointer"
                                        >
                                            Supprimer
                                        </button>
                                        <button
                                            v-if="!p.peut_modifier && (can('creer_type_piece') || can('modifier_type_piece'))"
                                            type="button"
                                            @click="personnaliser(p)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-[#1B6B4A]/30 text-[#1B6B4A] hover:bg-emerald-50 cursor-pointer"
                                        >
                                            Personnaliser
                                        </button>
                                        <span
                                            v-if="!p.peut_modifier && !can('creer_type_piece') && !can('modifier_type_piece') && !(p.statut ? can('desactiver_type_piece') : can('activer_type_piece'))"
                                            class="text-[10px] text-gray-400"
                                        >
                                            Géré par la plateforme
                                        </span>
                                        <span
                                            v-if="p.peut_modifier && !can('modifier_type_piece') && !(p.statut ? can('desactiver_type_piece') : can('activer_type_piece')) && !can('supprimer_type_piece')"
                                            class="text-[10px] text-gray-400"
                                        >
                                            Action non autorisée
                                        </span>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="filteredPieces.length === 0">
                                <td colspan="6" class="p-8 text-center text-gray-400">
                                    Aucun type de pièce d'identité disponible.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Formulaire modal : Ajouter / Modifier -->
        <div
            v-if="showModal"
            class="fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="fermerModal"
        >
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h2 class="text-base font-bold text-gray-900">
                        {{ pieceEnEdition ? 'Modifier la pièce' : 'Ajouter une pièce' }}
                    </h2>
                    <button type="button" @click="fermerModal" class="text-gray-400 hover:text-gray-600 text-xl leading-none cursor-pointer">
                        &times;
                    </button>
                </div>

                <form @submit.prevent="soumettre" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Code *</label>
                        <input
                            v-model="form.code_piece"
                            type="text"
                            required
                            :disabled="!!pieceEnEdition"
                            placeholder="Ex : CARTE_CONSULAIRE"
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm uppercase focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] disabled:bg-gray-100 disabled:text-gray-500"
                        />
                        <p v-if="form.errors.code_piece" class="text-xs text-red-600 mt-1">{{ form.errors.code_piece }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Nom de la pièce *</label>
                        <input
                            v-model="form.nom_piece"
                            type="text"
                            required
                            placeholder="Ex : Carte Consulaire"
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="form.errors.nom_piece" class="text-xs text-red-600 mt-1">{{ form.errors.nom_piece }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Description (optionnel)</label>
                        <input
                            v-model="form.description"
                            type="text"
                            placeholder="Précision utile"
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="form.errors.description" class="text-xs text-red-600 mt-1">{{ form.errors.description }}</p>
                    </div>

                    <div class="flex gap-3 pt-2">
                        <button
                            type="button"
                            @click="fermerModal"
                            class="flex-1 py-2.5 rounded-xl border border-gray-200 text-sm font-semibold text-gray-600 hover:bg-gray-50 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="flex-1 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-sm font-semibold disabled:opacity-50 cursor-pointer"
                        >
                            {{ pieceEnEdition ? 'Enregistrer' : 'Ajouter' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useForm, router, usePage } from '@inertiajs/vue3'
import { Search } from 'lucide-vue-next'
import AppLayout from '@/Layouts/AppLayout.vue'
import { askConfirm, hasSuccessfulResponse } from '@/utils/confirm'

const props = defineProps({
    pieces: Array,
})

const search = ref('')
const origineFilter = ref('all')
const statutFilter = ref('all')

const filteredPieces = computed(() => {
    const q = search.value.trim().toLowerCase()
    return (props.pieces || []).filter((p) => {
        const matchText = !q
            || (p.code_piece || '').toLowerCase().includes(q)
            || (p.nom_piece || '').toLowerCase().includes(q)
            || (p.description || '').toLowerCase().includes(q)
        const matchOrigine = origineFilter.value === 'all'
            || (origineFilter.value === 'global' && !p.association_id)
            || (origineFilter.value === 'local' && !!p.association_id)
        const matchStatut = statutFilter.value === 'all'
            || (statutFilter.value === 'actif' && p.statut)
            || (statutFilter.value === 'inactif' && !p.statut)
        return matchText && matchOrigine && matchStatut
    })
})

const page = usePage()

const showModal = ref(false)
const pieceEnEdition = ref(null)

const form = useForm({
    code_piece: '',
    nom_piece: '',
    description: '',
})

function can(permission) {
    const user = page.props.auth?.user
    if (!user) return false
    if (user.is_super_admin) return true
    return !!user.permissions?.[permission]
}

function openAjouter() {
    pieceEnEdition.value = null
    form.reset()
    form.clearErrors()
    showModal.value = true
}

function openModifier(piece) {
    pieceEnEdition.value = piece
    form.clearErrors()
    form.code_piece = piece.code_piece
    form.nom_piece = piece.nom_piece
    form.description = piece.description || ''
    showModal.value = true
}

function fermerModal() {
    showModal.value = false
    pieceEnEdition.value = null
    form.reset()
    form.clearErrors()
}

function soumettre() {
    const url = pieceEnEdition.value
        ? `/administration/types-pieces/${pieceEnEdition.value.id}`
        : '/administration/types-pieces'
    const runSubmit = () => {
        form.post(url, {
            preserveScroll: true,
            onSuccess: (response) => {
                if (hasSuccessfulResponse(response)) {
                    fermerModal()
                }
            },
        })
    }

    if (!pieceEnEdition.value) {
        runSubmit()
        return
    }

    askConfirm({
        title: 'Enregistrer les modifications ?',
        message: `Le type de pièce « ${form.nom_piece} » sera mis à jour pour votre association.`,
        confirmText: 'Enregistrer',
        cancelText: 'Annuler',
        action: runSubmit,
    })
}

function toggleStatut(p) {
    const action = p.statut ? 'désactiver' : 'activer'
    askConfirm({
        title: p.statut ? 'Désactiver ce type de pièce ?' : 'Activer ce type de pièce ?',
        message: `Voulez-vous vraiment ${action} « ${p.nom_piece} » pour votre association ?`,
        confirmText: p.statut ? 'Désactiver' : 'Activer',
        isDanger: !!p.statut,
        action: () => router.post(`/administration/types-pieces/${p.id}/toggle`, {}, { preserveScroll: true }),
    })
}

function personnaliser(piece) {
    askConfirm({
        title: 'Personnaliser ce type de pièce ?',
        message: `Une version personnalisée de « ${piece.nom_piece} » sera créée pour votre association afin de la gérer indépendamment du référentiel de base.`,
        confirmText: 'Personnaliser',
        action: () => router.post(`/administration/types-pieces/${piece.id}/personnaliser`, {}, { preserveScroll: true }),
    })
}

function supprimer(piece) {
    askConfirm({
        title: 'Confirmer la suppression',
        message: `Supprimer « ${piece.nom_piece} » ?`,
        confirmText: 'Supprimer',
        isDanger: true,
        action: () => router.post(`/administration/types-pieces/${piece.id}/supprimer`, {}, { preserveScroll: true }),
    })
}
</script>
