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
                        {{ (membresMatrix || []).length }} membre(s) · {{ formatMontant(cycle.montant_cotisation) }} {{ deviseLabel }} / {{ cycle.periodicite }}
                        <span v-if="cycle.montant_caution > 0" class="ml-2 text-amber-700 font-semibold">· Caution : {{ formatMontant(cycle.montant_caution) }} {{ deviseLabel }}</span>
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
                        Payer ma caution ({{ formatMontant(cautionRestante) }} {{ deviseLabel }})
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
                                            v-if="getCotisationReste(m, t) > 0"
                                            class="text-[10px] font-normal opacity-90 mt-0.5"
                                        >
                                            Reste: {{ formatMontant(getCotisationReste(m, t)) }} {{ cycle?.devise_symbole || cycle?.devise?.symbole || 'FCFA' }}
                                        </span>

                                        <!-- Bouton Payer uniquement sur ma propre ligne -->
                                        <div v-if="m.id === member.id && t.statut === 'ouvert'" class="flex flex-col items-center gap-1 mt-1.5">
                                            <button
                                                type="button"
                                                :disabled="getCotisationReste(m, t) <= 0"
                                                @click="getCotisationReste(m, t) > 0 && openPayerModal(t.id)"
                                                :class="[
                                                    'px-2.5 py-0.5 rounded text-[10px] font-bold transition-colors',
                                                    getCotisationReste(m, t) > 0
                                                        ? 'bg-[#1B6B4A] text-white hover:bg-[#145338] cursor-pointer'
                                                        : 'bg-gray-200 text-gray-400 cursor-not-allowed'
                                                ]"
                                            >
                                                Payer
                                            </button>
                                            <button
                                                v-if="getCotisationReste(m, t) > 0 && cautionDisponibleMontant > 0 && !['payee','paye','couverte_par_caution'].includes(getCotisation(m, t)?.statut)"
                                                type="button"
                                                @click="payerParCaution(t.id)"
                                                class="px-2.5 py-0.5 rounded text-[10px] font-bold bg-amber-500 hover:bg-amber-600 text-white cursor-pointer"
                                                title="Payer ce tour avec ma caution"
                                            >
                                                Payer par caution
                                            </button>
                                        </div>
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

            <!-- MODAL DE PAIEMENT EN LIGNE (Design uniforme Admin / Membre avec pied fixe) -->
            <div
                v-if="showPaymentModal"
                class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-3 sm:p-4 backdrop-blur-xs animate-in fade-in duration-150"
                @click.self="showPaymentModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[calc(100dvh-1.5rem)] sm:max-h-[90vh] flex flex-col overflow-hidden my-auto">
                    <!-- En-tête fixe -->
                    <div class="px-6 pt-5 pb-3 border-b border-gray-100 flex items-center justify-between shrink-0">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">
                                {{ paymentTypeObjet === 'caution' ? 'Payer ma caution en ligne' : 'Règlement de cotisation en ligne' }}
                            </h3>
                            <p class="text-xs text-gray-500">
                                {{ cycle?.libelle }} · Paiement sécurisé en ligne
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="showPaymentModal = false"
                            class="text-gray-400 hover:text-gray-600 font-bold p-1 text-lg cursor-pointer"
                        >
                            &times;
                        </button>
                    </div>

                    <!-- Corps scrollable -->
                    <div class="px-4 sm:px-6 py-4 overflow-y-auto flex-1 min-h-0 space-y-4">
                        <!-- Encarts montants (identiques au modal Admin) -->
                        <div class="grid grid-cols-2 gap-3">
                            <div class="bg-gray-50 p-3 rounded-xl border border-gray-100">
                                <p class="text-[11px] text-gray-500 font-medium">Déjà payé</p>
                                <p class="text-base font-bold text-gray-900 mt-1">
                                    {{ formatMontant(dejaPayeSelection) }} {{ deviseLabel }}
                                </p>
                            </div>
                            <div class="bg-red-50 p-3 rounded-xl border border-red-100">
                                <p class="text-[11px] text-red-600 font-medium">Reste dû</p>
                                <p class="text-base font-bold text-red-700 mt-1">
                                    {{ formatMontant(montantMax) }} {{ deviseLabel }}
                                </p>
                            </div>
                        </div>

                        <!-- 1. Moyen de paiement -->
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1">1. Moyen de paiement *</label>
                            <select
                                v-model="paymentForm.moyen_paiement_id"
                                @change="onMoyenChange"
                                class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            >
                                <option v-if="paymentTypeObjet === 'cotisation'" value="caution" :disabled="cautionDisponibleMontant <= 0">
                                    Caution (solde: {{ formatMontant(cautionDisponibleMontant) }} {{ deviseLabel }}){{ cautionDisponibleMontant <= 0 ? ' - indisponible' : '' }}
                                </option>
                                <option v-for="mp in moyensEnLigneList" :key="mp.id" :value="mp.id">
                                    {{ mp.nom_paiement }} (En ligne / Mobile)
                                </option>
                            </select>
                            <p v-if="isCautionMode" class="text-[11px] text-amber-700 mt-1">
                                Le montant sera prélevé sur votre caution (plafonné au solde disponible). Aucune reconstitution n'est imposée.
                            </p>
                            <p v-else-if="moyensEnLigneList.length === 0" class="text-[11px] text-red-600 mt-1">
                                <template v-if="!supporteCinetpay">
                                    Les paiements en ligne ne sont pas disponibles dans la devise de ce cycle ({{ deviseLabel }}). Contactez le gestionnaire pour un paiement manuel.
                                </template>
                                <template v-else>
                                    Aucun moyen de paiement en ligne actif pour cette association.
                                </template>
                            </p>
                        </div>

                        <!-- 2. Tours à payer (si cotisation, options compactes comme Admin) -->
                        <template v-if="paymentTypeObjet === 'cotisation'">
                            <div class="space-y-1.5">
                                <label class="block text-xs font-semibold text-gray-900">2. Tours à payer *</label>
                                <div class="grid grid-cols-1 gap-1.5 text-xs">
                                    <label class="flex items-center gap-2 p-2 rounded-lg border border-gray-200 cursor-pointer hover:bg-gray-50">
                                        <input type="radio" v-model="paymentForm.mode_paiement" value="un_tour" class="text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                                        <span class="font-semibold text-gray-800">Un tour après l'autre (Prochain tour non réglé)</span>
                                    </label>
                                    <label class="flex items-center gap-2 p-2 rounded-lg border border-gray-200 cursor-pointer hover:bg-gray-50">
                                        <input type="radio" v-model="paymentForm.mode_paiement" value="plusieurs_tours" class="text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                                        <span class="font-semibold text-gray-800">Sélectionner un nombre de tours à payer (Anticipé)</span>
                                    </label>
                                    <label class="flex items-center gap-2 p-2 rounded-lg border border-gray-200 cursor-pointer hover:bg-gray-50">
                                        <input type="radio" v-model="paymentForm.mode_paiement" value="tout_cycle" class="text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                                        <span class="font-semibold text-gray-800">Payer tous les tours du cycle en une fois ({{ toursNonRegles.length }} tour(s))</span>
                                    </label>
                                </div>
                            </div>

                            <div v-if="paymentForm.mode_paiement === 'plusieurs_tours'" class="p-3 bg-gray-50 rounded-xl border border-gray-200 space-y-1.5 max-h-36 overflow-y-auto">
                                <p class="text-[11px] font-bold text-gray-700">Cochez les tours à régler :</p>
                                <label v-for="c in toursNonRegles" :key="c.id" class="flex items-center justify-between text-xs p-1.5 bg-white rounded border border-gray-100 cursor-pointer">
                                    <div class="flex items-center gap-2">
                                        <input type="checkbox" :value="c.tour_id" v-model="paymentForm.tour_ids" class="rounded text-[#1B6B4A]" />
                                        <span class="font-semibold">Tour {{ c.tour ? c.tour.numero : c.tour_id }}</span>
                                    </div>
                                    <span class="text-gray-600 font-medium">{{ formatMontant(c.montant_attendu - (c.montant_paye || 0)) }} {{ deviseLabel }}</span>
                                </label>
                            </div>
                        </template>

                        <!-- 3. Montant à régler -->
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1">
                                3. Montant à régler ({{ deviseLabel }}) *
                            </label>
                            <template v-if="paymentTypeObjet === 'cotisation'">
                                <input
                                    v-model.number="paymentForm.montant"
                                    type="number"
                                    min="1"
                                    :max="montantMax"
                                    class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                                    placeholder="Montant à payer"
                                />
                                <p v-if="resteApresPaiement > 0" class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5 mt-1.5">
                                    Après ce paiement, il restera <strong>{{ formatMontant(resteApresPaiement) }} {{ deviseLabel }}</strong> à régler.
                                </p>
                                <p v-else-if="montantSaisi > 0" class="text-[11px] text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg px-2.5 py-1.5 mt-1.5">
                                    Cette sélection sera entièrement soldée.
                                </p>
                            </template>
                            <div v-else class="px-3 py-2.5 rounded-lg border border-emerald-200 bg-emerald-50 text-sm font-black text-emerald-800">
                                {{ formatMontant(montantSaisi) }} {{ deviseLabel }}
                            </div>
                        </div>

                        <div v-if="paymentError" class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs font-semibold">
                            {{ paymentError }}
                        </div>
                    </div>

                    <!-- Pied fixe (toujours visible à l'écran) -->
                    <div class="px-4 sm:px-6 py-3 sm:py-4 border-t border-gray-100 bg-white flex flex-col-reverse sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3 shrink-0">
                        <button
                            type="button"
                            @click="confirmerPaiement"
                            :disabled="paymentLoading || montantSaisi <= 0 || montantMax === 0 || !paymentForm.moyen_paiement_id"
                            :class="[
                                'flex-1 inline-flex items-center justify-center gap-2 py-2.5 text-white text-xs font-semibold rounded-lg transition-colors',
                                (paymentLoading || montantSaisi <= 0 || montantMax === 0 || !paymentForm.moyen_paiement_id)
                                    ? 'bg-gray-400 cursor-not-allowed'
                                    : 'bg-[#1B6B4A] hover:bg-[#155A3E] cursor-pointer'
                            ]"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span>{{ paymentLoading ? 'Redirection...' : 'Confirmer et payer' }}</span>
                        </button>
                        <button
                            type="button"
                            @click="showPaymentModal = false"
                            class="w-full sm:w-auto px-4 py-2.5 border border-gray-300 hover:bg-gray-50 text-gray-700 text-xs font-semibold rounded-lg cursor-pointer"
                        >
                            Fermer
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </MemberLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import MemberLayout from '@/Layouts/MemberLayout.vue'

const props = defineProps({
    member: Object,
    cycle: Object,
    membresMatrix: Array,
    toursMatrix: Array,
    mesCotisations: Array,
    moyensPaiementEnLigne: Array,
    supporteCinetpay: {
        type: Boolean,
        default: true,
    },
    cautionCycle: Object,
})

const showPaymentModal = ref(false)
const paymentLoading = ref(false)
const paymentError = ref('')
const paymentTypeObjet = ref('cotisation')

const moyensEnLigneList = computed(() => props.moyensPaiementEnLigne || [])

const deviseLabel = computed(() =>
    props.cycle?.devise_symbole || props.cycle?.devise?.symbole || 'FCFA'
)

const cautionRestante = computed(() => {
    const req = Number(props.cycle?.montant_caution || 0)
    if (req <= 0) return 0
    const paye = Number(props.cautionCycle?.montant_initial || 0)
    return Math.max(0, req - paye)
})

const cautionDisponibleMontant = computed(() => {
    const c = props.cautionCycle
    if (!c) return 0
    if (!['active', 'partiellement_utilisee'].includes(c.statut)) return 0
    return Number(c.montant_restant || 0)
})

function payerParCaution(tourId) {
    const c = (props.mesCotisations || []).find(x => x.tour_id === tourId)
    if (!c) {
        paymentError.value = "Cotisation introuvable pour ce tour."
        showPaymentModal.value = false
        return
    }
    if (!confirm(`Utiliser votre caution pour payer ce tour ? (solde caution : ${formatMontant(cautionDisponibleMontant.value)} ${deviseLabel.value})`)) return
    router.post(`/membre/cotisations/${c.id}/utiliser-caution`, {}, { preserveScroll: true })
}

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
    const reste = getCotisationReste(membre, tour)
    const tourTermine = ['termine', 'ferme', 'cloture', 'cloturé'].includes(String(tour.statut || '').toLowerCase())

    if (c && c.statut === 'couverte_par_caution') return 'Couvert (Caution)'
    if (c && (c.statut === 'paye' || c.statut === 'payee')) return 'Payé'
    if (c && (c.statut === 'partielle' || c.statut === 'partiel')) {
        return (tourTermine || tour.is_retard_applicable) ? 'Partiel (en retard)' : 'Partiel'
    }
    if (reste > 0 && (tourTermine || (tour.statut === 'ouvert' && tour.is_retard_applicable))) {
        return 'Impayé'
    }
    if (!c) return (tour.statut === 'ouvert' && tour.is_retard_applicable) ? 'En retard' : 'En attente'
    if (tour.statut === 'ouvert') return 'En attente'
    return 'Non payé'
}

function getCotisationClass(membre, tour) {
    const c = getCotisation(membre, tour)
    const reste = getCotisationReste(membre, tour)
    const tourTermine = ['termine', 'ferme', 'cloture', 'cloturé'].includes(String(tour.statut || '').toLowerCase())

    if (c && c.statut === 'couverte_par_caution') return 'bg-purple-50 text-purple-800 border border-purple-200'
    if (c && (c.statut === 'paye' || c.statut === 'payee')) return 'bg-[#E2F2E9] text-[#1B6B4A]'
    if (reste > 0 && (tourTermine || (tour.statut === 'ouvert' && tour.is_retard_applicable))) {
        return 'bg-red-50 text-red-700 border border-red-200'
    }
    if (c && (c.statut === 'partielle' || c.statut === 'partiel')) return 'bg-blue-50 text-blue-700 border border-blue-200'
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

const dejaPayeSelection = computed(() => {
    if (paymentTypeObjet.value === 'caution') {
        return Number(props.cautionCycle?.montant_initial || 0)
    }
    if (paymentForm.value.mode_paiement === 'un_tour') {
        if (toursNonRegles.value.length === 0) return 0
        const target = toursNonRegles.value.find(c => paymentForm.value.tour_ids.includes(c.tour_id)) || toursNonRegles.value[0]
        return Number(target?.montant_paye || 0)
    }
    if (paymentForm.value.mode_paiement === 'plusieurs_tours') {
        return toursNonRegles.value
            .filter(c => paymentForm.value.tour_ids.includes(c.tour_id))
            .reduce((acc, c) => acc + Number(c.montant_paye || 0), 0)
    }
    if (paymentForm.value.mode_paiement === 'tout_cycle') {
        return toursNonRegles.value
            .reduce((acc, c) => acc + Number(c.montant_paye || 0), 0)
    }
    return 0
})

const montantSaisi = computed(() => {
    const valeur = Number(paymentForm.value.montant)
    return Number.isFinite(valeur) && valeur > 0 ? valeur : 0
})

const isCautionMode = computed(() => paymentTypeObjet.value === 'cotisation' && paymentForm.value.moyen_paiement_id === 'caution')

function onMoyenChange() {
    // no-op, computed handles mode
}

const resteApresPaiement = computed(() => Math.max(0, montantMax.value - montantSaisi.value))

// Toute modification de la sélection remet le montant au maximum disponible.
watch(
    () => [paymentForm.value.mode_paiement, (paymentForm.value.tour_ids || []).join(',')],
    () => {
        paymentForm.value.montant = montantMax.value
    },
)

async function confirmerPaiement() {
    if (isCautionMode.value) {
        if (cautionDisponibleMontant.value <= 0) {
            paymentError.value = 'Aucune caution disponible.'
            return
        }
        const tourIds = paymentForm.value.mode_paiement === 'tout_cycle'
            ? toursNonRegles.value.map(c => c.tour_id)
            : (paymentForm.value.mode_paiement === 'plusieurs_tours'
                ? paymentForm.value.tour_ids
                : [ (toursNonRegles.value.find(c => paymentForm.value.tour_ids.includes(c.tour_id)) || toursNonRegles.value[0])?.tour_id ].filter(Boolean))
        if (!tourIds.length) {
            paymentError.value = 'Sélectionnez au moins un tour à régler.'
            return
        }
        paymentLoading.value = true
        paymentError.value = ''
        router.post('/membre/paiements/caution', {
            cycle_id: props.cycle.id,
            tour_ids: tourIds,
        }, {
            preserveScroll: true,
            onSuccess: () => { showPaymentModal.value = false },
            onError: (errors) => { paymentError.value = Object.values(errors || {})[0] || 'Erreur lors du paiement par caution.' },
            onFinish: () => { paymentLoading.value = false },
        })
        return
    }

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
        paymentError.value = `Le montant ne peut pas dépasser ${formatMontant(montantMax.value)} ${deviseLabel.value}.`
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
