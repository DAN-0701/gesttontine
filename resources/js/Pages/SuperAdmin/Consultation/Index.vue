<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2">
                    <ScrollText class="w-6 h-6 text-[#1B6B4A]" />
                    {{ titre }}
                </h1>
                <p class="text-xs text-gray-500 mt-1">{{ sousTitre }}</p>
            </div>

            <!-- Cautions / pénalités -->
            <template v-if="section === 'cautions-penalites'">
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                    <div v-for="(valeur, libelle) in donnees.totaux" :key="libelle" class="bg-white rounded-xl border border-gray-200 p-4">
                        <p class="text-[10px] font-bold uppercase text-gray-400">{{ libelle.replace(/_/g, ' ') }}</p>
                        <p class="text-lg font-black text-[#1B6B4A] mt-1">{{ valeur }}</p>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-2xs">
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Rechercher par association ou statut..."
                        class="w-full sm:w-80 px-3 py-2 rounded-xl border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                    />
                </div>

                <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-2xs space-y-4">
                    <h2 class="text-sm font-black text-gray-900">Cautions récentes ({{ filteredCautions.length }})</h2>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs text-gray-700">
                            <thead class="bg-[#F5F5F0] text-[10px] uppercase text-gray-500">
                                <tr><th class="p-2.5">Association</th><th class="p-2.5">Initial</th><th class="p-2.5">Restant</th><th class="p-2.5">Statut</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="c in filteredCautions" :key="c.id">
                                    <td class="p-2.5 font-semibold">{{ nomAssociation(c.association_id) }}</td>
                                    <td class="p-2.5">{{ c.montant_initial }}</td>
                                    <td class="p-2.5">{{ c.montant_restant }}</td>
                                    <td class="p-2.5">{{ c.statut }}</td>
                                </tr>
                                <tr v-if="!filteredCautions.length"><td colspan="4" class="p-4 text-center text-gray-400">Aucune caution enregistrée.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-2xs space-y-4">
                    <h2 class="text-sm font-black text-gray-900">Pénalités récentes ({{ filteredPenalites.length }})</h2>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs text-gray-700">
                            <thead class="bg-[#F5F5F0] text-[10px] uppercase text-gray-500">
                                <tr><th class="p-2.5">Association</th><th class="p-2.5">Montant</th><th class="p-2.5">Statut</th><th class="p-2.5">Date</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="p in filteredPenalites" :key="p.id">
                                    <td class="p-2.5 font-semibold">{{ nomAssociation(p.association_id) }}</td>
                                    <td class="p-2.5">{{ p.montant }}</td>
                                    <td class="p-2.5">{{ p.statut }}</td>
                                    <td class="p-2.5">{{ p.date_application }}</td>
                                </tr>
                                <tr v-if="!filteredPenalites.length"><td colspan="4" class="p-4 text-center text-gray-400">Aucune pénalité enregistrée.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>

            <!-- Historique des interventions -->
            <template v-else-if="section === 'historique-interventions'">
                <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-2xs space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <h2 class="text-sm font-black text-gray-900">Interventions tracées ({{ filteredInterventions.length }})</h2>
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher utilisateur, action ou association..."
                            class="w-full sm:w-80 px-3 py-1.5 rounded-xl border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A] focus:outline-none"
                        />
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs text-gray-700">
                            <thead class="bg-[#F5F5F0] text-[10px] uppercase text-gray-500">
                                <tr><th class="p-2.5">Date</th><th class="p-2.5">Utilisateur</th><th class="p-2.5">Action</th><th class="p-2.5">Association</th><th class="p-2.5">IP</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="l in filteredInterventions" :key="l.id">
                                    <td class="p-2.5 text-gray-500 whitespace-nowrap">{{ formatDateFr(l.created_at) }}</td>
                                    <td class="p-2.5 font-semibold">{{ l.user?.name || 'Système' }}</td>
                                    <td class="p-2.5">{{ l.action }}</td>
                                    <td class="p-2.5">{{ l.association?.nom || 'Plateforme' }}</td>
                                    <td class="p-2.5 text-gray-500">{{ l.ip_address || '—' }}</td>
                                </tr>
                                <tr v-if="!filteredInterventions.length"><td colspan="5" class="p-4 text-center text-gray-400">Aucune intervention enregistrée.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>

            <!-- Restrictions de sécurité -->
            <template v-else>
                <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-2xs space-y-3">
                    <h2 class="text-sm font-black text-gray-900">Règles appliquées</h2>
                    <ul class="list-disc pl-5 space-y-2 text-xs text-gray-700">
                        <li v-for="(regle, index) in donnees.regles" :key="index">{{ regle }}</li>
                    </ul>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-3 border-t border-gray-100">
                        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200">
                            <p class="text-[10px] font-bold uppercase text-gray-400">Profil</p>
                            <p class="text-xs font-bold text-gray-900 mt-1">{{ donnees.est_super_admin ? 'Super Administrateur' : 'Administrateur Plateforme' }}</p>
                        </div>
                        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200">
                            <p class="text-[10px] font-bold uppercase text-gray-400">Permissions globales</p>
                            <p class="text-xs font-bold text-gray-900 mt-1">{{ donnees.permissions_globales.length }}</p>
                        </div>
                        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200">
                            <p class="text-[10px] font-bold uppercase text-gray-400">Permissions verrouillées</p>
                            <p class="text-xs font-bold text-gray-900 mt-1">{{ donnees.permissions_verrouillees }}</p>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { ScrollText } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'

const props = defineProps({
    section: { type: String, required: true },
    titre: { type: String, required: true },
    sousTitre: { type: String, required: true },
    donnees: { type: Object, required: true },
})

const search = ref('')

function nomAssociation(id) {
    return props.donnees.associations?.find((a) => a.id === id)?.nom || 'Plateforme'
}

function formatDateFr(value) {
    if (!value) return '—'
    const d = new Date(value)
    if (Number.isNaN(d.getTime())) return String(value)
    const pad = (n) => String(n).padStart(2, '0')
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} à ${pad(d.getHours())}h${pad(d.getMinutes())}`
}

const filteredCautions = computed(() => {
    const q = search.value.trim().toLowerCase()
    const list = props.donnees.cautions || []
    if (!q) return list
    return list.filter((c) =>
        nomAssociation(c.association_id).toLowerCase().includes(q) ||
        (c.statut || '').toLowerCase().includes(q)
    )
})

const filteredPenalites = computed(() => {
    const q = search.value.trim().toLowerCase()
    const list = props.donnees.penalites || []
    if (!q) return list
    return list.filter((p) =>
        nomAssociation(p.association_id).toLowerCase().includes(q) ||
        (p.statut || '').toLowerCase().includes(q)
    )
})

const filteredInterventions = computed(() => {
    const q = search.value.trim().toLowerCase()
    const list = props.donnees.interventions || []
    if (!q) return list
    return list.filter((l) =>
        (l.user?.name || '').toLowerCase().includes(q) ||
        (l.action || '').toLowerCase().includes(q) ||
        (l.association?.nom || '').toLowerCase().includes(q)
    )
})
</script>
