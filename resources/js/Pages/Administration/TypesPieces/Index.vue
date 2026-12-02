<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <!-- Header avec titre et formulaire d'ajout -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Types de Pièces d'Identité</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Gérez dynamiquement les pièces acceptées pour les membres de l'association (pièces de base + pièces personnalisées).
                    </p>
                </div>

                <!-- Formulaire d'ajout rapide -->
                <form @submit.prevent="submit" class="flex flex-wrap items-center gap-2">
                    <input
                        v-model="form.code_piece"
                        type="text"
                        required
                        placeholder="Code (ex: CARTE_CONSULAIRE)"
                        class="px-3 py-2 border border-gray-300 rounded-xl text-xs uppercase focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    />
                    <input
                        v-model="form.nom_piece"
                        type="text"
                        required
                        placeholder="Nom (ex: Carte Consulaire)"
                        class="px-3 py-2 border border-gray-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    />
                    <input
                        v-model="form.description"
                        type="text"
                        placeholder="Description (optionnel)"
                        class="px-3 py-2 border border-gray-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    />
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs transition-colors disabled:opacity-50 cursor-pointer whitespace-nowrap"
                    >
                        + Ajouter pièce
                    </button>
                </form>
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
                                    Aucun type de pièce d'identité disponible.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { useForm, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

defineProps({
    pieces: Array,
})

const form = useForm({
    code_piece: '',
    nom_piece: '',
    description: '',
})

function submit() {
    form.post('/administration/types-pieces', {
        onSuccess: () => form.reset()
    })
}

function toggleStatut(p) {
    router.post(`/administration/types-pieces/${p.id}`, {
        statut: !p.statut
    }, { preserveScroll: true })
}
</script>
