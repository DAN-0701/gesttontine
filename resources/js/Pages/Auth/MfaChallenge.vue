<template>
    <div class="min-h-screen bg-[#F5F5F0] flex items-center justify-center p-6">
        <div class="w-full max-w-lg bg-white rounded-2xl shadow-xl p-8 space-y-6 border border-gray-100">
            <div>
                <span class="inline-block px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 mb-2">
                    Vérification de sécurité
                </span>
                <h1 class="text-2xl font-bold text-gray-900">Confirmez votre connexion</h1>
                <p class="text-sm text-gray-500 mt-2">
                    Une demande Oui/Non a été envoyée à {{ maskedEmail }}. Répondez à cette demande depuis votre e-mail.
                </p>
            </div>

            <div v-if="page.props.flash?.success" class="p-3 rounded-lg bg-emerald-50 text-sm text-emerald-800">
                {{ page.props.flash.success }}
            </div>

            <div class="rounded-lg bg-gray-50 border border-gray-200 p-4 space-y-2 text-sm">
                <p><span class="font-semibold text-gray-800">Adresse IP :</span> {{ ipAddress || 'Non disponible' }}</p>
                <p><span class="font-semibold text-gray-800">Appareil / navigateur :</span> {{ userAgent || 'Non disponible' }}</p>
                <p><span class="font-semibold text-gray-800">Date :</span> {{ requestedAt || 'Non disponible' }}</p>
            </div>

            <div
                class="p-3 rounded-lg text-sm"
                :class="state === 'denied' || state === 'expired' || pollingError
                    ? 'bg-red-50 text-red-800'
                    : 'bg-emerald-50 text-emerald-800'"
                role="status"
                aria-live="polite"
            >
                {{ statusMessage }}
            </div>

            <div class="flex items-center justify-between text-xs">
                <button
                    type="button"
                    @click="resend"
                    :disabled="resending || finishing"
                    class="font-semibold text-[#1B6B4A] hover:underline disabled:opacity-50"
                >
                    {{ resending ? 'Envoi...' : 'Renvoyer la demande' }}
                </button>
                <a href="/login" class="text-gray-500 hover:underline">Annuler et revenir à la connexion</a>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'

defineProps({
    maskedEmail: { type: String, default: '' },
    ipAddress: { type: String, default: '' },
    userAgent: { type: String, default: '' },
    requestedAt: { type: String, default: '' },
})

const page = usePage()
const state = ref('pending')
const pollingError = ref('')
const resending = ref(false)
const finishing = ref(false)
let pollTimer
let polling = false

const statusMessage = computed(() => {
    if (pollingError.value) return pollingError.value
    if (state.value === 'approved') return 'Connexion approuvée. Ouverture de votre session...'
    if (state.value === 'denied') return 'Vous avez refusé cette connexion. Votre session ne sera pas ouverte.'
    if (state.value === 'expired') return 'Cette demande a expiré. Recommencez la connexion.'
    return 'En attente de votre réponse dans l’e-mail. La demande expire dans 10 minutes.'
})

async function checkStatus() {
    if (polling || finishing.value || state.value !== 'pending') return
    polling = true

    try {
        const response = await fetch('/mfa/status', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })

        if (!response.ok) {
            throw new Error('Impossible de vérifier la réponse pour le moment. La vérification va réessayer.')
        }

        const data = await response.json()
        state.value = data.status
        pollingError.value = ''

        if (state.value === 'authenticated') {
            window.location.href = data.redirect
            return
        }

        if (state.value === 'denied') {
            window.location.href = '/login?mfa=denied'
            return
        }

        if (state.value === 'approved') {
            finishing.value = true
            router.post('/mfa/complete', {}, {
                onError: () => {
                    pollingError.value = 'La connexion n’a pas pu être finalisée. Recommencez depuis la page de connexion.'
                    finishing.value = false
                },
            })
        }
    } catch (error) {
        pollingError.value = error.message || 'Impossible de vérifier la réponse pour le moment.'
    } finally {
        polling = false
    }
}

function resend() {
    resending.value = true
    state.value = 'pending'
    pollingError.value = ''
    router.post('/mfa/resend', {}, {
        preserveScroll: true,
        onFinish: () => {
            resending.value = false
            checkStatus()
        },
    })
}

onMounted(() => {
    checkStatus()
    pollTimer = window.setInterval(checkStatus, 3000)
})

onUnmounted(() => {
    window.clearInterval(pollTimer)
})
</script>
