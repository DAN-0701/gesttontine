<template>
    <div class="min-h-screen bg-[#F5F5F0] flex items-center justify-center p-6">
        <div class="w-full max-w-md bg-white rounded-2xl shadow-xl p-8 space-y-6 border border-gray-100">
            <div>
                <span class="inline-block px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 mb-2">
                    Vérification de sécurité
                </span>
                <h1 class="text-2xl font-bold text-gray-900">Saisissez votre code</h1>
                <p class="text-sm text-gray-500 mt-2">
                    Un code aléatoire à 6 chiffres a été envoyé à <span class="font-semibold text-gray-700">{{ maskedEmail }}</span>.
                    Il expire dans <span class="font-semibold text-gray-700">{{ expiresInMinutes }} minutes</span>.
                </p>
            </div>

            <div v-if="page.props.flash?.success" class="p-3 rounded-lg bg-emerald-50 text-sm text-emerald-800 border border-emerald-100">
                {{ page.props.flash.success }}
            </div>

            <div v-if="isExpired" class="p-3 rounded-lg bg-amber-50 text-sm text-amber-800 border border-amber-200">
                Ce code a expiré. Demandez un nouveau code pour continuer.
            </div>

            <form @submit.prevent="submit" class="space-y-4">
                <div>
                    <label for="mfa-code" class="block text-xs font-semibold text-gray-700 mb-1.5">
                        Code de vérification (6 chiffres)
                    </label>
                    <input
                        id="mfa-code"
                        v-model="form.code"
                        type="text"
                        inputmode="numeric"
                        maxlength="6"
                        autocomplete="one-time-code"
                        placeholder="000000"
                        class="w-full px-4 py-3 text-center text-2xl font-bold tracking-[0.4em] rounded-xl border border-gray-300 text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        required
                    />
                    <p v-if="form.errors.code" class="mt-1.5 text-xs font-medium text-red-600">
                        {{ form.errors.code }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-sm font-bold transition disabled:opacity-50 cursor-pointer"
                >
                    {{ form.processing ? 'Vérification...' : 'Vérifier et accéder au tableau de bord' }}
                </button>
            </form>

            <div class="flex items-center justify-between text-xs pt-2 border-t border-gray-100">
                <button
                    type="button"
                    @click="resend"
                    :disabled="resending"
                    class="font-semibold text-[#1B6B4A] hover:underline disabled:opacity-50 cursor-pointer"
                >
                    {{ resending ? 'Envoi...' : 'Renvoyer un nouveau code' }}
                </button>
                <a href="/login" class="text-gray-500 hover:underline">Annuler et revenir à la connexion</a>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue'
import { router, useForm, usePage } from '@inertiajs/vue3'

defineProps({
    maskedEmail: { type: String, default: '' },
    expiresInMinutes: { type: Number, default: 10 },
    isExpired: { type: Boolean, default: false },
})

const page = usePage()
const resending = ref(false)

const form = useForm({
    code: '',
})

function submit() {
    form.code = form.code.replace(/\D/g, '').slice(0, 6)
    form.post('/mfa/verify', {
        preserveScroll: true,
    })
}

function resend() {
    resending.value = true
    form.clearErrors()
    router.post('/mfa/resend', {}, {
        preserveScroll: true,
        onFinish: () => {
            resending.value = false
        },
        onError: (errors) => {
            if (errors.code) {
                form.setError('code', errors.code)
            }
        },
    })
}
</script>
