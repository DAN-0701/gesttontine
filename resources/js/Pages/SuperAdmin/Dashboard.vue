<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-8">
            <div>
                <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2.5">
                    <LayoutDashboard class="w-6 h-6 text-[#1B6B4A]" />
                    <span>Tableau de bord</span>
                </h1>
                <p class="text-xs text-gray-500 mt-1">Supervision globale de l'ensemble des associations, membres, cycles et paiements.</p>
            </div>

            <!-- Filtre de période des graphiques -->
            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-2xs flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4">
                <div>
                    <p class="text-sm font-bold text-gray-900">Période d'analyse</p>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Filtre appliqué aux graphiques ci-dessous ; les indicateurs ci-dessus restent calculés sur l'ensemble des données.
                    </p>
                    <p v-if="filtresStatistiques.libelle" class="text-[11px] text-gray-400 mt-1">
                        {{ filtresStatistiques.libelle }}
                    </p>
                </div>

                <div class="flex flex-wrap items-end gap-3">
                    <label class="flex flex-col gap-1 text-[11px] font-semibold text-gray-600">
                        Fréquence
                        <select
                            v-model="filtre.periode"
                            class="px-3 py-2 text-xs rounded-xl border border-gray-300 bg-white text-gray-900 shadow-2xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none cursor-pointer"
                            @change="appliquerFiltres"
                        >
                            <option value="mois">Mois</option>
                            <option value="trimestre">Trimestre</option>
                            <option value="annee">Année</option>
                            <option value="personnalise">Période personnalisée</option>
                        </select>
                    </label>

                    <label v-if="filtre.periode === 'mois'" class="flex flex-col gap-1 text-[11px] font-semibold text-gray-600">
                        Mois
                        <input
                            v-model="filtre.reference"
                            type="month"
                            class="px-3 py-2 text-xs rounded-xl border border-gray-300 bg-white text-gray-900 shadow-2xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                            @change="appliquerFiltres"
                        >
                    </label>

                    <template v-else-if="filtre.periode === 'trimestre'">
                        <label class="flex flex-col gap-1 text-[11px] font-semibold text-gray-600">
                            Année
                            <input
                                v-model.number="filtre.annee"
                                type="number"
                                min="2000"
                                max="2100"
                                class="w-28 px-3 py-2 text-xs rounded-xl border border-gray-300 bg-white text-gray-900 shadow-2xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                            >
                        </label>
                        <label class="flex flex-col gap-1 text-[11px] font-semibold text-gray-600">
                            Trimestre
                            <select
                                v-model.number="filtre.trimestre"
                                class="px-3 py-2 text-xs rounded-xl border border-gray-300 bg-white text-gray-900 shadow-2xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none cursor-pointer"
                                @change="appliquerFiltres"
                            >
                                <option :value="1">T1</option>
                                <option :value="2">T2</option>
                                <option :value="3">T3</option>
                                <option :value="4">T4</option>
                            </select>
                        </label>
                    </template>

                    <label v-else-if="filtre.periode === 'annee'" class="flex flex-col gap-1 text-[11px] font-semibold text-gray-600">
                        Année
                        <input
                            v-model.number="filtre.annee"
                            type="number"
                            min="2000"
                            max="2100"
                            class="w-28 px-3 py-2 text-xs rounded-xl border border-gray-300 bg-white text-gray-900 shadow-2xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                        >
                    </label>

                    <template v-else>
                        <label class="flex flex-col gap-1 text-[11px] font-semibold text-gray-600">
                            Du
                            <input
                                v-model="filtre.date_debut"
                                type="date"
                                class="px-3 py-2 text-xs rounded-xl border border-gray-300 bg-white text-gray-900 shadow-2xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                            >
                        </label>
                        <label class="flex flex-col gap-1 text-[11px] font-semibold text-gray-600">
                            Au
                            <input
                                v-model="filtre.date_fin"
                                type="date"
                                class="px-3 py-2 text-xs rounded-xl border border-gray-300 bg-white text-gray-900 shadow-2xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                            >
                        </label>
                    </template>

                    <button
                        type="button"
                        class="px-4 py-2 text-xs font-bold rounded-xl bg-[#1B6B4A] hover:bg-[#155A3E] text-white shadow-sm transition-colors cursor-pointer"
                        @click="appliquerFiltres"
                    >
                        Actualiser
                    </button>
                </div>
            </div>

            <!-- KPI Cards Grid -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold text-gray-500">Total Associations</p>
                        <p class="text-3xl font-black text-gray-900 mt-1">{{ stats.total_associations }}</p>
                        <p class="text-[11px] text-emerald-600 font-semibold mt-1">{{ stats.associations_actives }} en activité</p>
                    </div>
                    <div class="p-2.5 rounded-xl bg-[#1B6B4A]/10 text-[#1B6B4A]">
                        <Building2 class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold text-gray-500">Nbre souscription</p>
                        <p class="text-3xl font-black text-gray-900 mt-1">{{ stats.total_souscriptions }}</p>
                        <p class="text-[11px] text-gray-400 mt-1">Souscriptions payées</p>
                    </div>
                    <div class="p-2.5 rounded-xl bg-blue-50 text-blue-600">
                        <Receipt class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-gray-500">Revenus plateforme</p>
                        <p class="text-2xl font-black text-gray-900 mt-1">{{ formatMontant(stats.montant_total) }} FCFA</p>
                        <p class="text-[11px] text-gray-500 mt-1">Abonnements : <span class="font-semibold text-gray-700">{{ formatMontant(stats.montant_souscriptions) }} FCFA</span></p>
                        <p class="text-[11px] text-gray-500">Frais de cotisation : <span class="font-semibold text-gray-700">{{ formatMontant(stats.montant_frais_cotisation) }} FCFA</span></p>
                    </div>
                    <div class="p-2.5 rounded-xl bg-amber-50 text-amber-600">
                        <Wallet class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Quatre graphiques statistiques -->
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-base font-bold text-gray-900">Achats et revenus par formule</h2>
                            <p class="text-xs text-gray-500 mt-1">Souscriptions payées uniquement · montants en FCFA.</p>
                        </div>
                        <div class="p-2.5 rounded-xl bg-emerald-50 text-[#1B6B4A]">
                            <TrendingUp class="w-5 h-5" />
                        </div>
                    </div>

                    <ChartBars
                        v-if="revenusParFormule.length"
                        :items="revenusParFormule"
                        :series="[{ key: 'value', label: 'Revenus (FCFA)', color: '#1B6B4A' }]"
                        unit="FCFA"
                        aria-label="Revenus par formule d'abonnement"
                    />
                    <div v-else class="rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-10 text-center text-sm text-gray-500">
                        Aucun achat payé sur cette période.
                    </div>
                    <p v-if="revenusParFormule.length" class="text-[11px] text-gray-500 border-t border-gray-100 pt-3">
                        Total : <b class="text-gray-900">{{ formatMontant(totalRevenusFormules) }} FCFA</b>
                        · {{ totalAchatsFormules }} achat{{ totalAchatsFormules > 1 ? 's' : '' }}
                        · Pic : {{ formatMontant(picRevenusFormule.value) }} FCFA ({{ picRevenusFormule.label }})
                    </p>
                </div>

                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <div>
                        <h2 class="text-base font-bold text-gray-900">Évolution des revenus</h2>
                        <p class="text-xs text-gray-500 mt-1">Encaissements d'abonnements par jour ou par mois selon la période.</p>
                    </div>

                    <ChartLine
                        v-if="evolutionRevenus.length"
                        :items="evolutionRevenus"
                        color="#1B6B4A"
                        label="Revenus abonnements (FCFA)"
                        unit="FCFA"
                        aria-label="Évolution des revenus d'abonnements"
                    />
                    <div v-else class="rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-10 text-center text-sm text-gray-500">
                        Aucun revenu enregistré sur cette période.
                    </div>
                    <p v-if="evolutionRevenus.length" class="text-[11px] text-gray-500 border-t border-gray-100 pt-3">
                        Total : <b class="text-gray-900">{{ formatMontant(totalRevenusPeriode) }} FCFA</b>
                        · {{ totalAchatsPeriode }} achat{{ totalAchatsPeriode > 1 ? 's' : '' }}
                        · Pic : {{ formatMontant(picRevenusPeriode.value) }} FCFA le {{ picRevenusPeriode.tooltip || picRevenusPeriode.label }}
                    </p>
                    <p class="text-[11px] text-gray-400">
                        Chaque point correspond aux paiements payés de la tranche affichée ; survolez-le pour voir la date et le nombre d'achats.
                    </p>
                </div>

                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <div>
                        <h2 class="text-base font-bold text-gray-900">Évolution des inscriptions d'associations</h2>
                        <p class="text-xs text-gray-500 mt-1">Nombre d'associations créées sur la période, tous statuts confondus.</p>
                    </div>

                    <ChartLine
                        v-if="inscriptionsAssociations.length"
                        :items="inscriptionsAssociations"
                        color="#0EA5E9"
                        label="Nouvelles associations"
                        aria-label="Évolution des inscriptions d'associations"
                    />
                    <div v-else class="rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-10 text-center text-sm text-gray-500">
                        Aucune inscription sur cette période.
                    </div>
                    <p v-if="inscriptionsAssociations.length" class="text-[11px] text-gray-500 border-t border-gray-100 pt-3">
                        Total : <b class="text-gray-900">{{ totalInscriptions }} association{{ totalInscriptions > 1 ? 's' : '' }}</b>
                        · Pic : {{ picInscriptions.value }} le {{ picInscriptions.tooltip || picInscriptions.label }}
                    </p>
                </div>

                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <div>
                        <h2 class="text-base font-bold text-gray-900">Renouvellements / non-renouvellements</h2>
                        <p class="text-xs text-gray-500 mt-1">
                            Renouvellements : nouvelle fiche après renouvellement, montée ou changement de formule.
                            Non-renouvelés : échéance sans nouvelle fiche. Chaque changement reste visible dans l'historique de l'association.
                        </p>
                    </div>

                    <ChartDonut
                        :items="renouvellementItems"
                        center-label="Abonnements"
                        aria-label="Répartition des renouvellements d'abonnements"
                        empty-message="Aucun renouvellement ni échéance sur cette période."
                    />
                    <p class="text-[11px] text-gray-500">
                        {{ renouvellementsStats.renouvellements || 0 }} renouvelé{{ (renouvellementsStats.renouvellements || 0) > 1 ? 's' : '' }}
                        (dont {{ renouvellementsStats.montees || 0 }} montée{{ (renouvellementsStats.montees || 0) > 1 ? 's' : '' }})
                        · {{ renouvellementsStats.non_renouvellements || 0 }} non renouvelé{{ (renouvellementsStats.non_renouvellements || 0) > 1 ? 's' : '' }}
                        · Taux : <span class="font-bold text-gray-900">{{ formatTaux(renouvellementsStats.taux_renouvellement) }}</span>
                    </p>
                </div>
            </div>

            <!-- Associations Récentes -->
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                    <h2 class="text-base font-bold text-gray-900">Dernières Associations Enregistrées</h2>
                    <Link href="/super-admin/associations" class="text-xs text-[#1B6B4A] hover:underline font-bold">
                        Voir toutes les associations →
                    </Link>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3">Association</th>
                                <th class="p-3">Adresse</th>
                                <th class="p-3">Statut</th>
                                <th class="p-3">Membres</th>
                                <th class="p-3">Cycles</th>
                                <th class="p-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="a in recentAssociations" :key="a.id" class="hover:bg-gray-50">
                                <td class="p-3 font-bold text-gray-900">{{ a.nom }}</td>
                                <td class="p-3">{{ a.adresse || 'Non renseignée' }}</td>
                                <td class="p-3">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                        a.statut === 'en_activite' ? 'bg-emerald-100 text-emerald-800' :
                                        a.statut === 'suspendue' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800'
                                    ]">
                                        {{ a.statut }}
                                    </span>
                                </td>
                                <td class="p-3">{{ a.members_count }} membres</td>
                                <td class="p-3">{{ a.cycles_count }} cycles</td>
                                <td class="p-3 text-right">
                                    <Link :href="`/super-admin/associations?search=${a.nom}`" class="text-xs text-[#1B6B4A] hover:underline font-bold">
                                        Détails
                                    </Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Dernières opérations d'audit -->
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                    <h2 class="text-base font-bold text-gray-900">Dernières modifications du système</h2>
                    <Link href="/super-admin/audit-logs" class="text-xs text-[#1B6B4A] hover:underline font-bold">
                        Consulter tout l'historique →
                    </Link>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3">Date</th>
                                <th class="p-3">Association</th>
                                <th class="p-3">Utilisateur</th>
                                <th class="p-3">Action</th>
                                <th class="p-3">Adresse IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="log in recentLogs" :key="log.id" class="hover:bg-gray-50">
                                <td class="p-3 text-gray-500">{{ formatDateTimeFr(log.created_at) }}</td>
                                <td class="p-3 font-semibold">{{ log.association ? log.association.nom : 'Plateforme' }}</td>
                                <td class="p-3">{{ log.user ? log.user.name : 'Système' }}</td>
                                <td class="p-3 font-semibold text-gray-900">{{ actionLabel(log.action) }}</td>
                                <td class="p-3 text-gray-400 font-mono">{{ log.ip_address || '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { LayoutDashboard, Building2, Receipt, Wallet, TrendingUp } from 'lucide-vue-next'
import ChartBars from '@/Components/ChartBars.vue'
import ChartDonut from '@/Components/ChartDonut.vue'
import ChartLine from '@/Components/ChartLine.vue'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import { formatDateTimeFr } from '@/utils/date'
import { actionLabel } from '@/utils/labels'

const props = defineProps({
    stats: { type: Object, default: () => ({}) },
    statistiques: { type: Object, default: () => ({}) },
    filtresStatistiques: { type: Object, default: () => ({}) },
    recentAssociations: { type: Array, default: () => [] },
    recentLogs: { type: Array, default: () => [] },
})

const filtre = ref({ ...props.filtresStatistiques })

watch(
    () => props.filtresStatistiques,
    (value) => {
        filtre.value = { ...value }
    },
    { deep: true },
)

function appliquerFiltres() {
    router.get('/super-admin/dashboard', { ...filtre.value }, {
        preserveState: true,
        preserveScroll: true,
    })
}

function asArray(value) {
    return Array.isArray(value) ? value : []
}

const statistiques = computed(() => props.statistiques || {})

const revenusParFormule = computed(() =>
    asArray(statistiques.value.revenus_par_formule).map((item, index) => {
        const achats = Number(item.achats || 0)
        const revenus = Number(item.revenus || 0)
        return {
            key: item.abonnement_id ?? index,
            label: item.nom || 'Formule',
            value: revenus,
            caption: `${achats} achat${achats > 1 ? 's' : ''}`,
            tooltip: `${achats} achat${achats > 1 ? 's' : ''} · ${formatMontant(revenus)} FCFA`,
        }
    }),
)

const totalAchatsFormules = computed(() =>
    asArray(statistiques.value.revenus_par_formule).reduce((sum, item) => sum + Number(item.achats || 0), 0),
)

const totalRevenusFormules = computed(() =>
    revenusParFormule.value.reduce((sum, item) => sum + item.value, 0),
)

const picRevenusFormule = computed(() =>
    revenusParFormule.value.reduce(
        (best, item) => (item.value > best.value ? item : best),
        { label: '—', value: 0 },
    ),
)

const evolutionRevenus = computed(() =>
    asArray(statistiques.value.evolution_revenus).map((item, index) => {
        const achats = Number(item.achats || 0)
        return {
            key: item.tooltip ?? index,
            label: item.label,
            axisLabel: item.tooltip || item.label,
            value: Number(item.total || 0),
            tooltip: `${item.tooltip || ''} · ${achats} achat${achats > 1 ? 's' : ''}`.trim(),
        }
    }),
)

const totalRevenusPeriode = computed(() =>
    evolutionRevenus.value.reduce((sum, item) => sum + item.value, 0),
)

const totalAchatsPeriode = computed(() =>
    asArray(statistiques.value.evolution_revenus).reduce((sum, item) => sum + Number(item.achats || 0), 0),
)

const picRevenusPeriode = computed(() =>
    evolutionRevenus.value.reduce(
        (best, item) => (item.value > best.value ? item : best),
        { label: '—', tooltip: '', value: 0 },
    ),
)

const inscriptionsAssociations = computed(() =>
    asArray(statistiques.value.inscriptions_associations).map((item, index) => ({
        key: item.tooltip ?? index,
        label: item.label,
        axisLabel: item.tooltip || item.label,
        value: Number(item.total || 0),
        tooltip: item.tooltip,
    })),
)

const totalInscriptions = computed(() =>
    inscriptionsAssociations.value.reduce((sum, item) => sum + item.value, 0),
)

const picInscriptions = computed(() =>
    inscriptionsAssociations.value.reduce(
        (best, item) => (item.value > best.value ? item : best),
        { label: '—', tooltip: '', value: 0 },
    ),
)

const renouvellementsStats = computed(() => statistiques.value.renouvellements || {})

const renouvellementItems = computed(() => [
    {
        label: 'Renouvellements',
        value: Number(renouvellementsStats.value.renouvellements || 0),
        color: '#1B6B4A',
    },
    {
        label: 'Non renouvelés',
        value: Number(renouvellementsStats.value.non_renouvellements || 0),
        color: '#F59E0B',
    },
])

function formatMontant(v) {
    if (v === null || v === undefined || v === '') return '0'
    return Number(v).toLocaleString('fr-FR')
}

function formatTaux(v) {
    return `${Number(v || 0).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} %`
}
</script>
