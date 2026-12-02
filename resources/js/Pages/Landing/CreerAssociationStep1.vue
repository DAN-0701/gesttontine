<template>
    <div class="min-h-screen bg-[#F5F5F0] flex flex-col justify-center py-12 sm:px-6 lg:px-8">
        <div class="sm:mx-auto sm:w-full sm:max-w-md text-center mb-8">
            <Link href="/" class="inline-flex items-center gap-2 text-2xl font-black text-[#1B6B4A]">
                <span>GestTontine</span>
            </Link>
            <h2 class="mt-4 text-3xl font-extrabold text-gray-900">
                Créer une association
            </h2>
            <p class="mt-2 text-sm text-gray-600">
                Étape 1 sur 3 · Informations générales
            </p>
        </div>

        <div class="sm:mx-auto sm:w-full sm:max-w-xl">
            <div class="bg-white py-8 px-6 shadow-xl rounded-2xl sm:px-10 border border-gray-200">
                <!-- Stepper header -->
                <div class="flex items-center justify-between mb-8 pb-4 border-b border-gray-100">
                    <div class="flex items-center gap-3">
                        <span class="w-8 h-8 rounded-full bg-[#1B6B4A] text-white flex items-center justify-center font-bold text-sm">1</span>
                        <span class="text-sm font-bold text-gray-900">Informations</span>
                    </div>
                    <div class="w-12 h-0.5 bg-gray-200"></div>
                    <div class="flex items-center gap-3 opacity-40">
                        <span class="w-8 h-8 rounded-full bg-gray-200 text-gray-700 flex items-center justify-center font-bold text-sm">2</span>
                        <span class="text-sm font-medium text-gray-600">Administrateur</span>
                    </div>
                    <div class="w-12 h-0.5 bg-gray-200"></div>
                    <div class="flex items-center gap-3 opacity-40">
                        <span class="w-8 h-8 rounded-full bg-gray-200 text-gray-700 flex items-center justify-center font-bold text-sm">3</span>
                        <span class="text-sm font-medium text-gray-600">Charte</span>
                    </div>
                </div>

                <!-- Message d'erreur général -->
                <div v-if="form.errors.error" class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-sm text-red-700 font-medium">
                    {{ form.errors.error }}
                </div>

                <form @submit.prevent="submit" class="space-y-6">
                    <!-- Clé d'accès requise -->
                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Clé d'accès entreprise <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="form.cle_acces"
                            type="text"
                            required
                            placeholder="Ex: KEY-DEMO-2026-001"
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 font-mono text-sm uppercase focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent uppercase"
                        />
                        <p class="text-xs text-gray-500 mt-1">Clé unique distribuée par l'entreprise permettant la création d'une tontine.</p>
                        <p v-if="form.errors.cle_acces" class="text-xs text-red-600 mt-1 font-semibold">{{ form.errors.cle_acces }}</p>
                    </div>

                    <!-- Nom de l'association -->
                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Nom de l'association ou tontine <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="form.nom"
                            type="text"
                            required
                            placeholder="Ex: Mutuelle d'Épargne Solidarité"
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                        />
                        <p v-if="form.errors.nom" class="text-xs text-red-600 mt-1 font-semibold">{{ form.errors.nom }}</p>
                    </div>

                    <!-- Adresse -->
                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Adresse / Siège
                        </label>
                        <input
                            v-model="form.adresse"
                            type="text"
                            placeholder="Ex: Abidjan, Cocody Angré"
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                        />
                    </div>

                    <!-- Moyen de paiement habituel -->
                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Moyen de paiement principal (facultatif)
                        </label>
                        <select
                            v-model="form.moyen_paiement"
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent bg-white"
                        >
                            <option value="">Sélectionner un moyen de paiement</option>
                            <option value="Mobile Money (Wave, Orange, MTN)">Mobile Money (Wave, Orange, MTN)</option>
                            <option value="Espèces">Espèces en main propre</option>
                            <option value="Virement bancaire">Virement bancaire</option>
                        </select>
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                        <Link href="/" class="text-sm font-semibold text-gray-600 hover:text-gray-900">
                            Annuler
                        </Link>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-6 py-3 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-sm shadow-md transition-all disabled:opacity-50 flex items-center gap-2 cursor-pointer"
                        >
                            <span>{{ form.processing ? 'Vérification...' : 'Continuer vers l\'étape 2' }}</span>
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { useForm, Link } from '@inertiajs/vue3'

const form = useForm({
    cle_acces: '',
    nom: '',
    adresse: '',
    moyen_paiement: '',
})

function submit() {
    form.post('/creer-association')
}
</script>
