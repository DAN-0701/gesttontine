<template>
    <MemberLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <Link href="/membre/cycles" class="text-xs text-[#1B6B4A] hover:underline font-semibold flex items-center gap-1 mb-1">
                        ← Retour aux cycles
                    </Link>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-black text-gray-900">{{ cycle.libelle }}</h1>
                        <span :class="[
                            'px-2.5 py-0.5 rounded-full text-xs font-semibold capitalize',
                            cycle.statut === 'actif' ? 'bg-emerald-50 text-emerald-700' : cycle.statut === 'brouillon' ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600'
                        ]">
                            {{ cycle.statut === 'actif' ? 'En cours' : cycle.statut }}
                        </span>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">
                        {{ (membresMatrix || []).length }} membre(s) · {{ formatMontant(cycle.montant_cotisation) }} FCFA / {{ cycle.periodicite }}
                        <span v-if="cycle.montant_caution > 0" class="ml-2 text-amber-700 font-semibold">· Caution : {{ formatMontant(cycle.montant_caution) }} FCFA</span>
                    </p>
                </div>

                <!-- Action Buttons Payer -->
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="cautionRestante > 0"
                        type="button"
                        @click="openCautionModal"
                        class="px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold shadow-sm transition-all cursor-pointer"
                    >
                        Payer ma caution ({{ formatMontant(cautionRestante) }} FCFA)
                    </button>

                    <button
                        type="button"
                        :disabled="toursNonRegles.length === 0"
                        @click="openPayerModal()"
                        :class="[
                            'px-5 py-2.5 rounded-xl text-xs font-bold shadow-sm transition-all flex items-center gap-2',
                            toursNonRegles.length > 0
                                ? 'bg-[#1B6B4A] hover:bg-[#145338] text-white cursor-pointer'
                                : 'bg-gray-200 text-gray-400 cursor-not-allowed'
                        ]"
                    >
                        <span>{{ toursNonRegles.length > 0 ? 'Régler mes cotisations' : 'Toutes cotisations réglées' }}</span>
                    </button>
                </div>
            </div>

            <!-- Tableau matriciel identique à celui de l'administrateur -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 overflow-hidden">
                <div v-if="(membresMatrix || []).length > 0 && (toursMatrix || []).length > 0" class="overflow-x-auto pb-4">
                    <table class="w-full border-separate border-spacing-2 text-center text-xs">
                        <thead>
                            <tr>
                                <th class="text-left font-semibold text-gray-500 pb-3 pr-4 w-44">
                                    Membre (rang)
                                </th>
                                <th v-for="t in toursMatrix" :key="t.id" class="pb-3 px-1 min-w-[95px]">
                                    <div class="font-bold text-gray-900 text-sm">T{{ t.numero }}</div>
                                    <div class="text-[11px] text-gray-400 font-normal">{{ t.date_prevue }}</div>
                                    <div class="text-[11px] text-gray-500 font-medium capitalize">{{ t.statut }}</div>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="m in membresMatrix" :key="m.id" :class="m.id === member.id ? 'bg-emerald-50/30' : ''">
                                <td class="text-left font-medium text-gray-800 pr-4 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-5 h-5 rounded-full bg-gray-100 text-gray-700 flex items-center justify-center text-[10px] font-bold">
                                            {{ m.rang }}
                                        </span>
                                        <span class="font-bold text-gray-900 ml-1">{{ m.nom }}</span>
                                        <span v-if="m.id === member.id" class="px-1.5 py-0.5 rounded bg-[#1B6B4A] text-white text-[9px] font-bold">Moi</span>
                                    </div>
                                </td>

                                <td v-for="t in toursMatrix" :key="t.id" class="p-0.5">
                                    <div
                                        v-if="t.beneficiaire && t.beneficiaire.id === m.id"
                                        :class="[
                                            'w-full py-3.5 rounded-lg font-bold text-xs flex items-center justify-center',
                                            t.statut === 'ouvert' || t.statut === 'ferme' || t.statut === 'distribue'
                                                ? 'bg-[#155A3E] text-white shadow-2xs'
                                                : 'border-2 border-dashed border-gray-300 text-gray-500 bg-gray-50/50'
                                        ]"
                                    >
                                        Bénéficiaire
                                    </div>

                                    <div
                                        :class="[
                                            'w-full py-2.5 px-1 rounded-lg text-xs font-semibold flex flex-col items-center justify-center transition-all',
                                            getCotisationClass(m, t)
                                        ]"
                                    >
                                        <span>{{ getCotisationStatusText(m, t) }}</span>
                                        <span
                                            v-if="getCotisationReste(m, t) > 0 && t.statut === 'ouvert'"
                                            class="text-[10px] font-normal opacity-90 mt-0.5"
                                        >
                                            {{ formatMontant(getCotisationReste(m, t)) }}
                                        </span>

                                        <!-- Bouton Payer uniquement sur ma propre ligne -->
                                        <button
                                            v-if="m.id === member.id && t.statut === 'ouvert'"
                                            type="button"
                                            :disabled="getCotisationReste(m, t) <= 0"
                                            @click="getCotisationReste(m, t) > 0 && openPayerModal(t.id)"
                                            :class="[
                                                'mt-1.5 px-2.5 py-0.5 rounded text-[10px] font-bold transition-colors',
                                                getCotisationReste(m, t) > 0
                                                    ? 'bg-[#1B6B4A] text-white hover:bg-[#145338] cursor-pointer'
                                                    : 'bg-gray-200 text-gray-400 cursor-not-allowed'
                                            ]"
                                        >
                                            Payer
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="py-10 text-center text-gray-400 text-xs">
                    Ce cycle est actuellement en brouillon. Les tours seront générés dès le démarrage du cycle.
                </div>
            </div>

            <!-- MODAL DE PAIEMENT EN LIGNE (Ordre : 1. Moyen de paiement -> 2. Tours à payer -> 3. Montant) -->
            <div v-if="showPaymentModal" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4" @click.self="showPaymentModal = false">
                <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 space-y-5">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">
                            {{ paymentTypeObjet === 'caution' ? 'Payer ma caution en ligne' : 'Règlement de cotisation en ligne' }}
                        </h3>
                        <button @click="showPaymentModal = false" class="text-gray-400 hover:text-gray-600 text-lg cursor-pointer">&times;</button>
                    </div>

                    <div class="space-y-4">
                        <!-- 1. Moyen de paiement -->
                        <div>
                            <label class="block text-xs font-bold text-gray-800 mb-1.5">1. Moyen de paiement *</label>
                            <select
                                v-model="paymentForm.moyen_paiement_id"
                                class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            >
                                <option v-for="mp in moyensEnLigneList" :key="mp.id" :value="mp.id">
                                    {{ mp.nom_paiement }}
                                </option>
                            </select>
                            <p v-if="moyensEnLigneList.length === 0" class="text-[11px] text-red-600 mt-1">
                                Aucun moyen de paiement en ligne actif pour cette association.
                            </p>
                        </div>

                        <!-- 2. Tours à payer (si cotisation) -->
                        <template v-if="paymentTypeObjet === 'cotisation'">
                            <div class="space-y-2">
                                <label class="block text-xs font-bold text-gray-800">2. Tours à payer *</label>
                                <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 cursor-pointer hover:bg-gray-50">
                                    <input type="radio" v-model="paymentForm.mode_paiement" value="un_tour" class="text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                                    <div>
                                        <p class="text-xs font-bold text-gray-900">Un tour après l'autre</p>
                                        <p class="text-[11px] text-gray-500">Prochain tour non réglé</p>
                                    </div>
                                </label>

                                <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 cursor-pointer hover:bg-gray-50">
                                    <input type="radio" v-model="paymentForm.mode_paiement" value="plusieurs_tours" class="text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                                    <div>
                                        <p class="text-xs font-bold text-gray-900">Sélectionner un nombre de tours à payer (Anticipé)</p>
                                        <p class="text-[11px] text-gray-500">Cochez les tours à régler en avance</p>
                                    </div>
                                </label>

                                <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 cursor-pointer hover:bg-gray-50">
                                    <input type="radio" v-model="paymentForm.mode_paiement" value="tout_cycle" class="text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                                    <div>
                                        <p class="text-xs font-bold text-gray-900">Payer tous les tours du cycle en une fois</p>
                                        <p class="text-[11px] text-gray-500">Règlement total des {{ toursNonRegles.length }} tour(s) restant(s)</p>
                                    </div>
                                </label>
                            </div>

                            <div v-if="paymentForm.mode_paiement === 'plusieurs_tours'" class="p-3 bg-gray-50 rounded-xl space-y-2 max-h-40 overflow-y-auto">
                                <p class="text-[11px] font-bold text-gray-700">Cochez les tours à régler :</p>
                                <label v-for="c in toursNonRegles" :key="c.id" class="flex items-center justify-between text-xs p-1.5 bg-white rounded border border-gray-100 cursor-pointer">
                                    <div class="flex items-center gap-2">
                                        <input type="checkbox" :value="c.tour_id" v-model="paymentForm.tour_ids" class="rounded text-[#1B6B4A]" />
                                        <span class="font-semibold">Tour n° {{ c.tour ? c.tour.numero : c.tour_id }}</span>
                                    </div>
                                    <span class="font-bold text-gray-700">{{ formatMontant(c.montant_attendu - (c.montant_paye || 0)) }} FCFA</span>
                                </label>
                            </div>
                        </template>

                        <!-- 3. Montant (partiel autorisé) -->
                        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-emerald-900">3. Montant à régler :</span>
                                <span class="text-lg font-black text-emerald-800">{{ formatMontant(montantSaisi) }} FCFA</span>
                            </div>

                            <template v-if="paymentTypeObjet === 'cotisation'">
                                <input
                                    v-model.number="paymentForm.montant"
                                    type="number"
                                    min="1"
                                    :max="montantMax"
                                    class="w-full px-3 py-2 rounded-lg border border-emerald-300 bg-white text-sm font-bold text-emerald-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                                    placeholder="Montant à payer"
                                />
                                <div class="flex items-center justify-between text-[11px]">
                                    <span class="text-emerald-800">
                                        Reste dû : <strong>{{ formatMontant(montantMax) }} FCFA</strong>
                                    </span>
                                    <span class="text-emerald-700 font-semibold">Paiement partiel accepté</span>
                                </div>
                                <p v-if="resteApresPaiement > 0" class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5">
                                    Après ce paiement, il restera <strong>{{ formatMontant(resteApresPaiement) }} FCFA</strong> à régler.
                                </p>
                                <p v-else-if="montantSaisi > 0" class="text-[11px] text-emerald-800 bg-emerald-100 border border-emerald-200 rounded-lg px-2.5 py-1.5">
                                    Cette sélection sera entièrement soldée.
                                </p>
                            </template>
                        </div>

                        <div v-if="paymentError" class="p-3 rounded-lg bg-red-50 text-red-700 text-xs font-semibold">
                            {{ paymentError }}
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                        <button type="button" @click="showPaymentModal = false" class="px-4 py-2 border border-gray-300 rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">
                            Annuler
                        </button>
                        <button
                            type="button"
                            @click="confirmerPaiement"
                            :disabled="paymentLoading || montantSaisi <= 0 || montantMax === 0 || !paymentForm.moyen_paiement_id"
                            class="px-5 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold disabled:opacity-50 cursor-pointer"
                        >
                            {{ paymentLoading ? 'Redirection...' : 'Confirmer et payer' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </MemberLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { Link } from '@inertiajs/vue3'
import MemberLayout from '@/Layouts/MemberLayout.vue'

const props = defineProps({
    member: Object,
    cycle: Object,
    membresMatrix: Array,
    toursMatrix: Array,
    mesCotisations: Array,
    moyensPaiementEnLigne: Array,
    cautionCycle: Object,
})

const showPaymentModal = ref(false)
const paymentLoading = ref(false)
const paymentError = ref('')
const paymentTypeObjet = ref('cotisation')

const moyensEnLigneList = computed(() => props.moyensPaiementEnLigne || [])

const cautionRestante = computed(() => {
    const req = Number(props.cycle?.montant_caution || 0)
    if (req <= 0) return 0
    const paye = Number(props.cautionCycle?.montant_initial || 0)
    return Math.max(0, req - paye)
})

const paymentForm = ref({
    mode_paiement: 'un_tour',
    tour_ids: [],
    moyen_paiement_id: props.moyensPaiementEnLigne?.[0]?.id || null,
    montant: null,
})

const toursNonRegles = computed(() => {
    return (props.mesCotisations || []).filter(c => !['paye', 'payee', 'couverte_par_caution'].includes(c.statut))
})

function getCotisation(membre, tour) {
    if (!tour.cotisations) return null
    return tour.cotisations.find(c => c.membre_id === membre.id)
}

function getCotisationReste(membre, tour) {
    const c = getCotisation(membre, tour)
    return c ? Number(c.reste_du ?? (c.montant_attendu - c.montant_paye)) : Number(props.cycle?.montant_cotisation || 0)
}

function getCotisationStatusText(membre, tour) {
    const c = getCotisation(membre, tour)
    if (!c) return (tour.is_retard_applicable && tour.statut === 'ouvert') ? 'En retard' : 'En attente'
    if (c.statut === 'couverte_par_caution') return 'Couvert (Caution)'
    if (c.statut === 'paye' || c.statut === 'payee') return 'Payé'
    if (c.statut === 'partielle' || c.statut === 'partiel') return 'Partiel'
    if (c.reste_du > 0 && tour.statut === 'ouvert' && tour.is_retard_applicable) return 'En retard'
    return 'En attente'
}

function getCotisationClass(membre, tour) {
    const c = getCotisation(membre, tour)
    if (c && c.statut === 'couverte_par_caution') return 'bg-purple-50 text-purple-800 border border-purple-200'
    if (c && (c.statut === 'paye' || c.statut === 'payee')) return 'bg-[#E2F2E9] text-[#1B6B4A]'
    if (c && (c.statut === 'partielle' || c.statut === 'partiel')) return 'bg-blue-50 text-blue-700 border border-blue-200'
    if (tour.statut === 'ouvert' && tour.is_retard_applicable && getCotisationReste(membre, tour) > 0) return 'bg-red-50 text-red-700 border border-red-200'
    if (tour.statut === 'ouvert') return 'bg-amber-50 text-amber-800 border border-amber-200'
    return 'bg-[#F0F0EC] text-gray-600'
}

function openPayerModal(specificTourId = null) {
    paymentError.value = ''
    paymentTypeObjet.value = 'cotisation'
    paymentForm.value = {
        mode_paiement: 'un_tour',
        tour_ids: specificTourId ? [specificTourId] : toursNonRegles.value.slice(0, 1).map(c => c.tour_id),
        moyen_paiement_id: moyensEnLigneList.value[0]?.id || null,
        montant: null,
    }
    paymentForm.value.montant = calculerMontantTotal()
    showPaymentModal.value = true
}

function openCautionModal() {
    paymentError.value = ''
    paymentTypeObjet.value = 'caution'
    paymentForm.value = {
        mode_paiement: 'un_tour',
        tour_ids: [],
        moyen_paiement_id: moyensEnLigneList.value[0]?.id || null,
        montant: cautionRestante.value,
    }
    showPaymentModal.value = true
}

function calculerMontantTotal() {
    if (paymentTypeObjet.value === 'caution') return cautionRestante.value

    if (paymentForm.value.mode_paiement === 'un_tour') {
        if (toursNonRegles.value.length === 0) return 0
        const target = toursNonRegles.value.find(c => paymentForm.value.tour_ids.includes(c.tour_id)) || toursNonRegles.value[0]
        return Math.max(0, Number(target.montant_attendu) - Number(target.montant_paye || 0))
    }
    if (paymentForm.value.mode_paiement === 'plusieurs_tours') {
        return toursNonRegles.value
            .filter(c => paymentForm.value.tour_ids.includes(c.tour_id))
            .reduce((acc, c) => acc + Math.max(0, Number(c.montant_attendu) - Number(c.montant_paye || 0)), 0)
    }
    if (paymentForm.value.mode_paiement === 'tout_cycle') {
        return toursNonRegles.value
            .reduce((acc, c) => acc + Math.max(0, Number(c.montant_attendu) - Number(c.montant_paye || 0)), 0)
    }
    return 0
}

// Montant maximum correspondant à la sélection (reste dû).
const montantMax = computed(() => Math.max(0, Number(calculerMontantTotal()) || 0))

const montantSaisi = computed(() => {
    const valeur = Number(paymentForm.value.montant)
    return Number.isFinite(valeur) && valeur > 0 ? valeur : 0
})

const resteApresPaiement = computed(() => Math.max(0, montantMax.value - montantSaisi.value))

// Toute modification de la sélection remet le montant au maximum disponible.
watch(
    () => [paymentForm.value.mode_paiement, (paymentForm.value.tour_ids || []).join(',')],
    () => {
        paymentForm.value.montant = montantMax.value
    },
)

async function confirmerPaiement() {
    if (!paymentForm.value.moyen_paiement_id) {
        paymentError.value = 'Veuillez sélectionner un moyen de paiement.'
        return
    }

    const montant = Number(paymentForm.value.montant)

    if (!Number.isFinite(montant) || montant <= 0) {
        paymentError.value = 'Veuillez saisir un montant supérieur à 0.'
        return
    }

    if (montant > montantMax.value) {
        paymentError.value = `Le montant ne peut pas dépasser ${formatMontant(montantMax.value)} FCFA.`
        return
    }

    paymentLoading.value = true
    paymentError.value = ''

    try {
        const response = await fetch('/membre/paiement-en-ligne/initier', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            },
            body: JSON.stringify({
                cycle_id: props.cycle.id,
                type_objet: paymentTypeObjet.value,
                moyen_paiement_id: paymentForm.value.moyen_paiement_id,
                mode_paiement: paymentForm.value.mode_paiement,
                tour_ids: paymentForm.value.tour_ids,
                montant: montant,
            })
        })

        const data = await response.json()

        if (response.ok && data.payment_url) {
            window.location.href = data.payment_url
        } else {
            paymentError.value = data.message || 'Erreur lors de l\'initialisation du paiement.'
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
