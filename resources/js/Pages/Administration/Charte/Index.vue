<template>
    <AppLayout>
        <div class="max-w-4xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Charte et Organigramme</h1>
                <p class="text-xs text-gray-500 mt-1">Mettez à jour les documents officiels et les textes statutaires de votre association.</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs">
                <form @submit.prevent="submit" class="space-y-6">
                    <!-- Charte -->
                    <div class="p-4 rounded-xl border border-gray-200 bg-[#F5F5F0] space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-bold text-gray-900">Charte de l'Association</h3>
                            <a
                                v-if="charte && charte.doc_charte"
                                :href="`/storage/${charte.doc_charte}`"
                                target="_blank"
                                class="text-xs text-[#1B6B4A] hover:underline font-bold"
                            >
                                Voir le PDF actuel →
                            </a>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Téléverser un nouveau PDF</label>
                            <input
                                type="file"
                                accept=".pdf"
                                @change="form.doc_charte = $event.target.files[0]"
                                class="w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#1B6B4A]/10 file:text-[#1B6B4A] hover:file:bg-[#1B6B4A]/20 cursor-pointer"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Texte intégral de la charte</label>
                            <textarea
                                v-model="form.contenu"
                                rows="4"
                                placeholder="Règles et statuts..."
                                class="w-full px-3 py-2 border rounded-lg text-xs bg-white"
                            ></textarea>
                        </div>
                    </div>

                    <!-- Organigramme -->
                    <div class="p-4 rounded-xl border border-gray-200 bg-[#F5F5F0] space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-bold text-gray-900">Organigramme de l'Association</h3>
                            <a
                                v-if="charte && charte.doc_organigramme"
                                :href="`/storage/${charte.doc_organigramme}`"
                                target="_blank"
                                class="text-xs text-[#1B6B4A] hover:underline font-bold"
                            >
                                Voir l'organigramme PDF actuel →
                            </a>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Téléverser un nouveau PDF</label>
                            <input
                                type="file"
                                accept=".pdf"
                                @change="form.doc_organigramme = $event.target.files[0]"
                                class="w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#1B6B4A]/10 file:text-[#1B6B4A] hover:file:bg-[#1B6B4A]/20 cursor-pointer"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Description textuelle de l'organigramme</label>
                            <textarea
                                v-model="form.contenu_organigramme"
                                rows="3"
                                placeholder="Président: ..., Trésorier: ..., Secrétaire: ..."
                                class="w-full px-3 py-2 border rounded-lg text-xs bg-white"
                            ></textarea>
                        </div>
                    </div>

                    <div class="flex justify-end pt-2">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-6 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm transition-all"
                        >
                            {{ form.processing ? 'Enregistrement...' : 'Enregistrer les modifications' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

const props = defineProps({
    charte: Object,
})

const form = useForm({
    contenu: props.charte?.contenu || '',
    contenu_organigramme: props.charte?.contenu_organigramme || '',
    doc_charte: null,
    doc_organigramme: null,
})

function submit() {
    form.post('/administration/charte')
}
</script>
