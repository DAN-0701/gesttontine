<template>
    <div class="min-h-screen bg-[#F5F5F0] flex flex-col justify-center py-12 sm:px-6 lg:px-8">
        <div class="sm:mx-auto sm:w-full sm:max-w-md text-center mb-8">
            <Link href="/" class="inline-flex items-center gap-2 text-2xl font-black text-[#1B6B4A]">
                <span>GestTontine</span>
            </Link>
            <h2 class="mt-4 text-3xl font-extrabold text-gray-900">
                Compte Administrateur
            </h2>
            <p class="mt-2 text-sm text-gray-600">
                Étape 3 sur 4 · Association : <strong class="text-gray-900">{{ association.nom }}</strong>
            </p>
        </div>

        <div class="sm:mx-auto sm:w-full sm:max-w-xl">
            <div class="bg-white py-8 px-6 shadow-xl rounded-2xl sm:px-10 border border-gray-200">
                <!-- Stepper header -->
                <div class="flex items-center justify-between mb-8 pb-4 border-b border-gray-100 overflow-x-auto gap-2">
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold text-sm">✓</span>
                        <span class="text-xs sm:text-sm font-semibold text-gray-700">Abonnement</span>
                    </div>
                    <div class="flex-1 min-w-[16px] h-0.5 bg-[#1B6B4A]"></div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold text-sm">✓</span>
                        <span class="text-xs sm:text-sm font-semibold text-gray-700">Association</span>
                    </div>
                    <div class="flex-1 min-w-[16px] h-0.5 bg-[#1B6B4A]"></div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="w-8 h-8 rounded-full bg-[#1B6B4A] text-white flex items-center justify-center font-bold text-sm">3</span>
                        <span class="text-xs sm:text-sm font-bold text-gray-900">Administrateur</span>
                    </div>
                    <div class="flex-1 min-w-[16px] h-0.5 bg-gray-200"></div>
                    <div class="flex items-center gap-2 opacity-40 shrink-0">
                        <span class="w-8 h-8 rounded-full bg-gray-200 text-gray-700 flex items-center justify-center font-bold text-sm">4</span>
                        <span class="text-xs sm:text-sm font-medium text-gray-600">Documents</span>
                    </div>
                </div>

                <!-- Message d'erreur général -->
                <div v-if="form.errors.error" class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-sm text-red-700 font-medium">
                    {{ form.errors.error }}
                </div>

                <form @submit.prevent="submit" class="space-y-5">
                    <!-- Nom complet -->
                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Nom et prénom de l'administrateur <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="form.name"
                            type="text"
                            required
                            placeholder="Ex: Kouamé N'Guessan"
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                        />
                        <p v-if="form.errors.name" class="text-xs text-red-600 mt-1 font-semibold">{{ form.errors.name }}</p>
                    </div>

                    <!-- Email -->
                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Adresse email professionnelle <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="form.email"
                            type="email"
                            required
                            placeholder="admin@association.ci"
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                        />
                        <p v-if="form.errors.email" class="text-xs text-red-600 mt-1 font-semibold">{{ form.errors.email }}</p>
                    </div>

                    <!-- Mot de passe haute sécurité -->
                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Mot de passe (10 caractères min) <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                            <input
                                v-model="form.password"
                                :type="showPassword ? 'text' : 'password'"
                                required
                                placeholder="Min. 10 car., 1 majuscule, 1 chiffre, 1 symbole"
                                class="w-full pl-4 pr-11 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                            />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-gray-400 hover:text-gray-600 focus:outline-none cursor-pointer"
                                :title="showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'"
                            >
                                <svg v-if="!showPassword" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg v-else class="w-5 h-5 text-[#1B6B4A]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">
                            Exigences de sécurité : au moins 10 caractères, 1 lettre majuscule, 1 minuscule, 1 chiffre et 1 symbole (@$!%*#?&-_).
                        </p>
                        <p v-if="form.errors.password" class="text-xs text-red-600 mt-1 font-semibold">{{ form.errors.password }}</p>
                    </div>

                    <!-- Rôle attribué (unique : Administrateur) -->
                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Rôle attribué
                        </label>
                        <div class="w-full px-4 py-3 rounded-xl border border-[#1B6B4A]/30 bg-[#1B6B4A]/5 flex items-center justify-between">
                            <div>
                                <span class="text-sm font-bold text-[#1B6B4A] capitalize">
                                    {{ adminRole?.nom || 'Administrateur' }}
                                </span>
                                <p class="text-xs text-gray-600 mt-0.5">
                                    {{ adminRole?.description || 'Accès complet à la gestion de l\'association.' }}
                                </p>
                            </div>
                            <span class="px-2.5 py-1 rounded-full bg-[#1B6B4A] text-white text-[11px] font-bold shrink-0">
                                Rôle unique
                            </span>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center justify-end pt-4 border-t border-gray-100">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-6 py-3 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-sm shadow-md transition-all disabled:opacity-50 flex items-center gap-2 cursor-pointer"
                        >
                            <span>{{ form.processing ? 'Création du compte...' : 'Créer l\'administrateur & Continuer' }}</span>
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
import { ref } from 'vue'
import { useForm, Link } from '@inertiajs/vue3'

const props = defineProps({
    association: Object,
    adminRole: {
        type: Object,
        default: null,
    },
})

const showPassword = ref(false)

const form = useForm({
    name: '',
    email: '',
    password: '',
})

function submit() {
    form.post(`/creer-association/${props.association.id}/administrateur`)
}
</script>
