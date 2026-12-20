<template>
    <div class="min-h-screen bg-[#F5F5F0] flex items-center justify-center p-6">
        <div class="w-full max-w-lg bg-white rounded-2xl shadow-xl p-8 space-y-5 border border-gray-100 text-center">
            <span class="inline-block px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700">
                Vérification de sécurité
            </span>

            <h1 class="text-2xl font-bold text-gray-900">
                {{ heading }}
            </h1>

            <p class="text-sm text-gray-600" role="status" aria-live="polite">
                {{ message }}
            </p>

            <div v-if="state === 'pending' && !submitted" class="flex justify-center">
                <span class="h-6 w-6 animate-spin rounded-full border-2 border-gray-300 border-t-[#1B6B4A]" aria-hidden="true"></span>
            </div>

            <p v-if="errorMessage" class="text-sm text-red-700">{{ errorMessage }}</p>

            <a v-if="submitted || state !== 'pending'" href="/login" class="inline-block text-sm text-[#1B6B4A] hover:underline">
                Retour à la connexion
            </a>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { router } from '@inertiajs/vue3'

const props = defineProps({
    token: { type: String, required: true },
    decision: { type: String, required: true },
    state: { type: String, default: 'pending' },
    submitted: { type: Boolean, default: false },
})

const errorMessage = ref('')
const heading = computed(() => {
    if (props.state === 'approved') return 'Connexion approuvée'
    if (props.state === 'denied') return 'Connexion refusée'
    if (props.state === 'expired') return 'Demande expirée'
    return props.decision === 'approved' ? 'Confirmation en cours' : 'Refus en cours'
})

const message = computed(() => {
    if (props.state === 'approved') return 'Revenez à la page de connexion. Votre session va s’ouvrir automatiquement.'
    if (props.state === 'denied') return 'Cette connexion n’est pas autorisée. La tentative a été interrompue.'
    if (props.state === 'expired') return 'Cette demande n’est plus valide. Recommencez depuis la page de connexion.'
    return 'Votre réponse est en cours de traitement.'
})

onMounted(() => {
    if (props.state !== 'pending' || props.submitted) return

    router.post(`/mfa/decision/${props.token}`, { decision: props.decision }, {
        onError: () => {
            errorMessage.value = 'La réponse n’a pas pu être enregistrée. Veuillez recommencer depuis la page de connexion.'
        },
    })
})
</script>
