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
                    Votre clé d'accès vous a été envoyée par email à <strong>{{ souscription.email }}</strong>.
                    Pour votre sécurité, elle n'est plus affichée ici : conservez précieusement cet email.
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
                </div>

                <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6 text-left">
                    <p class="text-xs text-amber-800">
                        <strong>Prochaine étape :</strong> ouvrez l'email reçu à l'adresse
                        <strong>{{ souscription.email }}</strong> (pensez à vérifier vos spams), puis utilisez la clé
                        d'accès qu'il contient pour créer votre association.
                    </p>
                </div>

                <div class="flex flex-col sm:flex-row gap-3 justify-center">
                    <Link
                        href="/creer-association?mode=cle"
                        class="px-6 py-3 rounded-xl bg-[#1B6B4A] hover:bg-[#145238] text-white font-bold text-sm transition-colors"
                    >
                        Créer mon association avec ma clé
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
                <p v-if="souscription.moyen_paiement?.code_paiement === 'MAIN_EN_MAIN'" class="text-sm text-gray-600 mb-6">
                    Votre paiement en main propre a bien été enregistré. Votre clé d'accès vous sera envoyée par email dès que le superadministrateur aura validé l'encaissement.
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
