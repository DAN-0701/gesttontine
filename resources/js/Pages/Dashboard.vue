<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <!-- Header avec Sélecteur de cycle -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">Tableau de bord</h1>
                    <p class="text-sm text-gray-500 mt-1">
                        Vue d'ensemble et suivi des cotisations par cycle.
                    </p>
                </div>

                <div v-if="canViewCycles" class="flex items-center gap-2">
                    <label class="text-xs font-semibold text-gray-700 whitespace-nowrap">Cycle observé :</label>
                    <select
                        :value="selectedCycleId || ''"
                        :disabled="!availableCycles || availableCycles.length === 0"
                        @change="onCycleChange($event.target.value)"
                        class="px-3 py-2 text-xs font-semibold rounded-xl border border-gray-300 bg-white text-gray-900 shadow-2xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none cursor-pointer disabled:bg-gray-50 disabled:text-gray-400 disabled:cursor-not-allowed"
                    >
                        <option v-if="!availableCycles || availableCycles.length === 0" value="" disabled>
                            Aucun cycle disponible
                        </option>
                        <option
                            v-for="c in availableCycles"
                            :key="c.id"
                            :value="c.id"
                        >
                            {{ c.libelle }} ({{ c.statut }})
                        </option>
                    </select>
                </div>
            </div>

            <div v-if="canViewCycles" class="space-y-6">
                <!-- Info barre sous le header -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-4 rounded-xl border border-gray-100 shadow-2xs">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-bold text-gray-900 text-sm">{{ hasCycle ? displayCycle.libelle : 'Aucun cycle créé' }}</span>
                        <span class="text-gray-300">·</span>
                        <span class="text-xs text-gray-600">
                            Tour {{ displayCycle.tour_actuel }} sur {{ displayCycle.total_tours }}
                        </span>
                        <template v-if="displayCycle.date_echeance">
                            <span class="text-gray-300">·</span>
                            <span class="text-xs text-gray-600">
                                Échéance le {{ formatDate(displayCycle.date_echeance) }}
                            </span>
                        </template>
                        <span
                            :class="[
                                'inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold',
                                !hasCycle
                                    ? 'bg-gray-100 text-gray-600'
                                    : displayCycle.statut === 'actif'
                                    ? 'bg-emerald-50 text-emerald-700'
                                    : displayCycle.statut === 'brouillon'
                                    ? 'bg-amber-100 text-amber-800'
                                    : 'bg-gray-100 text-gray-700'
                            ]"
                        >
                            {{ !hasCycle ? 'En attente de cycle' : (displayCycle.statut === 'actif' ? 'En cours' : (displayCycle.statut === 'brouillon' ? 'Brouillon' : 'Terminé')) }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2 flex-wrap">
                        <template v-if="hasCycle">
                            <Link
                                v-if="canViewCycleParams"
                                :href="`/cycles/${displayCycle.id}/parametres`"
                                class="inline-flex items-center gap-2 px-4 py-2 border border-[#1B6B4A] text-[#1B6B4A] hover:bg-emerald-50 text-xs font-semibold rounded-lg transition-colors cursor-pointer self-start sm:self-auto"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <span>Voir les paramètres de création</span>
                            </Link>
                            <Link
                                :href="`/cycles/${displayCycle.id}`"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-semibold rounded-lg shadow-sm transition-colors cursor-pointer self-start sm:self-auto"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 00-2-2h-2a2 2 0 00-2 2" />
                                </svg>
                                <span>Ouvrir le tableau matriciel</span>
                            </Link>
                        </template>
                        <Link
                            v-else
                            href="/cycles/create"
                            class="inline-flex items-center gap-2 px-4 py-2 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-semibold rounded-lg shadow-sm transition-colors cursor-pointer self-start sm:self-auto"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>Créer un premier cycle</span>
                        </Link>
                    </div>
                </div>

                <!-- Filtres des graphiques du cycle -->
                <div class="bg-white p-4 rounded-xl border border-gray-100 shadow-2xs flex flex-col lg:flex-row lg:items-end lg:justify-between gap-3">
                    <div>
                        <p class="text-sm font-bold text-gray-900">Analyse du cycle</p>
                        <p class="text-xs text-gray-500 mt-0.5">Les indicateurs et graphiques ci-dessous suivent ces filtres.</p>
                    </div>

                    <div class="flex flex-wrap items-end gap-3">
                        <label v-if="toursDisponibles.length" class="flex flex-col gap-1 text-[11px] font-semibold text-gray-600">
                            Tour
                            <select
                                v-model="tourSelectionne"
                                class="px-3 py-2 text-xs rounded-xl border border-gray-300 bg-white text-gray-900 shadow-2xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none cursor-pointer"
                                @change="appliquerFiltresStatistiques"
                            >
                                <option value="tous">Tous les tours</option>
                                <option v-for="tour in toursDisponibles" :key="tour.id" :value="tour.id">
                                    Tour {{ tour.numero }}
                                </option>
                            </select>
                        </label>

                        <label class="flex flex-col gap-1 text-[11px] font-semibold text-gray-600">
                            Période
                            <select
                                v-model="filtreStat.periode"
                                class="px-3 py-2 text-xs rounded-xl border border-gray-300 bg-white text-gray-900 shadow-2xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none cursor-pointer"
                                @change="appliquerFiltresStatistiques"
                            >
                                <option value="toutes">Cycle entier</option>
                                <option value="personnalise">Période personnalisée</option>
                            </select>
                        </label>

                        <template v-if="filtreStat.periode === 'personnalise'">
                            <label class="flex flex-col gap-1 text-[11px] font-semibold text-gray-600">
                                Du
                                <input
                                    v-model="filtreStat.date_debut"
                                    type="date"
                                    class="px-3 py-2 text-xs rounded-xl border border-gray-300 bg-white text-gray-900 shadow-2xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                                >
                            </label>
                            <label class="flex flex-col gap-1 text-[11px] font-semibold text-gray-600">
                                Au
                                <input
                                    v-model="filtreStat.date_fin"
                                    type="date"
                                    class="px-3 py-2 text-xs rounded-xl border border-gray-300 bg-white text-gray-900 shadow-2xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                                >
                            </label>
                        </template>

                        <button
                            type="button"
                            class="px-4 py-2 text-xs font-bold rounded-xl bg-[#1B6B4A] hover:bg-[#155A3E] text-white shadow-sm transition-colors cursor-pointer"
                            @click="appliquerFiltresStatistiques"
                        >
                            Actualiser
                        </button>
                    </div>
                </div>

                <!-- Top Metric Cards -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div class="bg-white p-5 rounded-xl border border-gray-100 shadow-sm">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-medium text-gray-500">
                                {{ tourSelectionne === 'tous' ? 'Encaissé (tous les tours)' : 'Encaissé sur ce tour' }}
                            </p>
                            <svg class="w-4 h-4 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <p class="text-2xl font-bold text-gray-900 mt-2">
                            {{ formatMoney(displayCycle.encaisse) }} {{ deviseLabel }}
                        </p>
                        <div class="w-full bg-gray-200 h-1.5 rounded-full mt-3 overflow-hidden">
                            <div
                                class="bg-[#1B6B4A] h-1.5 rounded-full"
                                :style="{ width: getProgressPercentage() + '%' }"
                            ></div>
                        </div>
                        <p class="text-xs text-gray-500 mt-2">
                            sur {{ formatMoney(displayCycle.total_attendu) }} attendus ·
                            <template v-if="tourSelectionne === 'tous'">
                                {{ displayCycle.membres_payes }} cotisation(s) payée(s) sur {{ displayCycle.total_cotisations ?? displayCycle.total_membres }}
                            </template>
                            <template v-else>
                                {{ displayCycle.membres_payes }} membres sur {{ displayCycle.total_membres }}
                            </template>
                        </p>
                    </div>

                    <div class="bg-white p-5 rounded-xl border border-gray-100 shadow-sm">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-medium text-gray-500">Cotisations en retard</p>
                            <svg class="w-4 h-4 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <p class="text-2xl font-bold text-gray-900 mt-2">
                            {{ displayCycle.cotisations_en_retard || 0 }}
                        </p>
                        <div class="h-1.5 mt-3"></div>
                        <p class="text-xs text-gray-500 mt-2">
                            {{ formatMoney(displayCycle.montant_retard) }} {{ deviseLabel }} non réglés
                        </p>
                    </div>

                    <div class="bg-white p-5 rounded-xl border border-gray-100 shadow-sm">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-medium text-gray-500">Pénalités dues</p>
                            <svg class="w-4 h-4 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <p class="text-2xl font-bold text-gray-900 mt-2">
                            {{ formatMoney(displayCycle.montant_penalite) }} {{ deviseLabel }}
                        </p>
                        <div class="h-1.5 mt-3"></div>
                        <p class="text-xs text-gray-500 mt-2">
                            {{ displayCycle.penalites_dues || 0 }} pénalité(s) due(s)
                        </p>
                    </div>

                    <div class="bg-white p-5 rounded-xl border border-gray-100 shadow-sm">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-medium text-gray-500">Cagnotte prévue</p>
                            <svg class="w-4 h-4 text-[#1B6B4A]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                        </div>
                        <p class="text-2xl font-bold text-gray-900 mt-2">
                            {{ formatMoney(displayCycle.cagnotte) }} {{ deviseLabel }}
                        </p>
                        <div class="h-1.5 mt-3"></div>
                        <p class="text-xs text-gray-500 mt-2">
                            Moins {{ formatMoney(displayCycle.frais_gestion) }} de frais de gestion
                        </p>
                    </div>
                </div>

                <!-- Deux graphiques statistiques du cycle -->
                <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                    <div class="bg-white rounded-2xl border border-gray-100 p-6 shadow-sm space-y-4">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">Cotisations attendues / collectées par tour</h3>
                            <p class="text-xs text-gray-500 mt-1">
                                Attendu : échéance des tours · Collecté : paiements validés (hors caution).
                            </p>
                        </div>

                        <ChartBars
                            v-if="cotisationsParTour.length"
                            :items="cotisationsParTour"
                            :series="[
                                { key: 'value', label: `Attendu (${deviseLabel})`, color: '#F59E0B' },
                                { key: 'collecte', label: `Collecté (${deviseLabel})`, color: '#1B6B4A' },
                            ]"
                            :unit="deviseLabel"
                            aria-label="Cotisations attendues et collectées par tour"
                        />
                        <div v-else class="rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-10 text-center text-sm text-gray-500">
                            Aucun tour sur cette période.
                        </div>

                        <div class="flex flex-wrap gap-x-5 gap-y-1 text-[11px] text-gray-500 border-t border-gray-100 pt-3">
                            <span>Total attendu : <b class="text-gray-900">{{ formatMoney(totalAttenduStats) }} {{ deviseLabel }}</b></span>
                            <span>Total collecté : <b class="text-gray-900">{{ formatMoney(totalCollecteStats) }} {{ deviseLabel }}</b></span>
                            <span v-if="picCollecteStats.label">Pic : <b class="text-gray-900">{{ picCollecteStats.label }} ({{ formatMoney(picCollecteStats.collecte) }} {{ deviseLabel }} collectés)</b></span>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-gray-100 p-6 shadow-sm space-y-4">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">Répartition des paiements par mode</h3>
                            <p class="text-xs text-gray-500 mt-1">Encaissements non annulés du cycle observé.</p>
                        </div>

                        <ChartDonut
                            :items="modesPaiement"
                            :unit="deviseLabel"
                            center-label="Encaissé"
                            aria-label="Répartition des paiements par mode"
                            empty-message="Aucun paiement validé sur cette période."
                        />
                    </div>
                </div>

                <!-- Lower Section: Bénéficiaire card & Retards à relancer -->
                <div class="grid grid-cols-1 md:grid-cols-12 gap-6 items-start">
                    <div class="md:col-span-5 bg-[#1B6B4A] text-white p-6 rounded-2xl flex flex-col justify-between min-h-[220px]">
                        <div>
                            <p class="text-xs font-medium text-emerald-100 uppercase tracking-wider">
                                Bénéficiaire du tour {{ displayCycle.tour_actuel }}
                            </p>
                            <h2 class="text-2xl font-bold mt-2">
                                {{ displayCycle.beneficiaire?.nom || 'Non défini' }}
                            </h2>
                            <p class="text-sm text-emerald-100 mt-1">
                                Rang {{ displayCycle.beneficiaire?.rang ?? '-' }} · reçoit la cagnotte après clôture du tour
                            </p>
                        </div>

                        <p class="text-xs text-emerald-200 mt-6 leading-relaxed">
                            Distribution possible quand le tour est clôturé et que le bénéficiaire n'est pas bloqué.
                        </p>
                    </div>

                    <div class="md:col-span-7 bg-white p-6 rounded-2xl border border-gray-100 shadow-sm">
                        <h3 class="text-base font-bold text-gray-900 mb-4">Retards à relancer</h3>

                        <div v-if="displayCycle.retards && displayCycle.retards.length > 0" class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead>
                                    <tr class="text-gray-400 text-xs border-b border-gray-100">
                                        <th class="pb-3 font-normal">Membre</th>
                                        <th class="pb-3 font-normal">Téléphone</th>
                                        <th class="pb-3 font-normal">Reste dû</th>
                                        <th class="pb-3 font-normal">Pénalité</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-50">
                                    <tr
                                        v-for="(item, index) in displayCycle.retards"
                                        :key="index"
                                        class="text-gray-800"
                                    >
                                        <td class="py-3 font-semibold text-gray-900">{{ item.membre }}</td>
                                        <td class="py-3 text-gray-600">{{ item.telephone }}</td>
                                        <td class="py-3 font-medium">{{ formatMoney(item.reste_du) }} {{ deviseLabel }}</td>
                                        <td class="py-3">
                                            <span class="inline-block px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-600">
                                                {{ formatMoney(item.penalite) }} {{ deviseLabel }} due
                                            </span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-else class="py-8 text-center text-gray-400 text-sm">
                            Aucune cotisation en retard sur ce tour.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Accès au tableau de bord sans droit de voir les cycles -->
            <div v-else class="bg-white rounded-2xl border border-gray-100 shadow-sm p-12 text-center space-y-3">
                <h2 class="text-xl font-bold text-gray-900">Bienvenue sur votre espace</h2>
                <p class="text-sm text-gray-500 max-w-md mx-auto">
                    Vous n'avez pas la permission de consulter les cycles. Utilisez le menu pour accéder aux fonctionnalités qui vous sont autorisées.
                </p>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import ChartBars from '@/Components/ChartBars.vue'
import ChartDonut from '@/Components/ChartDonut.vue'

const props = defineProps({
    cycle: { type: Object, default: null },
    availableCycles: { type: Array, default: () => [] },
    selectedCycleId: [Number, String],
    canViewCycles: { type: Boolean, default: true },
    canViewCycleParams: { type: Boolean, default: false },
    toursDisponibles: { type: Array, default: () => [] },
    filtresStatistiques: { type: Object, default: () => ({}) },
    statistiquesCotisations: { type: Array, default: () => [] },
    statistiquesModesPaiement: { type: Array, default: () => [] },
})

const PALETTE_MODE = ['#1B6B4A', '#0EA5E9', '#F59E0B', '#8B5CF6', '#EF4444', '#64748B']

const filtreStat = ref({
    tour_id: props.filtresStatistiques.tour_id ?? null,
    periode: props.filtresStatistiques.periode ?? 'toutes',
    date_debut: props.filtresStatistiques.date_debut ?? '',
    date_fin: props.filtresStatistiques.date_fin ?? '',
})

watch(
    () => props.filtresStatistiques,
    (value) => {
        filtreStat.value = {
            tour_id: value?.tour_id ?? null,
            periode: value?.periode ?? 'toutes',
            date_debut: value?.date_debut ?? '',
            date_fin: value?.date_fin ?? '',
        }
    },
    { deep: true },
)

const tourSelectionne = computed({
    get: () => filtreStat.value.tour_id ?? 'tous',
    set: (value) => {
        filtreStat.value.tour_id = value === 'tous' ? null : Number(value)
    },
})

function parametresStatistiques() {
    const parametres = {
        cycle_id: props.selectedCycleId,
        periode_stat: filtreStat.value.periode,
    }

    if (filtreStat.value.tour_id) {
        parametres.tour_id = filtreStat.value.tour_id
    }

    if (filtreStat.value.periode === 'personnalise') {
        parametres.date_debut_stat = filtreStat.value.date_debut || undefined
        parametres.date_fin_stat = filtreStat.value.date_fin || undefined
    }

    return parametres
}

function appliquerFiltresStatistiques() {
    router.get('/dashboard', parametresStatistiques(), { preserveState: true, preserveScroll: true })
}

function onCycleChange(newCycleId) {
    filtreStat.value.tour_id = null
    router.get('/dashboard', {
        ...parametresStatistiques(),
        cycle_id: newCycleId,
    }, { preserveState: true, preserveScroll: true })
}

function asArray(value) {
    return Array.isArray(value) ? value : []
}

const hasCycle = computed(() => Boolean(props.cycle))

const displayCycle = computed(() => props.cycle ?? {
    id: null,
    libelle: '',
    tour_actuel: 0,
    total_tours: 0,
    date_echeance: null,
    statut: null,
    encaisse: 0,
    total_attendu: 0,
    membres_payes: 0,
    total_membres: 0,
    cotisations_en_retard: 0,
    montant_retard: 0,
    montant_penalite: 0,
    penalites_dues: 0,
    cagnotte: 0,
    frais_gestion: 0,
    beneficiaire: null,
    retards: [],
})

const deviseLabel = computed(() => props.cycle?.devise_symbole || 'FCFA')

const cotisationsParTour = computed(() =>
    asArray(props.statistiquesCotisations).map((item, index) => {
        const attendu = Number(item.attendu || 0)
        const collecte = Number(item.collecte || 0)
        return {
            key: item.tour_id ?? index,
            label: item.label || `Tour ${item.numero}`,
            value: attendu,
            collecte,
            tooltip: `Attendu : ${formatMoney(attendu)} ${deviseLabel.value} · Collecté : ${formatMoney(collecte)} ${deviseLabel.value}`,
        }
    }),
)

const modesPaiement = computed(() =>
    asArray(props.statistiquesModesPaiement).map((item, index) => ({
        label: item.mode || 'Non précisé',
        value: Number(item.total || 0),
        color: PALETTE_MODE[index % PALETTE_MODE.length],
        tooltip: `${Number(item.paiements || 0)} paiement(s)`,
    })),
)

const totalAttenduStats = computed(() =>
    asArray(props.statistiquesCotisations).reduce((sum, item) => sum + Number(item.attendu || 0), 0),
)

const totalCollecteStats = computed(() =>
    asArray(props.statistiquesCotisations).reduce((sum, item) => sum + Number(item.collecte || 0), 0),
)

const picCollecteStats = computed(() =>
    asArray(props.statistiquesCotisations).reduce(
        (best, item) => (Number(item.collecte || 0) > best.collecte
            ? { label: item.label || `Tour ${item.numero}`, collecte: Number(item.collecte || 0) }
            : best),
        { label: '', collecte: 0 },
    ),
)

function getProgressPercentage() {
    if (!props.cycle || !props.cycle.total_attendu || props.cycle.total_attendu === 0) return 0
    return Math.min(100, Math.round((props.cycle.encaisse / props.cycle.total_attendu) * 100))
}

function formatMoney(amount) {
    if (amount === undefined || amount === null) return '0'
    return amount.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ')
}

function formatDate(dateStr) {
    if (!dateStr) return ''
    const d = new Date(dateStr)
    if (isNaN(d.getTime())) return dateStr
    return d.toLocaleDateString('fr-FR', {
        day: 'numeric',
        month: 'short',
        year: 'numeric'
    })
}
</script>
