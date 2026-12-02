<template>
    <MemberLayout>
        <div class="max-w-md mx-auto my-8 bg-white rounded-2xl border border-gray-200 shadow-lg p-6 space-y-6">
            <div class="text-center space-y-2 border-b border-gray-100 pb-4">
                <span class="inline-block px-3 py-1 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold uppercase tracking-wider">
                    Passerelle CinetPay · Mode Sandbox Local
                </span>
                <h1 class="text-lg font-black text-gray-900">Confirmation de Paiement en Ligne</h1>
                <p class="text-xs text-gray-500">
                    Référence transaction : <span class="font-mono font-bold text-gray-800">{{ transaction.transaction_id }}</span>
                </p>
            </div>

            <div class="bg-[#F5F5F0] rounded-xl p-4 space-y-2 text-xs">
                <div class="flex justify-between">
                    <span class="text-gray-500">Moyen sélectionné :</span>
                    <span class="font-bold text-gray-900">{{ transaction.moyen_paiement?.nom_paiement || 'CinetPay' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Cycle :</span>
                    <span class="font-bold text-gray-900">{{ transaction.cycle?.libelle }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Objet :</span>
                    <span class="font-bold text-gray-900 capitalize">{{ transaction.type_objet }}</span>
                </div>
                <div class="flex justify-between pt-2 border-t border-gray-200 text-sm">
                    <span class="font-bold text-gray-800">Montant à payer :</span>
                    <span class="font-black text-[#1B6B4A]">{{ Number(transaction.montant).toLocaleString('fr-FR') }} {{ transaction.devise }}</span>
                </div>
            </div>

            <p class="text-[11px] text-gray-500 text-center">
                En production, vous êtes redirigé vers la page sécurisée CinetPay. En environnement local sans clé API configurée, simulez le retour ci-dessous :
            </p>

            <div class="flex flex-col gap-2.5">
                <button
                    type="button"
                    @click="confirmer('accepte')"
                    :disabled="loading"
                    class="w-full py-3 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm cursor-pointer disabled:opacity-50"
                >
                    Simuler Paiement Réussi (ACCEPTED)
                </button>
                <button
                    type="button"
                    @click="confirmer('refuse')"
                    :disabled="loading"
                    class="w-full py-2.5 rounded-xl border border-red-200 text-red-700 hover:bg-red-50 text-xs font-bold cursor-pointer disabled:opacity-50"
                >
                    Simuler Échec / Annulation (REFUSED)
                </button>
            </div>
        </div>
    </MemberLayout>
</template>

<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import MemberLayout from '@/Layouts/MemberLayout.vue'

const props = defineProps({
    transaction: Object,
})

const loading = ref(false)

function confirmer(decision) {
    loading.value = true
    router.post(`/paiement-en-ligne/simulate/${props.transaction.transaction_id}`, {
        decision,
    })
}
</script>
