<template>
    <div class="min-h-screen bg-[#F5F5F0] flex flex-col justify-center items-center p-4 font-sans">
        <div class="w-full max-w-md bg-white rounded-2xl shadow-xl border border-gray-200 overflow-hidden">
            <div class="bg-[#1B6B4A] px-6 py-5 text-white">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider bg-white/20 px-2.5 py-1 rounded-full">Simulateur CinetPay</span>
                    <span class="text-xs opacity-80">Mode Sandbox</span>
                </div>
                <h1 class="text-xl font-extrabold mt-3">Paiement d'abonnement</h1>
                <p class="text-sm text-white/80 mt-0.5">{{ souscription.abonnement?.nom }}</p>
            </div>

            <div class="p-6 space-y-5">
                <div class="bg-[#F5F5F0] rounded-xl p-4 space-y-2 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-500">Référence</span>
                        <span class="font-mono font-bold text-gray-800">{{ souscription.reference_paiement }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Souscripteur</span>
                        <span class="font-semibold text-gray-800">{{ souscription.prenom }} {{ souscription.nom }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Email</span>
                        <span class="font-semibold text-gray-800">{{ souscription.email }}</span>
                    </div>
                    <div v-if="moyenPaiement" class="flex justify-between">
                        <span class="text-gray-500">Moyen de paiement</span>
                        <span class="font-semibold text-gray-800">{{ moyenPaiement.nom_paiement }}</span>
                    </div>
                    <div class="flex justify-between pt-2 border-t border-gray-200">
                        <span class="text-gray-700 font-bold">Montant à payer</span>
                        <span class="text-lg font-extrabold text-[#1B6B4A]">{{ formatMontant(montantAPayer) }} FCFA</span>
                    </div>
                </div>

                <p class="text-xs text-gray-500 text-center">
                    Les clés CinetPay ne sont pas configurées dans <code>.env</code>. Simulez le résultat de la transaction ci-dessous.
                </p>

                <div class="flex flex-col sm:flex-row gap-3">
                    <button
                        type="button"
                        :disabled="processing"
                        @click="submitDecision('accepte')"
                        class="flex-1 py-3 px-4 rounded-xl bg-[#1B6B4A] hover:bg-[#145238] text-white font-bold text-sm transition-colors disabled:opacity-50 cursor-pointer"
                    >
                        Valider le paiement
                    </button>
                    <button
                        type="button"
                        :disabled="processing"
                        @click="submitDecision('refuse')"
                        class="flex-1 py-3 px-4 rounded-xl bg-red-600 hover:bg-red-700 text-white font-bold text-sm transition-colors disabled:opacity-50 cursor-pointer"
                    >
                        Simuler un échec
                    </button>
                </div>

                <div class="text-center pt-2">
                    <Link href="/" class="text-xs text-gray-500 hover:text-gray-800 underline">Retour à l'accueil</Link>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'

const props = defineProps({
    souscription: Object,
    moyenPaiement: { type: Object, default: null },
})

const processing = ref(false)

// Le montant réellement dû est celui de la formule choisie. `montant_paye`
// reste à 0 tant que le paiement n'est pas validé.
const montantAPayer = computed(() =>
    Number(props.souscription.abonnement?.montant ?? props.souscription.montant_paye ?? 0)
)

function formatMontant(val) {
    return Number(val || 0).toLocaleString('fr-FR')
}

function submitDecision(decision) {
    if (processing.value) return
    processing.value = true
    router.post(`/abonnements/simulate/${props.souscription.reference_paiement}`, { decision }, {
        onFinish: () => {
            processing.value = false
        },
    })
}
</script>
