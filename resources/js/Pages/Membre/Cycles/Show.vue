<template>
    <MemberLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <Link href="/membre/cycles" class="text-xs text-[#1B6B4A] hover:underline font-semibold flex items-center gap-1">
                            ← Retour aux cycles
                        </Link>
                    </div>
                    <h1 class="text-2xl font-black text-gray-900 mt-1">{{ cycle.libelle }}</h1>
                    <p class="text-xs text-gray-500">
                        Cotisation : {{ formatMontant(cycle.montant_cotisation) }} FCFA · Périodicité : {{ cycle.periodicite }}
                    </p>
                </div>

                <!-- Action Button Payer -->
                <button
                    type="button"
                    @click="openPayerModal"
                    class="px-6 py-3 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-md transition-all flex items-center gap-2 cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                    <span>Régler ma cotisation (Anticipé disponible)</span>
                </button>
            </div>

            <!-- Mes Cotisations sur ce Cycle -->
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                <h3 class="text-sm font-bold text-gray-900">Mes tours et statut de mes règlements</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3">Tour n°</th>
                                <th class="p-3">Date Prévue</th>
                                <th class="p-3">Montant Attendu</th>
                                <th class="p-3">Montant Versé</th>
                                <th class="p-3">Statut</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="c in mesCotisations" :key="c.id" class="hover:bg-gray-50">
                                <td class="p-3 font-bold text-gray-900">Tour {{ c.tour ? c.tour.numero : '-' }}</td>
                                <td class="p-3">{{ c.tour ? c.tour.date_prevue : '-' }}</td>
                                <td class="p-3">{{ formatMontant(c.montant_attendu) }} FCFA</td>
                                <td class="p-3 font-semibold" :class="c.montant_verse >= c.montant_attendu ? 'text-emerald-600' : 'text-gray-900'">
                                    {{ formatMontant(c.montant_verse) }} FCFA
                                </td>
                                <td class="p-3">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                        c.statut === 'paye' || c.statut === 'payee' ? 'bg-emerald-100 text-emerald-800' :
                                        c.statut === 'en_retard' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800'
                                    ]">
                                        {{ c.statut }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tableau d'avancement des Tours du Cycle (Strictement Consultatif) -->
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">Tableau récapitulatif des tours du cycle</h3>
                        <p class="text-xs text-gray-500">Vue globale des tours et des bénéficiaires prévus.</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3">Tour</th>
                                <th class="p-3">Bénéficiaire prévu</th>
                                <th class="p-3">Date Prévue</th>
                                <th class="p-3">Statut du tour</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="t in cycle.tours" :key="t.id" class="hover:bg-gray-50">
                                <td class="p-3 font-bold text-gray-900">Tour n° {{ t.numero }}</td>
                                <td class="p-3 font-semibold text-gray-900">
                                    {{ t.beneficiaire ? `${t.beneficiaire.prenom} ${t.beneficiaire.nom}` : 'Non assigné' }}
                                    <span v-if="t.beneficiaire && t.beneficiaire.id === member.id" class="ml-1 text-[10px] text-[#1B6B4A] font-bold">(C'est vous !)</span>
                                </td>
                                <td class="p-3">{{ t.date_prevue }}</td>
                                <td class="p-3">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                        t.statut === 'ouvert' ? 'bg-blue-100 text-blue-800' :
                                        t.statut === 'ferme' || t.statut === 'cloture' ? 'bg-gray-100 text-gray-700' : 'bg-amber-100 text-amber-800'
                                    ]">
                                        {{ t.statut }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- MODAL DE PAIEMENT (1 tour, plusieurs tours, tout le cycle) -->
            <div v-if="showPaymentModal" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 space-y-5 animate-in fade-in">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Règlement de cotisation</h3>
                        <button @click="showPaymentModal = false" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                    </div>

                    <div class="space-y-4">
                        <p class="text-xs text-gray-600">Choisissez votre mode de paiement pour ce cycle :</p>

                        <!-- Radio Options -->
                        <div class="space-y-2">
                            <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 cursor-pointer hover:bg-gray-50">
                                <input type="radio" v-model="paymentForm.mode_paiement" value="un_tour" class="text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                                <div>
                                    <p class="text-xs font-bold text-gray-900">Payer le prochain tour</p>
                                    <p class="text-[11px] text-gray-500">1 tour · {{ formatMontant(cycle.montant_cotisation) }} FCFA</p>
                                </div>
                            </label>

                            <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 cursor-pointer hover:bg-gray-50">
                                <input type="radio" v-model="paymentForm.mode_paiement" value="plusieurs_tours" class="text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                                <div>
                                    <p class="text-xs font-bold text-gray-900">Payer plusieurs tours au choix (Anticipé)</p>
                                    <p class="text-[11px] text-gray-500">Sélectionnez les tours que vous souhaitez régler en avance</p>
                                </div>
                            </label>

                            <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 cursor-pointer hover:bg-gray-50">
                                <input type="radio" v-model="paymentForm.mode_paiement" value="tout_cycle" class="text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                                <div>
                                    <p class="text-xs font-bold text-gray-900">Payer l'intégralité du cycle restant</p>
                                    <p class="text-[11px] text-gray-500">Règlement total de toutes mes cotisations futures</p>
                                </div>
                            </label>
                        </div>

                        <!-- Checkboxes pour plusieurs tours -->
                        <div v-if="paymentForm.mode_paiement === 'plusieurs_tours'" class="p-3 bg-gray-50 rounded-xl space-y-2 max-h-40 overflow-y-auto">
                            <p class="text-[11px] font-bold text-gray-700">Cochez les tours à régler :</p>
                            <label v-for="c in toursNonRegles" :key="c.id" class="flex items-center gap-2 text-xs">
                                <input type="checkbox" :value="c.tour_id" v-model="paymentForm.tour_ids" class="rounded text-[#1B6B4A]" />
                                <span>Tour n° {{ c.tour ? c.tour.numero : c.tour_id }} ({{ formatMontant(c.montant_attendu) }} FCFA)</span>
                            </label>
                        </div>

                        <!-- Total calculé -->
                        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-emerald-900">Total à régler :</span>
                            <span class="text-lg font-black text-emerald-800">{{ formatMontant(calculerMontantTotal()) }} FCFA</span>
                        </div>

                        <div v-if="paymentError" class="p-3 rounded-lg bg-red-50 text-red-700 text-xs font-semibold">
                            {{ paymentError }}
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                        <button type="button" @click="showPaymentModal = false" class="px-4 py-2 border border-gray-300 rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50">
                            Annuler
                        </button>
                        <button
                            type="button"
                            @click="confirmerPaiement"
                            :disabled="paymentLoading || calculerMontantTotal() === 0"
                            class="px-5 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold disabled:opacity-50 cursor-pointer"
                        >
                            {{ paymentLoading ? 'Traitement...' : 'Confirmer et payer' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </MemberLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import MemberLayout from '@/Layouts/MemberLayout.vue'

const props = defineProps({
    member: Object,
    cycle: Object,
    cotisations: Array,
    mesCotisations: Array,
})

const showPaymentModal = ref(false)
const paymentLoading = ref(false)
const paymentError = ref('')

const paymentForm = ref({
    mode_paiement: 'un_tour',
    tour_ids: [],
})

const toursNonRegles = computed(() => {
    return props.mesCotisations.filter(c => c.statut !== 'paye' && c.statut !== 'payee')
})

function openPayerModal() {
    paymentError.value = ''
    paymentForm.value = {
        mode_paiement: 'un_tour',
        tour_ids: toursNonRegles.value.slice(0, 1).map(c => c.tour_id),
    }
    showPaymentModal.value = true
}

function calculerMontantTotal() {
    const montantUnitaire = Number(props.cycle.montant_cotisation) || 0

    if (paymentForm.value.mode_paiement === 'un_tour') {
        return toursNonRegles.value.length > 0 ? montantUnitaire : 0
    }
    if (paymentForm.value.mode_paiement === 'plusieurs_tours') {
        return paymentForm.value.tour_ids.length * montantUnitaire
    }
    if (paymentForm.value.mode_paiement === 'tout_cycle') {
        return toursNonRegles.value.length * montantUnitaire
    }
    return 0
}

async function confirmerPaiement() {
    paymentLoading.value = true
    paymentError.value = ''

    try {
        const response = await fetch('/membre/payer', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            },
            body: JSON.stringify({
                cycle_id: props.cycle.id,
                mode_paiement: paymentForm.value.mode_paiement,
                tour_ids: paymentForm.value.tour_ids,
            })
        })

        const data = await response.json()

        if (response.ok) {
            showPaymentModal.value = false
            router.reload()
        } else {
            paymentError.value = data.message || 'Erreur lors du paiement.'
        }
    } catch (e) {
        paymentError.value = 'Erreur réseau.'
    } finally {
        paymentLoading.value = false
    }
}

function formatMontant(v) {
    if (!v) return '0'
    return Number(v).toLocaleString('fr-FR')
}
</script>
