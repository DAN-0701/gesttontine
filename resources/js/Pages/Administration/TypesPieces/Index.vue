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
                            <tr v-for="p in pieces" :key="p.id" class="hover:bg-gray-50/50">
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
                                    <div v-if="p.peut_modifier" class="inline-flex items-center gap-2">
                                        <button
                                            v-if="can('modifier_type_piece')"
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
                                            v-if="can('supprimer_type_piece')"
                                            type="button"
                                            @click="supprimer(p)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-red-200 text-red-600 hover:bg-red-50 cursor-pointer"
                                        >
                                            Supprimer
                                        </button>
                                    </div>
                                    <div v-else class="inline-flex items-center gap-2">
                                        <button
                                            v-if="can('creer_type_piece') || can('modifier_type_piece')"
                                            type="button"
                                            @click="personnaliser(p)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-[#1B6B4A]/30 text-[#1B6B4A] hover:bg-emerald-50 cursor-pointer"
                                        >
                                            Personnaliser
                                        </button>
                                        <span v-else class="text-[10px] text-gray-400">Géré par la plateforme</span>
                                    </div>
                                    <span v-if="p.peut_modifier && !can('modifier_type_piece') && !(p.statut ? can('desactiver_type_piece') : can('activer_type_piece')) && !can('supprimer_type_piece')" class="text-[10px] text-gray-400">
                                        Action non autorisée
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="!pieces || pieces.length === 0">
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
        <ConfirmModal
            :show="confirmState.show"
            :title="confirmState.title"
            :message="confirmState.message"
            :confirm-text="confirmState.confirmText"
            :is-danger="confirmState.isDanger"
            @confirm="confirmAction"
            @cancel="confirmState.show = false"
        />
    </AppLayout>
</template>

<script setup>
import { ref } from 'vue'
import { useForm, router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'

defineProps({
    pieces: Array,
})

const page = usePage()

const showModal = ref(false)
const pieceEnEdition = ref(null)
const confirmState = ref({ show: false, title: '', message: '', confirmText: 'Confirmer', isDanger: false, action: null })

function askConfirm({ title, message, confirmText = 'Confirmer', isDanger = false, action }) {
    confirmState.value = { show: true, title, message, confirmText, isDanger, action }
}

function confirmAction() {
    const action = confirmState.value.action
    confirmState.value.show = false
    if (action) action()
}

const form = useForm({
    code_piece: '',
    nom_piece: '',
    description: '',
})

function can(permission) {
    const user = page.props.auth?.user
    if (!user) return false
    if (user.is_association_admin || user.is_super_admin) return true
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
    const options = {
        preserveScroll: true,
        onSuccess: () => fermerModal(),
    }

    if (pieceEnEdition.value) {
        form.post(`/administration/types-pieces/${pieceEnEdition.value.id}`, options)
    } else {
        form.post('/administration/types-pieces', options)
    }
}

function toggleStatut(p) {
    router.post(`/administration/types-pieces/${p.id}/toggle`, {}, { preserveScroll: true })
}

function personnaliser(piece) {
    router.post(`/administration/types-pieces/${piece.id}/personnaliser`, {}, { preserveScroll: true })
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
