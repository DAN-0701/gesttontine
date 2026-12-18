<template>
    <AppLayout>
        <div class="max-w-2xl mx-auto my-4 bg-white rounded-2xl border border-gray-100 shadow-sm p-6 space-y-6">
            <div class="flex items-center justify-between border-b border-gray-100 pb-4">
                <div>
                    <h1 class="text-xl font-bold text-gray-900">Enregistrer un Paiement Manuel</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Saisie d'un règlement physique (espèces, virement bancaire, chèque...) sur un ou plusieurs tours.
                    </p>
                </div>
                <Link href="/cycles" class="text-xs font-semibold text-[#1B6B4A] hover:underline">
                    ← Retour aux cycles
                </Link>
            </div>

            <form @submit.prevent="submit" class="space-y-5">
                <!-- Cycle & Membre -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Cycle *</label>
                        <select
                            v-model="form.cycle_id"
                            @change="onCycleChange"
                            required
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option :value="null" disabled>Sélectionnez un cycle</option>
                            <option v-for="c in cycles" :key="c.id" :value="c.id">{{ c.libelle }}</option>
                        </select>
                        <p v-if="form.errors.cycle_id" class="text-xs text-red-600 mt-1">{{ form.errors.cycle_id }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Membre *</label>
                        <select
                            v-model="form.member_id"
                            @change="onMemberChange"
                            required
                            :disabled="!selectedCycle"
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] disabled:bg-gray-50"
                        >
                            <option :value="null" disabled>Sélectionnez un membre</option>
                            <option v-for="m in (selectedCycle?.membres || [])" :key="m.id" :value="m.id">{{ m.nom }}</option>
                        </select>
                        <p v-if="form.errors.member_id" class="text-xs text-red-600 mt-1">{{ form.errors.member_id }}</p>
                    </div>
                </div>

                <!-- Tour(s) concerné(s) avec modes d'anticipation -->
                <div v-if="selectedCycle && form.member_id" class="bg-gray-50 rounded-xl border border-gray-200 p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="block text-xs font-bold text-gray-800">Tour(s) concerné(s) *</label>
                        <div v-if="cotisationsNonSoldees.length > 0" class="flex flex-wrap gap-1.5">
                            <button type="button" @click="selectUnTour" class="px-2.5 py-1 rounded-lg bg-white border border-gray-300 hover:border-[#1B6B4A] text-[11px] font-semibold cursor-pointer">
                                1 tour
                            </button>
                            <button type="button" @click="selectToutCycle" class="px-2.5 py-1 rounded-lg bg-[#1B6B4A] text-white text-[11px] font-semibold cursor-pointer">
                                Tout le cycle ({{ cotisationsNonSoldees.length }})
                            </button>
                        </div>
                    </div>
                    <div v-if="cotisationsNonSoldees.length === 0" class="text-xs text-emerald-700 font-semibold py-2">
                        Ce membre est à jour de toutes ses cotisations pour ce cycle.
                    </div>
                    <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto">
                        <label
                            v-for="item in cotisationsNonSoldees"
                            :key="item.tour_id"
                            class="flex items-center justify-between p-2.5 bg-white rounded-lg border border-gray-200 cursor-pointer hover:border-[#1B6B4A] text-xs"
                        >
                            <div class="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    :value="item.tour_id"
                                    v-model="form.tour_ids"
                                    @change="recalculerMontant"
                                    class="rounded text-[#1B6B4A] focus:ring-[#1B6B4A]"
                                />
                                <span class="font-bold text-gray-900">Tour {{ item.tour_numero }}</span>
                            </div>
                            <span class="text-red-600 font-semibold">{{ formatMoney(item.reste_du) }} {{ deviseLabel }}</span>
                        </label>
                    </div>
                    <p v-if="form.errors.tour_ids" class="text-xs text-red-600 mt-1">{{ form.errors.tour_ids }}</p>
                </div>

                <!-- Montant & Date -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">
                            Montant ({{ deviseLabel }}) *
                            <span v-if="totalResteSelectionne > 0" class="text-gray-400 font-normal">(Max: {{ formatMoney(totalResteSelectionne) }})</span>
                        </label>
                        <input
                            v-model.number="form.montant"
                            type="number"
                            min="1"
                            required
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="form.errors.montant" class="text-xs text-red-600 mt-1">{{ form.errors.montant }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Date du paiement *</label>
                        <input
                            v-model="form.date_paiement"
                            type="date"
                            required
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="form.errors.date_paiement" class="text-xs text-red-600 mt-1">{{ form.errors.date_paiement }}</p>
                    </div>
                </div>

                <!-- Moyen de paiement & Référence -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Moyen de paiement *</label>
                        <select
                            v-model="form.moyen_paiement_id"
                            required
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option v-if="canUseCaution" value="caution">
                                Caution (solde disponible{{ cautionDisponible > 0 ? ' : ' + formatMoney(cautionDisponible) + ' ' + deviseLabel : '' }})
                            </option>
                            <option v-for="mp in moyensPaiement" :key="mp.id" :value="mp.id">
                                {{ mp.nom_paiement }}
                            </option>
                        </select>
                        <p v-if="isCautionMode" class="text-[11px] text-amber-700 mt-1">
                            Le montant sera prélevé sur la caution du membre (plafonné au solde disponible). Aucune reconstitution n'est imposée.
                        </p>
                        <p v-if="form.errors.moyen_paiement_id" class="text-xs text-red-600 mt-1">{{ form.errors.moyen_paiement_id }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Référence (optionnel)</label>
                        <input
                            v-model="form.reference"
                            type="text"
                            placeholder="N° reçu, bordereau..."
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                </div>

                <!-- Commentaire -->
                <div>
                    <label class="block text-xs font-semibold text-gray-800 mb-1.5">Commentaire</label>
                    <textarea
                        v-model="form.commentaire"
                        rows="2"
                        placeholder="Observations éventuelles sur le règlement..."
                        class="w-full px-3.5 py-2 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    ></textarea>
                </div>

                <p v-if="form.errors.error" class="p-3 bg-red-50 text-red-700 rounded-lg text-xs font-semibold">{{ form.errors.error }}</p>

                <div class="flex items-center gap-3 pt-3 border-t border-gray-100">
                    <button
                        type="submit"
                        :disabled="form.processing || form.tour_ids.length === 0 || !form.montant"
                        class="flex-1 py-2.5 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-sm font-semibold rounded-lg shadow-sm transition-colors disabled:opacity-50 cursor-pointer"
                    >
                        {{ form.processing ? 'Enregistrement...' : 'Valider le paiement manuel' }}
                    </button>
                    <Link
                        href="/cycles"
                        class="px-5 py-2.5 border border-gray-300 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-lg"
                    >
                        Annuler
                    </Link>
                </div>
            </form>
        </div>
    </AppLayout>
</template>

<script setup>
import { computed } from 'vue'
import { Link, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

const props = defineProps({
    cycles: Array,
    moyensPaiement: Array,
    preselected: Object,
})

const page = usePage()
const canUseCaution = computed(() => {
    const u = page.props.auth?.user
    if (!u) return false
    if (u.is_association_admin || u.role === 'administrateur') return true
    return !!(u.permissions && u.permissions.utiliser_caution)
})

const form = useForm({
    cycle_id: props.preselected?.cycle_id ? Number(props.preselected.cycle_id) : (props.cycles?.[0]?.id || null),
    member_id: props.preselected?.member_id ? Number(props.preselected.member_id) : null,
    tour_ids: [],
    montant: 0,
    date_paiement: new Date().toISOString().split('T')[0],
    moyen_paiement_id: props.moyensPaiement?.[0]?.id || null,
    reference: '',
    commentaire: '',
})

const selectedCycle = computed(() => {
    return (props.cycles || []).find(c => c.id === form.cycle_id) || null
})

const deviseLabel = computed(() => selectedCycle.value?.devise_symbole || 'FCFA')

const selectedMember = computed(() => {
    return (selectedCycle.value?.membres || []).find(m => m.id === form.member_id) || null
})

const cautionDisponible = computed(() => {
    const c = selectedMember.value?.caution
    if (!c) return 0
    if (!['active', 'partiellement_utilisee'].includes(c.statut)) return 0
    return Number(c.montant_restant || 0)
})

const isCautionMode = computed(() => form.moyen_paiement_id === 'caution')

const cotisationsNonSoldees = computed(() => {
    if (!selectedCycle.value || !form.member_id) return []
    const list = []
    for (const tour of selectedCycle.value.tours || []) {
        const cot = (tour.cotisations || []).find(c => c.membre_id === form.member_id)
        if (cot && cot.reste_du > 0 && !['payee', 'paye', 'couverte_par_caution'].includes(cot.statut)) {
            list.push({
                tour_id: tour.id,
                tour_numero: tour.numero,
                reste_du: cot.reste_du,
            })
        }
    }
    return list
})

const totalResteSelectionne = computed(() => {
    return cotisationsNonSoldees.value
        .filter(item => form.tour_ids.includes(item.tour_id))
        .reduce((acc, item) => acc + item.reste_du, 0)
})

function onCycleChange() {
    form.member_id = null
    form.tour_ids = []
    form.montant = 0
}

function onMemberChange() {
    form.tour_ids = []
    if (cotisationsNonSoldees.value.length > 0) {
        form.tour_ids = [cotisationsNonSoldees.value[0].tour_id]
    }
    recalculerMontant()
}

function recalculerMontant() {
    form.montant = totalResteSelectionne.value
}

function selectUnTour() {
    if (cotisationsNonSoldees.value.length > 0) {
        form.tour_ids = [cotisationsNonSoldees.value[0].tour_id]
        recalculerMontant()
    }
}

function selectToutCycle() {
    form.tour_ids = cotisationsNonSoldees.value.map(i => i.tour_id)
    recalculerMontant()
}

function submit() {
    if (isCautionMode.value) {
        if (cautionDisponible.value <= 0) return
        form.transform((data) => ({
            member_id: data.member_id,
            cycle_id: data.cycle_id,
            tour_ids: data.tour_ids,
            motif: data.commentaire || null,
        })).post('/paiements/caution', {
            onFinish: () => form.transform((d) => d),
        })
        return
    }
    form.post('/paiements/manuel')
}

function formatMoney(v) {
    if (!v) return '0'
    return Number(v).toLocaleString('fr-FR')
}
</script>
