<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Règles de Pénalités</h1>
                    <p class="text-xs text-gray-500 mt-1">Définissez les règles et conditions automatiques d'application des pénalités.</p>
                </div>

                <button
                    type="button"
                    @click="showCreateModal = true"
                    class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm transition-all"
                >
                    + Nouvelle Règle
                </button>
            </div>

            <div class="grid md:grid-cols-2 gap-6">
                <div
                    v-for="r in regles"
                    :key="r.id"
                    class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-3"
                >
                    <div class="flex items-center justify-between pb-2 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">{{ r.nom }}</h3>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                            {{ r.actif ? 'Active' : 'Désactivée' }}
                        </span>
                    </div>

                    <p class="text-xs text-gray-600">{{ r.description || 'Règle de pénalité de l\'association' }}</p>

                    <div class="grid grid-cols-2 gap-2 text-xs pt-1">
                        <div class="p-2.5 rounded-lg bg-[#F5F5F0]">
                            <span class="text-gray-500 text-[10px]">Condition</span>
                            <p class="font-bold text-gray-900 mt-0.5">{{ r.condition_application }}</p>
                        </div>
                        <div class="p-2.5 rounded-lg bg-[#F5F5F0]">
                            <span class="text-gray-500 text-[10px]">Action & Valeur</span>
                            <p class="font-bold text-gray-900 mt-0.5">{{ r.action_a_effectuer }} ({{ r.valeur }})</p>
                        </div>
                    </div>
                </div>
            </div>

            <div v-if="regles.length === 0" class="bg-white rounded-2xl border border-gray-200 p-12 text-center text-gray-400 text-sm">
                Aucune règle de pénalité configurée.
            </div>

            <!-- MODAL NOUVELLE RÈGLE -->
            <div v-if="showCreateModal" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Configurer une règle de pénalité</h3>
                        <button @click="showCreateModal = false" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                    </div>

                    <form @submit.prevent="submitRegle" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nom de la règle</label>
                            <input v-model="form.nom" type="text" required placeholder="Ex: Retard supérieur à 3 jours" class="w-full px-3 py-2 border rounded-lg text-xs" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Condition d'application</label>
                            <input v-model="form.condition_application" type="text" required placeholder="Ex: retard_jours > 3" class="w-full px-3 py-2 border rounded-lg text-xs" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Action à effectuer</label>
                            <select v-model="form.action_a_effectuer" class="w-full px-3 py-2 border rounded-lg text-xs bg-white">
                                <option value="appliquer_penalite_fixe">Appliquer une pénalité forfaitaire fixe (FCFA)</option>
                                <option value="appliquer_penalite_pourcentage">Appliquer un pourcentage sur la cotisation (%)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Valeur (Montant ou %)</label>
                            <input v-model="form.valeur" type="number" min="0" required placeholder="Ex: 5000" class="w-full px-3 py-2 border rounded-lg text-xs" />
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                            <button type="button" @click="showCreateModal = false" class="px-4 py-2 border rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                Annuler
                            </button>
                            <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-lg">
                                Enregistrer la règle
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

defineProps({
    regles: Array,
})

const showCreateModal = ref(false)

const form = useForm({
    nom: '',
    condition_application: '',
    action_a_effectuer: 'appliquer_penalite_fixe',
    valeur: 5000,
})

function submitRegle() {
    form.post('/administration/penalites-regles', {
        onSuccess: () => {
            showCreateModal.value = false
            form.reset()
        }
    })
}
</script>
