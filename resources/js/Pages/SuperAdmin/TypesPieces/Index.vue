<template>
    <SuperAdminLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <!-- Header avec titre et bouton d'ouverture du modal -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Types de Pièces d'Identité Plateforme</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Définissez les pièces de base applicables à toutes les associations et supervisez les pièces créées par les différentes associations.
                    </p>
                </div>

                <button
                    type="button"
                    @click="openModal"
                    class="px-4 py-2.5 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-bold rounded-xl shadow-xs transition-colors cursor-pointer whitespace-nowrap self-start sm:self-auto"
                >
                    + Ajouter pièce de base
                </button>
            </div>

            <!-- Tableau complet des pièces -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Code</th>
                                <th class="p-3.5">Nom de la pièce</th>
                                <th class="p-3.5">Description</th>
                                <th class="p-3.5">Association / Périmètre</th>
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
                                    <span v-if="!p.association_id" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800">
                                        De base (Toutes les associations)
                                    </span>
                                    <span v-else class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-100 text-purple-800">
                                        {{ p.association?.nom || 'Association #' + p.association_id }}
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
                                    <button
                                        v-if="!p.association_id"
                                        type="button"
                                        @click="openEdit(p)"
                                        class="mr-2 px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                    >
                                        Modifier
                                    </button>
                                    <button
                                        type="button"
                                        @click="toggleStatut(p)"
                                        class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                    >
                                        {{ p.statut ? 'Désactiver' : 'Activer' }}
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!pieces || pieces.length === 0">
                                <td colspan="6" class="p-8 text-center text-gray-400">
                                    Aucun type de pièce enregistré.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modal ajout pièce de base -->
            <div
                v-if="showModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 backdrop-blur-xs p-4"
                @click.self="closeModal"
            >
                <div class="bg-white rounded-2xl shadow-xl border border-gray-200 w-full max-w-md max-h-[90vh] flex flex-col overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between shrink-0">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">{{ editingPiece ? 'Modifier une pièce de base' : 'Ajouter une pièce de base' }}</h3>
                            <p class="text-xs text-gray-500 mt-0.5">Applicable à toutes les associations de la plateforme.</p>
                        </div>
                        <button
                            type="button"
                            @click="closeModal"
                            class="text-gray-400 hover:text-gray-600 text-lg font-bold cursor-pointer"
                        >
                            &times;
                        </button>
                    </div>

                    <form id="add-piece-form" @submit.prevent="submit" class="p-6 space-y-4 overflow-y-auto flex-1">
                        <div>
                            <template v-if="!editingPiece">
                                <label class="block text-xs font-bold text-gray-700 mb-1">Code de la pièce *</label>
                                <input
                                    v-model="form.code_piece"
                                    type="text"
                                    required
                                    placeholder="Ex: CARTE_REFUGIE"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-xl text-xs uppercase font-mono focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                                />
                                <p v-if="form.errors.code_piece" class="text-[11px] text-red-600 mt-1">{{ form.errors.code_piece }}</p>
                            </template>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Nom de la pièce *</label>
                            <input
                                v-model="form.nom_piece"
                                type="text"
                                required
                                placeholder="Ex: Carte de réfugié"
                                class="w-full px-3.5 py-2.5 border border-gray-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            />
                            <p v-if="form.errors.nom_piece" class="text-[11px] text-red-600 mt-1">{{ form.errors.nom_piece }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Description (optionnel)</label>
                            <textarea
                                v-model="form.description"
                                rows="3"
                                placeholder="Précisions éventuelles sur ce type de pièce..."
                                class="w-full px-3.5 py-2.5 border border-gray-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            ></textarea>
                            <p v-if="form.errors.description" class="text-[11px] text-red-600 mt-1">{{ form.errors.description }}</p>
                        </div>
                    </form>

                    <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/50 flex items-center justify-end gap-2.5 shrink-0">
                        <button
                            type="button"
                            @click="closeModal"
                            class="px-4 py-2 rounded-xl border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 text-xs font-semibold cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            form="add-piece-form"
                            :disabled="form.processing"
                            class="px-5 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-bold shadow-xs transition-colors disabled:opacity-50 cursor-pointer"
                        >
                            {{ form.processing ? 'Enregistrement...' : editingPiece ? 'Enregistrer les modifications' : 'Enregistrer la pièce' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { ref } from 'vue'
import { useForm, router } from '@inertiajs/vue3'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'

defineProps({
    pieces: Array,
})

const showModal = ref(false)
const editingPiece = ref(null)

const form = useForm({
    code_piece: '',
    nom_piece: '',
    description: '',
})

function openModal() {
    editingPiece.value = null
    form.reset()
    form.clearErrors()
    showModal.value = true
}

function openEdit(piece) {
    editingPiece.value = piece
    form.clearErrors()
    form.nom_piece = piece.nom_piece
    form.description = piece.description || ''
    showModal.value = true
}

function closeModal() {
    showModal.value = false
    editingPiece.value = null
    form.clearErrors()
}

function submit() {
    const url = editingPiece.value
        ? `/super-admin/types-pieces/${editingPiece.value.id}`
        : '/super-admin/types-pieces'

    form.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset()
            editingPiece.value = null
            showModal.value = false
        },
    })
}

function toggleStatut(p) {
    router.post(`/super-admin/types-pieces/${p.id}`, {
        statut: !p.statut
    }, { preserveScroll: true })
}
</script>
