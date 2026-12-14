<template>
    <div class="min-h-screen bg-[#F5F5F0] flex flex-col justify-center py-12 sm:px-6 lg:px-8">
        <div class="sm:mx-auto sm:w-full sm:max-w-md text-center mb-8">
            <Link href="/" class="inline-flex items-center gap-2 text-2xl font-black text-[#1B6B4A]">
                <span>GestTontine</span>
            </Link>
            <h2 class="mt-4 text-3xl font-extrabold text-gray-900">
                Charte & Documents
            </h2>
            <p class="mt-2 text-sm text-gray-600">
                Étape 4 sur 4 · Documents officiels (Facultatifs)
            </p>
        </div>

        <div class="sm:mx-auto sm:w-full sm:max-w-2xl">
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
                        <span class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold text-sm">✓</span>
                        <span class="text-xs sm:text-sm font-semibold text-gray-700">Administrateur</span>
                    </div>
                    <div class="flex-1 min-w-[16px] h-0.5 bg-[#1B6B4A]"></div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="w-8 h-8 rounded-full bg-[#1B6B4A] text-white flex items-center justify-center font-bold text-sm">4</span>
                        <span class="text-xs sm:text-sm font-bold text-gray-900">Documents</span>
                    </div>
                </div>

                <div class="mb-6 p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs leading-relaxed">
                    <strong>Note :</strong> Cette étape est facultative. Vous pouvez téléverser les documents PDF de votre charte ou organigramme dès maintenant, les saisir sous forme de texte, ou cliquer sur <strong>"Passer cette étape"</strong> pour terminer directement.
                </div>

                <!-- Message d'erreur général -->
                <div v-if="form.errors.error" class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-sm text-red-700 font-medium">
                    {{ form.errors.error }}
                </div>

                <form @submit.prevent="submit" class="space-y-6">
                    <!-- Charte Document -->
                    <div class="p-4 rounded-xl border border-gray-200 bg-gray-50/50 space-y-3">
                        <h4 class="text-sm font-bold text-gray-900">Charte ou Règlement Intérieur</h4>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Fichier PDF de la charte</label>
                            <input
                                type="file"
                                accept=".pdf"
                                @change="handleFileChange($event, 'doc_charte')"
                                class="w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#1B6B4A]/10 file:text-[#1B6B4A] hover:file:bg-[#1B6B4A]/20 cursor-pointer"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Ou texte libre de la charte</label>
                            <textarea
                                v-model="form.contenu"
                                rows="3"
                                placeholder="Écrivez ou collez les règles de l'association ici..."
                                class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:bg-white"
                            ></textarea>
                        </div>
                    </div>

                    <!-- Organigramme -->
                    <div class="p-4 rounded-xl border border-gray-200 bg-gray-50/50 space-y-3">
                        <h4 class="text-sm font-bold text-gray-900">Organigramme de l'Association</h4>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Fichier PDF de l'organigramme</label>
                            <input
                                type="file"
                                accept=".pdf"
                                @change="handleFileChange($event, 'doc_organigramme')"
                                class="w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#1B6B4A]/10 file:text-[#1B6B4A] hover:file:bg-[#1B6B4A]/20 cursor-pointer"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Ou description de l'organigramme</label>
                            <textarea
                                v-model="form.contenu_organigramme"
                                rows="3"
                                placeholder="Président: ..., Trésorier: ..., Secrétaire: ..."
                                class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:bg-white"
                            ></textarea>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                        <button
                            type="button"
                            @click="passer"
                            class="px-5 py-2.5 rounded-xl border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 font-semibold text-sm transition-all cursor-pointer"
                        >
                            Passer cette étape
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-6 py-3 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-sm shadow-md transition-all disabled:opacity-50 flex items-center gap-2 cursor-pointer"
                        >
                            <span>{{ form.processing ? 'Enregistrement...' : 'Enregistrer les paramétrages' }}</span>
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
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

const props = defineProps({
    association: Object,
})

const form = useForm({
    doc_charte: null,
    doc_organigramme: null,
    contenu: '',
    contenu_organigramme: '',
})

function handleFileChange(event, field) {
    form[field] = event.target.files[0]
}

function submit() {
    form.post(`/creer-association/${props.association.id}/charte`)
}

function passer() {
    window.location.href = '/login'
}
</script>
