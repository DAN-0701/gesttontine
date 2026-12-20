<template>
    <AppLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Pénalités & Sanctions</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Suivi des pénalités financières et des sanctions non financières appliquées aux membres.
                    </p>
                </div>

                <button
                    v-if="peutAppliquer"
                    type="button"
                    @click="openApply()"
                    class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm transition-all"
                >
                    + Appliquer une pénalité
                </button>
            </div>

            <!-- Statistiques -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-2xs">
                    <p class="text-[10px] uppercase font-bold text-gray-400">Total</p>
                    <p class="text-xl font-black text-gray-900 mt-1">{{ stats.total }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-2xs">
                    <p class="text-[10px] uppercase font-bold text-gray-400">En attente</p>
                    <p class="text-xl font-black text-red-600 mt-1">{{ stats.due }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-2xs">
                    <p class="text-[10px] uppercase font-bold text-gray-400">Réglées</p>
                    <p class="text-xl font-black text-emerald-600 mt-1">{{ stats.payee }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-2xs">
                    <p class="text-[10px] uppercase font-bold text-gray-400">Montant en attente</p>
                    <p class="text-lg font-black text-gray-900 mt-1">
                        <template v-if="stats.montants_en_attente && stats.montants_en_attente.length">
                            <span v-for="(m, i) in stats.montants_en_attente" :key="i">
                                {{ i ? ' · ' : '' }}{{ formatMontant(m.total) }} {{ m.symbole }}
                            </span>
                        </template>
                        <template v-else>{{ formatMontant(0) }} {{ stats.devise_symbole || 'FCFA' }}</template>
                    </p>
                </div>
            </div>

            <!-- Filtres -->
            <div class="flex flex-col sm:flex-row gap-3 sm:items-center justify-between">
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="f in filtres"
                        :key="f.value"
                        type="button"
                        @click="setStatut(f.value)"
                        :class="[
                            'px-3 py-1.5 rounded-lg text-xs font-bold border transition-colors cursor-pointer',
                            filtreStatut === f.value
                                ? 'bg-[#1B6B4A] text-white border-[#1B6B4A]'
                                : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50'
                        ]"
                    >
                        {{ f.label }}
                    </button>
                </div>
                <input
                    v-model="recherche"
                    type="text"
                    placeholder="Rechercher un membre..."
                    class="w-full sm:w-64 px-3 py-2 border border-gray-200 rounded-lg text-xs"
                />
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Membre</th>
                                <th class="p-3.5">Règle appliquée</th>
                                <th class="p-3.5">Montant / Durée</th>
                                <th class="p-3.5">Application</th>
                                <th class="p-3.5">Échéance</th>
                                <th class="p-3.5">Statut</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="p in penalitesList" :key="p.id" class="hover:bg-gray-50/60">
                                <td class="p-3.5">
                                    <p class="font-bold text-gray-900">
                                        {{ p.membre ? `${p.membre.prenom} ${p.membre.nom}` : '—' }}
                                    </p>
                                    <p class="text-[10px] text-gray-400">
                                        {{ p.cycle?.libelle || '—' }}
                                        <span v-if="p.tour"> · Tour n° {{ p.tour.numero }}</span>
                                    </p>
                                </td>
                                <td class="p-3.5 max-w-xs">
                                    <p class="font-bold text-gray-900">
                                        {{ p.regle_penalite?.nom || 'Pénalité manuelle' }}
                                    </p>
                                    <p class="text-[10px] text-gray-500">
                                        {{ p.regle_penalite?.condition_parametre?.nom || '—' }}
                                        <span v-if="p.regle_penalite?.action_parametre"> → {{ p.regle_penalite.action_parametre.nom }}</span>
                                    </p>
                                    <p v-if="p.commentaire_application" class="text-[10px] text-gray-400 mt-0.5">
                                        {{ p.commentaire_application }}
                                    </p>
                                </td>
                                <td class="p-3.5 whitespace-nowrap">
                                    <span v-if="p.montant !== null" class="font-black text-red-600">
                                        {{ formatMontant(p.montant) }} {{ p.cycle?.devise_symbole || p.cycle?.devise?.symbole || 'FCFA' }}
                                    </span>
                                    <span v-else class="font-bold text-indigo-600">Sanction non financière</span>
                                </td>
                                <td class="p-3.5">
                                    <p>{{ formatDate(p.date_application) }}</p>
                                    <p class="text-[10px] text-gray-400">
                                        par {{ p.applique_par?.name || p.traite_par?.name || 'Système' }}
                                    </p>
                                </td>
                                <td class="p-3.5">{{ p.date_fin ? formatDate(p.date_fin) : '—' }}</td>
                                <td class="p-3.5">
                                    <span :class="['px-2 py-0.5 rounded-full text-[10px] font-bold', statutClass(p.statut)]">
                                        {{ statutLabel(p.statut) }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-right whitespace-nowrap space-x-2">
                                    <button
                                        type="button"
                                        @click="detailPenalite = p"
                                        class="px-2.5 py-1 rounded-lg border border-[#1B6B4A]/30 text-[#1B6B4A] hover:bg-emerald-50 text-xs font-bold"
                                    >
                                        Détail
                                    </button>
                                    <button
                                        v-if="peutAppliquer && p.montant !== null && p.statut !== 'payee' && p.statut !== 'annulee'"
                                        type="button"
                                        @click="payer(p)"
                                        class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer"
                                    >
                                        Régler
                                    </button>
                                    <button
                                        v-if="peutAnnuler && p.statut !== 'annulee'"
                                        type="button"
                                        @click="openCancel(p)"
                                        class="px-2.5 py-1 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 text-xs font-bold cursor-pointer"
                                    >
                                        Annuler
                                    </button>
                                    <span v-if="(!peutAppliquer && !peutAnnuler)" class="text-[10px] text-gray-400">—</span>
                                </td>
                            </tr>
                            <tr v-if="penalitesList.length === 0">
                                <td colspan="7" class="p-12 text-center text-gray-400">
                                    Aucune pénalité ne correspond aux critères.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="penalites.links"
                        :from="penalites.from"
                        :to="penalites.to"
                        :total="penalites.total"
                        :per-page="penalites.per_page"
                        @update:per-page="changePerPage"
                    />
                </div>
            </div>

            <div v-if="detailPenalite" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4" @click.self="detailPenalite = null">
                <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 space-y-4 max-h-[90vh] overflow-y-auto">
                    <div class="flex items-start justify-between gap-4 pb-3 border-b border-gray-100">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">Détail de la pénalité</h3>
                            <p class="text-xs text-gray-500 mt-1">
                                {{ detailPenalite.membre ? `${detailPenalite.membre.prenom} ${detailPenalite.membre.nom}` : 'Membre inconnu' }}
                                · {{ detailPenalite.regle_penalite?.nom || 'Pénalité manuelle' }}
                            </p>
                        </div>
                        <button type="button" @click="detailPenalite = null" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                    </div>
                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                        <div>
                            <dt class="text-gray-500">Condition</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ detailPenalite.regle_penalite?.condition_parametre?.nom || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Action de la règle</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ detailPenalite.regle_penalite?.action_parametre?.nom || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Cycle et tour</dt>
                            <dd class="font-semibold text-gray-900 mt-1">
                                {{ detailPenalite.cycle?.libelle || '—' }}
                                <span v-if="detailPenalite.tour"> · Tour n° {{ detailPenalite.tour.numero }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Montant</dt>
                            <dd class="font-semibold text-gray-900 mt-1">
                                {{ detailPenalite.montant === null ? 'Sanction non financière' : `${formatMontant(detailPenalite.montant)} ${detailPenalite.cycle?.devise_symbole || detailPenalite.cycle?.devise?.symbole || 'FCFA'}` }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Date d'application</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ formatDate(detailPenalite.date_application) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Date de fin</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ formatDate(detailPenalite.date_fin) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Date de règlement</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ formatDate(detailPenalite.date_paiement) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Statut</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ statutLabel(detailPenalite.statut) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Appliquée par</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ detailPenalite.applique_par?.name || 'Système' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Traitée par</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ detailPenalite.traite_par?.name || '—' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-gray-500">Commentaire</dt>
                            <dd class="font-semibold text-gray-900 mt-1 whitespace-pre-wrap">{{ detailPenalite.commentaire_application || 'Aucun commentaire.' }}</dd>
                        </div>
                        <div v-if="detailPenalite.motif_annulation" class="sm:col-span-2">
                            <dt class="text-gray-500">Motif d'annulation</dt>
                            <dd class="font-semibold text-gray-900 mt-1 whitespace-pre-wrap">{{ detailPenalite.motif_annulation }}</dd>
                        </div>
                    </dl>
                    <div class="flex justify-end pt-3 border-t border-gray-100">
                        <button type="button" @click="detailPenalite = null" class="px-4 py-2 rounded-lg bg-gray-100 text-gray-700 text-xs font-semibold hover:bg-gray-200">
                            Fermer
                        </button>
                    </div>
                </div>
            </div>

            <!-- MODAL APPLICATION -->
            <div v-if="showApply" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 space-y-4 max-h-[90vh] overflow-y-auto">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Appliquer une pénalité ou une sanction</h3>
                        <button @click="showApply = false" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                    </div>

                    <form @submit.prevent="submitApply" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Membre</label>
                            <select v-model="form.membre_id" required class="w-full px-3 py-2 border rounded-lg text-xs bg-white">
                                <option :value="null" disabled>Sélectionner un membre</option>
                                <option v-for="m in membres" :key="m.id" :value="m.id">
                                    {{ m.prenom }} {{ m.nom }} — {{ m.telephone }}
                                </option>
                            </select>
                            <p v-if="form.errors.membre_id" class="text-[11px] text-red-600 mt-1">{{ form.errors.membre_id }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Règle de pénalité</label>
                            <select v-model="form.regle_penalite_id" required class="w-full px-3 py-2 border rounded-lg text-xs bg-white">
                                <option :value="null" disabled>Sélectionner une règle</option>
                                <option v-for="r in regles" :key="r.id" :value="r.id">
                                    {{ r.nom }} ({{ r.condition_parametre?.nom }} → {{ r.action_parametre?.nom }})
                                </option>
                            </select>
                            <p v-if="form.errors.regle_penalite_id" class="text-[11px] text-red-600 mt-1">{{ form.errors.regle_penalite_id }}</p>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Cycle concerné (facultatif)</label>
                                <select v-model="form.cycle_id" @change="onCycleChange" class="w-full px-3 py-2 border rounded-lg text-xs bg-white">
                                    <option :value="null">Aucun cycle</option>
                                    <option v-for="cycle in cycles" :key="cycle.id" :value="cycle.id">
                                        {{ cycle.libelle }}
                                    </option>
                                </select>
                                <p v-if="form.errors.cycle_id" class="text-[11px] text-red-600 mt-1">{{ form.errors.cycle_id }}</p>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Tour concerné (facultatif)</label>
                                <select v-model="form.tour_id" :disabled="!form.cycle_id" class="w-full px-3 py-2 border rounded-lg text-xs bg-white disabled:bg-gray-100 disabled:text-gray-400">
                                    <option :value="null">Aucun tour</option>
                                    <option v-for="tour in toursDuCycle" :key="tour.id" :value="tour.id">
                                        Tour n° {{ tour.numero }}<template v-if="tour.date_prevue"> - {{ formatDate(tour.date_prevue) }}</template>
                                    </option>
                                </select>
                                <p class="text-[10px] text-gray-400 mt-1">Choisissez d'abord un cycle.</p>
                                <p v-if="form.errors.tour_id" class="text-[11px] text-red-600 mt-1">{{ form.errors.tour_id }}</p>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Cotisation concernée (facultatif)</label>
                            <select v-model="form.cotisation_id" class="w-full px-3 py-2 border rounded-lg text-xs bg-white">
                                <option :value="null">Aucune</option>
                                <option v-for="c in cotisationsFiltrees" :key="c.id" :value="c.id">
                                    {{ c.membre ? `${c.membre.prenom} ${c.membre.nom}` : 'Membre' }}
                                    — Tour {{ c.tour?.numero || c.tour_id }} — {{ formatMontant(c.montant_attendu) }} {{ c.tour?.cycle?.devise_symbole || c.tour?.cycle?.devise?.symbole || 'FCFA' }}
                                </option>
                            </select>
                            <p v-if="form.errors.cotisation_id" class="text-[11px] text-red-600 mt-1">{{ form.errors.cotisation_id }}</p>
                        </div>
<div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Date d'application</label>
                                <input v-model="form.date_application" type="date" class="w-full px-3 py-2 border rounded-lg text-xs" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Date de fin (facultatif)</label>
                                <input v-model="form.date_fin" type="date" class="w-full px-3 py-2 border rounded-lg text-xs" />
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">
                                Montant personnalisé (facultatif)
                            </label>
                            <input v-model.number="form.montant" type="number" min="0" step="0.01" placeholder="Laisser vide pour utiliser la valeur de la règle" class="w-full px-3 py-2 border rounded-lg text-xs" />
                            <p class="text-[10px] text-gray-400 mt-1">
                                Laissez vide pour une sanction non financière ou pour appliquer la valeur de la règle.
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Commentaire</label>
                            <textarea v-model="form.commentaire_application" rows="2" class="w-full px-3 py-2 border rounded-lg text-xs"></textarea>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                            <button type="button" @click="showApply = false" class="px-4 py-2 border rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                Annuler
                            </button>
                            <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-lg disabled:opacity-60">
                                Appliquer
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- MODAL ANNULATION -->
            <div v-if="showCancel" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-gray-200 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Annuler la pénalité</h3>
                        <button @click="showCancel = false" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                    </div>
                    <form @submit.prevent="submitCancel" class="space-y-4">
                        <p class="text-xs text-gray-600">
                            Pénalité de
                            <strong>{{ selectedPenalite?.membre ? `${selectedPenalite.membre.prenom} ${selectedPenalite.membre.nom}` : 'membre' }}</strong>.
                        </p>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Motif d'annulation</label>
                            <textarea v-model="cancelForm.motif_annulation" rows="3" required class="w-full px-3 py-2 border rounded-lg text-xs"></textarea>
                            <p v-if="cancelForm.errors.motif_annulation" class="text-[11px] text-red-600 mt-1">{{ cancelForm.errors.motif_annulation }}</p>
                        </div>
                        <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                            <button type="button" @click="showCancel = false" class="px-4 py-2 border rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                Retour
                            </button>
                            <button type="submit" :disabled="cancelForm.processing" class="px-5 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-lg disabled:opacity-60">
                                Confirmer l'annulation
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <ConfirmModal :show="confirmState.show" :title="confirmState.title" :message="confirmState.message" :confirm-text="confirmState.confirmText" :is-danger="confirmState.isDanger" @confirm="confirmAction" @cancel="confirmState.show = false" />
    </AppLayout>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'

const props = defineProps({
    penalites: { type: [Array, Object], default: () => [] },
    stats: { type: Object, default: () => ({ total: 0, due: 0, payee: 0, montant_en_attente: 0, devise_symbole: 'FCFA' }) },
    filters: { type: Object, default: () => ({}) },
    membres: { type: Array, default: () => [] },
    regles: { type: Array, default: () => [] },
    cotisations: { type: Array, default: () => [] },
    peutAppliquer: { type: Boolean, default: false },
    peutAnnuler: { type: Boolean, default: false },
})

const penalitesList = computed(() =>
    Array.isArray(props.penalites) ? props.penalites : (props.penalites?.data || [])
)

const confirmState = ref({ show:false,title:'',message:'',confirmText:'Confirmer',isDanger:false,action:null })
function askConfirm({title,message,confirmText='Confirmer',isDanger=false,action}){ confirmState.value={show:true,title,message,confirmText,isDanger,action} }
function confirmAction(){ const action=confirmState.value.action; confirmState.value.show=false; if(action) action() }

const filtres = [
    { value: 'tous', label: 'Toutes' },
    { value: 'due', label: 'En attente' },
    { value: 'payee', label: 'Réglées' },
    { value: 'annulee', label: 'Annulées' },
]

const filtreStatut = ref(props.filters?.statut || 'tous')
const recherche = ref(props.filters?.search || '')
const showApply = ref(false)
const showCancel = ref(false)
const selectedPenalite = ref(null)
const detailPenalite = ref(null)

let searchTimeout = null
watch(recherche, () => {
    clearTimeout(searchTimeout)
    searchTimeout = setTimeout(applyFilters, 250)
})

function applyFilters() {
    router.get('/penalites', {
        statut: filtreStatut.value,
        search: recherche.value,
    }, { preserveState: true, preserveScroll: true, replace: true })
}

function setStatut(value) {
    filtreStatut.value = value
    applyFilters()
}

function changePerPage(value) {
    router.get('/penalites', {
        statut: filtreStatut.value,
        search: recherche.value,
        per_page: Number(value) || 10,
    }, { preserveState: true, preserveScroll: true, replace: true })
}

const form = useForm({
    membre_id: null,
    regle_penalite_id: null,
    cotisation_id: null,
    montant: null,
    date_application: new Date().toISOString().slice(0, 10),
    date_fin: '',
    commentaire_application: '',
})

const cancelForm = useForm({
    motif_annulation: '',
})

function formatMontant(valeur) {
    if (valeur === null || valeur === undefined || valeur === '') return '0'
    return Number(valeur).toLocaleString('fr-FR')
}

function formatDate(valeur) {
    if (!valeur) return '—'
    const date = new Date(valeur)
    if (Number.isNaN(date.getTime())) return valeur
    return date.toLocaleDateString('fr-FR')
}

function statutLabel(statut) {
    return {
        due: 'En attente',
        payee: 'Réglée',
        annulee: 'Annulée',
        appliquee: 'Appliquée',
    }[statut] || statut
}

function statutClass(statut) {
    return {
        due: 'bg-red-100 text-red-800',
        payee: 'bg-emerald-100 text-emerald-800',
        annulee: 'bg-gray-100 text-gray-600',
        appliquee: 'bg-indigo-100 text-indigo-800',
    }[statut] || 'bg-gray-100 text-gray-600'
}

function openApply() {
    form.clearErrors()
    form.membre_id = null
    form.regle_penalite_id = null
    form.cotisation_id = null
    form.montant = null
    form.date_application = new Date().toISOString().slice(0, 10)
    form.date_fin = ''
    form.commentaire_application = ''
    showApply.value = true
}

function submitApply() {
    form.post('/penalites/appliquer', {
        preserveScroll: true,
        onSuccess: () => {
            showApply.value = false
        },
    })
}

function payer(penalite) {
    askConfirm({ title:'Confirmer le règlement', message:'Confirmer le règlement de cette pénalité ?', confirmText:'Confirmer', isDanger:false, action: () => router.post(`/penalites/${penalite.id}/payer`, {}, { preserveScroll: true }) })
}

function openCancel(penalite) {
    selectedPenalite.value = penalite
    cancelForm.clearErrors()
    cancelForm.motif_annulation = ''
    showCancel.value = true
}

function submitCancel() {
    cancelForm.post(`/penalites/${selectedPenalite.value.id}/annuler`, {
        preserveScroll: true,
        onSuccess: () => {
            showCancel.value = false
            selectedPenalite.value = null
        },
    })
}
</script>
