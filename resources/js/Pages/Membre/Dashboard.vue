<template>
    <MemberLayout>
        <div class="max-w-6xl mx-auto space-y-8">
            <!-- Header avec sélecteur de cycle -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Bienvenue, {{ member.prenom }} {{ member.nom }}</h1>
                    <p class="text-xs text-gray-500 mt-1">Consultez l'état de vos tontines et réglez vos cotisations en toute sécurité.</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <div v-if="availableCycles && availableCycles.length > 0" class="flex items-center gap-2">
                        <label class="text-xs font-semibold text-gray-600">Cycle observé :</label>
                        <select
                            v-model="selectedId"
                            @change="onCycleSelect"
                            class="px-3 py-2 rounded-xl border border-gray-300 bg-white text-xs font-bold text-gray-800 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option v-for="c in availableCycles" :key="c.id" :value="c.id">
                                {{ c.libelle }} ({{ c.statut }})
                            </option>
                        </select>
                    </div>
                    <Link
                        v-if="activeCycle"
                        :href="`/membre/cycles/${activeCycle.id}`"
                        class="px-5 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm transition-all flex items-center gap-2"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        <span>Voir le tableau & Payer</span>
                    </Link>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs">
                    <p class="text-xs font-semibold text-gray-500">Total Cotisé</p>
                    <p class="text-2xl font-black text-gray-900 mt-1.5">{{ formatMontant(stats.total_cotise) }} {{ deviseStats }}</p>
                    <p class="text-[11px] text-emerald-600 font-semibold mt-1">Sur le cycle observé</p>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs">
                    <p class="text-xs font-semibold text-gray-500">Caution Disponible</p>
                    <p class="text-2xl font-black text-[#1B6B4A] mt-1.5">{{ formatMontant(stats.caution_disponible) }} {{ deviseStats }}</p>
                    <p class="text-[11px] text-gray-400 mt-1">Fonds de garantie sécurisé</p>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs">
                    <p class="text-xs font-semibold text-gray-500">Pénalités en attente</p>
                    <p :class="['text-2xl font-black mt-1.5', stats.penalites_en_attente > 0 ? 'text-red-600' : 'text-gray-900']">
                        {{ formatMontant(stats.penalites_en_attente) }} {{ deviseStats }}
                    </p>
                    <p class="text-[11px] text-gray-400 mt-1">{{ stats.penalites_en_attente > 0 ? 'À régulariser' : 'Aucune pénalité due' }}</p>
                </div>
            </div>

            <!-- Active Cycle Status Card -->
            <div v-if="activeCycle" class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-6">
                <div class="flex items-center justify-between pb-4 border-b border-gray-100">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-[#1B6B4A] bg-[#1B6B4A]/10 px-2 py-0.5 rounded-md">Cycle En Cours</span>
                        <h2 class="text-lg font-black text-gray-900 mt-1">{{ activeCycle.libelle }}</h2>
                    </div>
                    <span class="px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-xs font-bold border border-emerald-200">
                        Périodicité : {{ activeCycle.periodicite }}
                    </span>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <div class="p-4 rounded-xl bg-[#F5F5F0]">
                        <p class="text-[11px] text-gray-500 font-medium">Ma position dans le cycle</p>
                        <p class="text-xl font-black text-gray-900 mt-1">Rang n° {{ position || '-' }}</p>
                    </div>

                    <div class="p-4 rounded-xl bg-[#F5F5F0]">
                        <p class="text-[11px] text-gray-500 font-medium">Cotisation par tour</p>
                        <p class="text-xl font-black text-gray-900 mt-1">{{ formatMontant(activeCycle.montant_cotisation) }} {{ deviseActiveCycle }}</p>
                    </div>

                    <div class="p-4 rounded-xl bg-[#F5F5F0]">
                        <p class="text-[11px] text-gray-500 font-medium">Tour actuel</p>
                        <p class="text-xl font-black text-gray-900 mt-1">
                            Tour n° {{ prochainTour ? prochainTour.numero : '-' }}
                        </p>
                    </div>

                    <div class="p-4 rounded-xl bg-[#F5F5F0]">
                        <p class="text-[11px] text-gray-500 font-medium">Mon tour de bénéfice</p>
                        <p class="text-xl font-black text-[#1B6B4A] mt-1">
                            {{ monTour ? `Tour n° ${monTour.numero}` : 'Non assigné' }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-2">
                    <Link
                        :href="`/membre/cycles/${activeCycle.id}`"
                        class="px-5 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold transition-all"
                    >
                        Consulter le tableau du cycle
                    </Link>
                </div>
            </div>

            <!-- Si aucun cycle actif -->
            <div v-else class="bg-white rounded-2xl border border-gray-200 p-8 text-center text-gray-500 text-sm">
                Vous ne participez actuellement à aucun cycle de tontine actif.
            </div>

            <!-- Documents de l'Association (Charte & Organigramme) -->
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                <h3 class="text-base font-bold text-gray-900">Documents officiels de l'association</h3>
                <p class="text-xs text-gray-500">Téléchargez ou visualisez les textes régissant votre association.</p>

                <div class="grid md:grid-cols-2 gap-4 pt-2">
                    <!-- Charte -->
                    <div class="p-4 rounded-xl border border-gray-200 bg-[#F5F5F0] flex items-center justify-between">
                        <div>
                            <p class="text-xs font-bold text-gray-900">Charte de l'association</p>
                            <p class="text-[11px] text-gray-500 mt-0.5">Règles et statuts de la tontine</p>
                        </div>
                        <div v-if="charte && charte.doc_charte" class="flex items-center gap-2">
                            <a
                                :href="`/membre/documents/charte`"
                                target="_blank"
                                class="px-3 py-1.5 rounded-lg bg-white border border-gray-300 text-xs font-bold text-gray-800 hover:bg-gray-50"
                            >
                                Consulter
                            </a>
                            <a
                                :href="`/membre/documents/charte?download=1`"
                                class="px-3 py-1.5 rounded-lg bg-[#1B6B4A] text-xs font-bold text-white hover:bg-[#155A3E]"
                            >
                                Télécharger
                            </a>
                        </div>
                        <span v-else class="text-[11px] text-gray-400 italic">Non renseigné</span>
                    </div>

                    <!-- Organigramme -->
                    <div class="p-4 rounded-xl border border-gray-200 bg-[#F5F5F0] flex items-center justify-between">
                        <div>
                            <p class="text-xs font-bold text-gray-900">Organigramme</p>
                            <p class="text-[11px] text-gray-500 mt-0.5">Membres du bureau et responsables</p>
                        </div>
                        <div v-if="charte && charte.doc_organigramme" class="flex items-center gap-2">
                            <a
                                :href="`/membre/documents/organigramme`"
                                target="_blank"
                                class="px-3 py-1.5 rounded-lg bg-white border border-gray-300 text-xs font-bold text-gray-800 hover:bg-gray-50"
                            >
                                Consulter
                            </a>
                            <a
                                :href="`/membre/documents/organigramme?download=1`"
                                class="px-3 py-1.5 rounded-lg bg-[#1B6B4A] text-xs font-bold text-white hover:bg-[#155A3E]"
                            >
                                Télécharger
                            </a>
                        </div>
                        <span v-else class="text-[11px] text-gray-400 italic">Non renseigné</span>
                    </div>
                </div>

                <div v-if="charte && charte.contenu" class="mt-4 p-4 rounded-xl bg-gray-50 border border-gray-200 text-xs text-gray-700 leading-relaxed whitespace-pre-line">
                    <p class="font-bold text-gray-900 mb-1">Règlement intérieur :</p>
                    {{ charte.contenu }}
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
    activeCycle: Object,
    availableCycles: Array,
    selectedCycleId: Number,
    position: Number,
    monTour: Object,
    prochainTour: Object,
    charte: Object,
    stats: Object,
})

const deviseStats = computed(() => props.stats?.devise_symbole || 'FCFA')
const deviseActiveCycle = computed(() => props.activeCycle?.devise_symbole || deviseStats.value)

const selectedId = ref(props.selectedCycleId || props.activeCycle?.id || null)

function onCycleSelect() {
    if (selectedId.value) {
        router.get('/membre/dashboard', { cycle_id: selectedId.value }, { preserveState: false })
    }
}

function formatMontant(v) {
    if (!v) return '0'
    return Number(v).toLocaleString('fr-FR')
}
</script>
