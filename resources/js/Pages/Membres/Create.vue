<template>
    <AppLayout>
        <div class="max-w-4xl mx-auto space-y-6">
            <!-- Back link & Header -->
            <div>
                <Link href="/membres" class="text-sm font-semibold text-[#1B6B4A] hover:underline inline-flex items-center gap-1 mb-2">
                    &larr; Retour aux membres
                </Link>
                <h1 class="text-2xl font-bold text-gray-900">
                    Nouveau membre
                </h1>
                <p class="text-sm text-gray-500 mt-1">
                    Le téléphone doit comporter exactement 10 chiffres. Un compte d'accès à l'espace membre sera automatiquement créé avec son email.
                </p>
            </div>

            <!-- Form Card -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-8">
                <form @submit.prevent="submit" class="space-y-6">
                    <!-- Row 1: Nom & Prénom -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Nom <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.nom"
                                type="text"
                                required
                                placeholder="ex: Gnahoré"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                            />
                            <p v-if="form.errors.nom" class="mt-1 text-xs text-red-600">{{ form.errors.nom }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Prénom <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.prenom"
                                type="text"
                                required
                                placeholder="ex: Estelle"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                            />
                            <p v-if="form.errors.prenom" class="mt-1 text-xs text-red-600">{{ form.errors.prenom }}</p>
                        </div>
                    </div>

                    <!-- Row 2: Téléphone & Email -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Téléphone (10 chiffres) <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.telephone"
                                type="text"
                                maxlength="10"
                                required
                                placeholder="ex: 0700123456"
                                :class="[
                                    'w-full px-4 py-2.5 rounded-lg border text-sm text-gray-900 focus:outline-none',
                                    form.errors.telephone
                                        ? 'border-red-500 focus:ring-2 focus:ring-red-400'
                                        : 'border-gray-300 bg-white focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent'
                                ]"
                            />
                            <p v-if="form.errors.telephone" class="mt-1.5 text-xs text-red-600 font-medium leading-relaxed">
                                {{ form.errors.telephone }}
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Email (Login portail membre) <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.email"
                                type="email"
                                required
                                placeholder="ex: estelle.gnahore@mail.ci"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                            />
                            <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">{{ form.errors.email }}</p>
                        </div>
                    </div>

                    <!-- Row 3: Adresse -->
                    <div>
                        <label class="block text-xs font-semibold text-gray-900 mb-1.5">Adresse <span class="text-red-500 font-bold">*</span></label>
                        <input
                            v-model="form.adresse"
                            type="text"
                            required
                            placeholder="ex: Quartier, commune"
                            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                        />
                        <p v-if="form.errors.adresse" class="mt-1 text-xs text-red-600">{{ form.errors.adresse }}</p>
                    </div>

                    <!-- Row 4: Pièce d'identité dynamique -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Type de pièce d'identité</label>
                            <select
                                v-model="form.type_piece_identite"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            >
                                <option v-for="piece in typesPiecesList" :key="piece.code_piece" :value="piece.code_piece">
                                    {{ piece.nom_piece }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Numéro de pièce d'identité</label>
                            <input
                                v-model="form.numero_piece_identite"
                                type="text"
                                placeholder="ex: CI00293849"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            />
                        </div>
                    </div>

                    <!-- Row 5: Date d'adhésion & Statut dynamique -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Date d'adhésion <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.date_adhesion"
                                type="date"
                                required
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                            />
                            <p v-if="form.errors.date_adhesion" class="mt-1 text-xs text-red-600">{{ form.errors.date_adhesion }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Statut <span class="text-red-500 font-bold">*</span></label>
                            <select
                                v-model="form.statut_id"
                                required
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent capitalize"
                            >
                                <option v-for="s in statutsList" :key="s.id" :value="s.id">
                                    {{ s.code_statut }} - {{ s.description_statut || s.code_statut }}
                                </option>
                            </select>
                            <p v-if="form.errors.statut_id" class="mt-1 text-xs text-red-600">{{ form.errors.statut_id }}</p>
                        </div>
                    </div>

                    <!-- Row 6: Mot de passe portail membre -->
                    <div class="bg-gray-50 border border-gray-200 rounded-xl p-4">
                        <label class="block text-xs font-semibold text-gray-900 mb-1">
                            Mot de passe du compte membre
                        </label>
                        <p class="text-xs text-gray-500 mb-2">
                            Optionnel. Si laissé vide, le mot de passe temporaire par défaut <span class="font-mono bg-white px-1.5 py-0.5 rounded border border-gray-300 text-gray-800 font-medium">Tontine2026!#</span> sera appliqué.
                        </p>
                        <div class="relative max-w-md">
                            <input
                                v-model="form.password"
                                :type="showPassword ? 'text' : 'password'"
                                placeholder="Définir un mot de passe (min. 8 car.)"
                                class="w-full px-4 py-2.5 pr-10 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                            />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600"
                            >
                                <svg v-if="!showPassword" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                        <p v-if="form.errors.password" class="mt-1.5 text-xs text-red-600 font-medium">{{ form.errors.password }}</p>
                    </div>

                    <!-- Actions Buttons -->
                    <div class="flex items-center gap-4 pt-4 border-t border-gray-100">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-5 py-2.5 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-sm font-semibold rounded-lg shadow-sm transition-colors disabled:opacity-50 cursor-pointer"
                        >
                            {{ form.processing ? 'Enregistrement...' : 'Enregistrer le membre' }}
                        </button>
                        <Link
                            href="/membres"
                            class="px-5 py-2.5 border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-lg transition-colors"
                        >
                            Annuler
                        </Link>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

const props = defineProps({
    statuts: Array,
    typesPieces: Array,
})

const showPassword = ref(false)

const typesPiecesList = computed(() => {
    if (props.typesPieces && props.typesPieces.length > 0) {
        return props.typesPieces
    }
    return [
        { code_piece: 'CNI', nom_piece: 'Carte Nationale d\'Identité (CNI)' },
        { code_piece: 'PASSEPORT', nom_piece: 'Passeport' },
        { code_piece: 'PERMIS', nom_piece: 'Permis de conduire' },
        { code_piece: 'AUTRE', nom_piece: 'Autre' },
    ]
})

const statutsList = computed(() => {
    if (props.statuts && props.statuts.length > 0) {
        return props.statuts
    }
    return [
        { id: 1, code_statut: 'actif', description_statut: 'Membre actif' },
        { id: 2, code_statut: 'desactive', description_statut: 'Membre désactivé' },
        { id: 3, code_statut: 'radie', description_statut: 'Membre radié' },
    ]
})

const form = useForm({
    nom: '',
    prenom: '',
    telephone: '',
    email: '',
    adresse: '',
    type_piece_identite: typesPiecesList.value.length > 0 ? typesPiecesList.value[0].code_piece : 'CNI',
    numero_piece_identite: '',
    date_adhesion: new Date().toISOString().substring(0, 10),
    statut_id: statutsList.value.length > 0 ? statutsList.value[0].id : null,
    password: '',
})

function submit() {
    form.post('/members')
}
</script>
