<template>
    <div class="min-h-screen bg-[#F5F5F0] flex flex-col justify-center items-center p-4 font-sans">
        <div class="w-full max-w-lg bg-white rounded-2xl shadow-xl border border-gray-200 overflow-hidden p-8 text-center">
            <div v-if="souscription.statut === 'paye'">
                <div class="w-16 h-16 mx-auto rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] flex items-center justify-center mb-5">
                    <svg class="w-9 h-9" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                    </svg>
                </div>
                <h1 class="text-2xl font-extrabold text-gray-900 mb-2">Souscription confirmée !</h1>
                <p class="text-sm text-gray-600 mb-6">
                    Votre paiement pour le pack <strong>{{ souscription.abonnement?.nom }}</strong> a été validé avec succès.
                    Un email contenant votre clé d'accès a été envoyé à <strong>{{ souscription.email }}</strong>.
                </p>

                <div class="bg-[#F5F5F0] rounded-xl p-5 mb-6 text-left space-y-2.5 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-500">Référence paiement</span>
                        <span class="font-mono font-bold text-gray-800">{{ souscription.reference_paiement }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Montant payé</span>
                        <span class="font-bold text-[#1B6B4A]">{{ formatMontant(souscription.montant_paye) }} FCFA</span>
                    </div>
                    <div v-if="souscription.cle_acces" class="flex justify-between items-center pt-2 border-t border-gray-200">
                        <span class="text-gray-600 font-semibold">Votre clé d'accès</span>
                        <span class="font-mono text-base font-extrabold text-[#1B6B4A] bg-white px-3 py-1 rounded-lg border border-[#1B6B4A]/30">
                            {{ souscription.cle_acces.cle }}
                        </span>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row gap-3 justify-center">
                    <Link
                        href="/creer-association"
                        class="px-6 py-3 rounded-xl bg-[#1B6B4A] hover:bg-[#145238] text-white font-bold text-sm transition-colors"
                    >
                        Créer mon association maintenant
                    </Link>
                    <Link
                        href="/"
                        class="px-6 py-3 rounded-xl border border-gray-300 text-gray-700 hover:bg-gray-50 font-semibold text-sm transition-colors"
                    >
                        Retour à l'accueil
                    </Link>
                </div>
            </div>

            <div v-else>
                <div class="w-16 h-16 mx-auto rounded-full bg-amber-100 text-amber-600 flex items-center justify-center mb-5">
                    <svg class="w-9 h-9" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <h1 class="text-2xl font-extrabold text-gray-900 mb-2">
                    {{ souscription.statut === 'annule' ? 'Paiement annulé' : 'Paiement en attente' }}
                </h1>
                <p class="text-sm text-gray-600 mb-6">
                    Statut actuel de la souscription ({{ souscription.reference_paiement }}) : <strong>{{ souscription.statut }}</strong>.
                </p>
                <Link
                    href="/"
                    class="inline-block px-6 py-3 rounded-xl bg-[#1B6B4A] hover:bg-[#145238] text-white font-bold text-sm transition-colors"
                >
                    Retour à l'accueil
                </Link>
            </div>
        </div>
    </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3'

defineProps({
    souscription: Object,
})

function formatMontant(val) {
    return Number(val || 0).toLocaleString('fr-FR')
}
</script>
