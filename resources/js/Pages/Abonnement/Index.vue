<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Mon abonnement</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Gérez la formule de {{ association?.nom || 'votre association' }}, renouvelez ou changez d'offre.
                    </p>
                </div>
                <span
                    :class="[
                        'px-3 py-1.5 rounded-full text-xs font-bold',
                        estSuspendue ? 'bg-red-50 text-red-700' : (estExpire ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-[#1B6B4A]')
                    ]"
                >
                    {{ estSuspendue ? 'Accès suspendu' : (estExpire ? 'Abonnement expiré' : 'Abonnement actif') }}
                </span>
            </div>

            <!-- Alerte expiration -->
            <div
                v-if="estSuspendue || estExpire"
                class="bg-red-50 border border-red-200 rounded-2xl p-4 text-sm text-red-800"
            >
                <p class="font-bold">L'accès à votre association est suspendu.</p>
                <p class="mt-1 text-xs leading-relaxed">
                    Vos données sont conservées. Choisissez une formule ci-dessous puis validez le paiement pour rétablir
                    immédiatement l'accès (membres, cycles et paiements).
                </p>
            </div>
            <div
                v-else-if="joursRestants !== null && joursRestants <= 30"
                class="bg-amber-50 border border-amber-200 rounded-2xl p-4 text-sm text-amber-800"
            >
                <p class="font-bold">Votre abonnement expire dans {{ joursRestants }} jour(s).</p>
                <p class="mt-1 text-xs">Renouvelez dès maintenant pour éviter toute interruption de service.</p>
            </div>

            <!-- Abonnement en cours -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-5">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                    <h2 class="text-sm font-bold text-gray-900">Formule en cours</h2>
                    <button
                        v-if="courant && courant.abonnement && canRenew"
                        type="button"
                        :disabled="enCours"
                        @click="choisirFormule(courant.abonnement)"
                        class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#155A3E] disabled:opacity-60 text-white text-xs font-bold cursor-pointer shadow-xs"
                    >
                        Renouveler mon abonnement
                    </button>
                </div>

                <div v-if="courant" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <p class="text-[11px] font-bold text-gray-500 uppercase">Formule</p>
                        <p class="text-sm font-black text-[#1B6B4A]">{{ courant.abonnement?.nom || '-' }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ formatMontant(courant.abonnement?.montant) }}</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-bold text-gray-500 uppercase">Début</p>
                        <p class="text-sm font-semibold text-gray-800">{{ formatDateFr(courant.date_debut) }}</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-bold text-gray-500 uppercase">Échéance</p>
                        <p class="text-sm font-semibold text-gray-800">{{ formatDateFr(courant.date_fin) }}</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-bold text-gray-500 uppercase">Jours restants</p>
                        <p
                            :class="[
                                'text-sm font-black',
                                joursRestants !== null && joursRestants < 0 ? 'text-red-600' : 'text-gray-900'
                            ]"
                        >
                            {{ joursRestants === null ? '-' : (joursRestants < 0 ? 'Expiré' : joursRestants + ' jour(s)') }}
                        </p>
                    </div>
                </div>
                <p v-else class="text-sm text-gray-500">
                    Aucun abonnement enregistré pour le moment. Choisissez une formule ci-dessous.
                </p>
            </div>

            <!-- Formules disponibles -->
            <div>
                <h2 class="text-sm font-bold text-gray-900 mb-3">Formules disponibles</h2>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div
                        v-for="plan in abonnements"
                        :key="plan.id"
                        :class="[
                            'bg-white rounded-2xl border p-5 flex flex-col justify-between transition-shadow',
                            estFormuleCourante(plan) ? 'border-[#1B6B4A] ring-2 ring-[#1B6B4A]/20' : 'border-gray-200'
                        ]"
                    >
                        <div>
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="text-base font-black text-gray-900">{{ plan.nom }}</h3>
                                <span
                                    v-if="estFormuleCourante(plan)"
                                    class="px-2 py-0.5 rounded-full bg-[#1B6B4A] text-white text-[10px] font-bold"
                                >
                                    Actuelle
                                </span>
                            </div>
                            <p class="text-2xl font-black text-[#1B6B4A] mt-2">
                                {{ formatMontant(plan.montant) }}
                                <span class="text-xs font-semibold text-gray-400">/ {{ plan.duree_mois }} mois</span>
                            </p>
                            <p class="text-xs text-gray-500 mt-2 leading-relaxed">{{ plan.description }}</p>
                            <p class="text-[11px] text-gray-500 mt-3">
                                Frais de gestion par cycle :
                                <span class="font-bold text-gray-800">{{ formatMontant(plan.frais_gestion_cycle) }}</span>
                            </p>
                        </div>

                        <button
                            v-if="canRenew"
                            type="button"
                            :disabled="enCours"
                            @click="choisirFormule(plan)"
                            class="mt-5 w-full px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#155A3E] disabled:opacity-60 text-white text-xs font-bold cursor-pointer"
                        >
                            {{ libelleAction(plan) }}
                        </button>
                    </div>
                </div>

                <p v-if="!canRenew" class="mt-3 text-xs text-gray-500">
                    Vous pouvez consulter l'abonnement, mais vous n'avez pas la permission de renouveler ou de changer la formule.
                </p>
                <p v-if="errorMessage" class="mt-3 text-xs font-semibold text-red-600">{{ errorMessage }}</p>
            </div>

            <!-- Historique -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100">
                    <h2 class="text-sm font-bold text-gray-900">Historique des abonnements</h2>
                    <p class="text-[11px] text-gray-500 mt-0.5">Toutes les souscriptions, renouvellements et changements de formule.</p>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Formule</th>
                                <th class="p-3.5">Type de changement</th>
                                <th class="p-3.5">Période</th>
                                <th class="p-3.5">Statut</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="abo in historiqueList" :key="abo.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-bold text-gray-900">{{ abo.abonnement?.nom || '-' }}</td>
                                <td class="p-3.5 text-gray-600">{{ libelleType(abo.type_changement) }}</td>
                                <td class="p-3.5 text-gray-600">
                                    {{ formatDateFr(abo.date_debut) }} → {{ formatDateFr(abo.date_fin) }}
                                </td>
                                <td class="p-3.5">
                                    <span
                                        :class="[
                                            'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                            abo.statut === 'actif' ? 'bg-emerald-50 text-[#1B6B4A]' : 'bg-gray-100 text-gray-600'
                                        ]"
                                    >
                                        {{ abo.statut === 'actif' ? 'Actif' : (abo.statut === 'expire' ? 'Expiré / remplacé' : 'Suspendu') }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="historiqueList.length === 0" class="p-10 text-center text-sm text-gray-400">
                    Aucun historique d'abonnement pour le moment.
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="historique.links"
                        :from="historique.from"
                        :to="historique.to"
                        :total="historique.total"
                        :per-page="historique.per_page"
                        @update:per-page="changePerPage"
                    />
                </div>
            </div>

            <!-- Paiements & Justificatifs -->
            <div v-if="paiements && paiements.length > 0" class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100">
                    <h2 class="text-sm font-bold text-gray-900">Paiements & Justificatifs</h2>
                    <p class="text-[11px] text-gray-500 mt-0.5">Téléchargez ou imprimez vos reçus de renouvellement et de souscription.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Référence</th>
                                <th class="p-3.5">Formule</th>
                                <th class="p-3.5">Moyen de paiement</th>
                                <th class="p-3.5">Montant</th>
                                <th class="p-3.5">Date</th>
                                <th class="p-3.5 text-right">Justificatif</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="p in paiements" :key="p.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-mono text-[11px] font-bold text-gray-900">{{ p.reference_paiement }}</td>
                                <td class="p-3.5 font-bold text-gray-900">{{ p.abonnement?.nom || '-' }}</td>
                                <td class="p-3.5 text-gray-600">{{ p.moyen_paiement?.nom_paiement || 'En ligne' }}</td>
                                <td class="p-3.5 font-bold text-[#1B6B4A]">{{ formatMontant(p.montant_paye) }}</td>
                                <td class="p-3.5 text-gray-600">{{ formatDateFr(p.date_souscription || p.created_at) }}</td>
                                <td class="p-3.5 text-right">
                                    <a
                                        :href="`/mon-abonnement/justificatif/${p.id}`"
                                        target="_blank"
                                        class="inline-flex items-center gap-1 px-3 py-1 rounded-lg border border-[#1B6B4A] text-[#1B6B4A] hover:bg-[#1B6B4A] hover:text-white text-[11px] font-bold transition-colors"
                                    >
                                        Justificatif
                                    </a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <!-- Modal choix du moyen de paiement après sélection de l'abonnement -->
            <div
                v-if="showPaiementModal && planSelectionne"
                class="fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4"
                @click.self="!enCours && fermerPaiementModal()"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <div>
                            <h2 class="text-base font-bold text-gray-900">Finaliser le paiement</h2>
                            <p class="text-xs text-gray-500 mt-0.5">Choisissez votre moyen de paiement pour cette formule.</p>
                        </div>
                        <button
                            type="button"
                            :disabled="enCours"
                            @click="fermerPaiementModal"
                            class="text-gray-400 hover:text-gray-600 text-xl leading-none cursor-pointer"
                        >
                            &times;
                        </button>
                    </div>

                    <div class="rounded-xl bg-[#F5F5F0] p-4 space-y-1.5 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="text-gray-500 font-semibold">Formule sélectionnée</span>
                            <span class="font-black text-[#1B6B4A]">{{ planSelectionne.nom }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-gray-500 font-semibold">Durée</span>
                            <span class="font-semibold text-gray-800">{{ planSelectionne.duree_mois }} mois</span>
                        </div>
                        <div class="flex items-center justify-between border-t border-gray-200 pt-2 mt-2">
                            <span class="text-gray-700 font-bold">Montant à payer</span>
                            <span class="text-sm font-black text-gray-900">{{ formatMontant(planSelectionne.montant) }}</span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-800 mb-1.5">Moyen de paiement *</label>
                        <select
                            v-model="moyenPaiementId"
                            :disabled="enCours || moyensPaiement.length === 0"
                            class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option v-if="moyensPaiement.length === 0" :value="null">Aucun moyen de paiement disponible</option>
                            <option v-for="moyen in moyensPaiement" :key="moyen.id" :value="moyen.id">
                                {{ moyen.nom_paiement }}
                            </option>
                        </select>
                        <p class="text-[11px] text-gray-500 mt-1">Vous serez redirigé vers la page de paiement sécurisée.</p>
                    </div>

                    <p v-if="errorMessage" class="text-xs font-semibold text-red-600">{{ errorMessage }}</p>

                    <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                        <button
                            type="button"
                            :disabled="enCours"
                            @click="fermerPaiementModal"
                            class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="button"
                            :disabled="enCours || !moyenPaiementId"
                            @click="lancerSouscription(planSelectionne)"
                            class="px-5 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#155A3E] disabled:opacity-50 text-white text-xs font-bold cursor-pointer"
                        >
                            {{ enCours ? 'Redirection...' : 'Confirmer et payer' }}
                        </button>
                    </div>
                </div>
            </div>

            <ConfirmModal :show="confirmState.show" :title="confirmState.title" :message="confirmState.message" :confirm-text="confirmState.confirmText" :is-danger="confirmState.isDanger" @confirm="confirmAction" @cancel="confirmState.show = false" />
            <AlertModal :show="alertState.show" :title="alertState.title" :message="alertState.message" :is-danger="alertState.isDanger" @close="alertState.show = false" />
        </div>
    </AppLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import AlertModal from '@/Components/AlertModal.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'
import Pagination from '@/Components/Pagination.vue'
import { formatDateFr } from '@/utils/date'

const props = defineProps({
    association: { type: Object, default: () => ({}) },
    courant: { type: Object, default: null },
    joursRestants: { type: Number, default: null },
    historique: { type: [Array, Object], default: () => [] },
    paiements: { type: Array, default: () => [] },
    abonnements: { type: Array, default: () => [] },
    moyensPaiement: { type: Array, default: () => [] },
    canRenew: { type: Boolean, default: false },
})

const historiqueList = computed(() =>
    Array.isArray(props.historique) ? props.historique : (props.historique?.data || [])
)

function changePerPage(value) {
    router.get('/mon-abonnement', { per_page: Number(value) || 10 }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

const enCours = ref(false)
const confirmState = ref({ show:false,title:'',message:'',confirmText:'Confirmer',isDanger:false,action:null })
const alertState = ref({ show:false,title:'Information',message:'',isDanger:false })
function askConfirm({title,message,confirmText='Confirmer',isDanger=false,action}){ confirmState.value={show:true,title,message,confirmText,isDanger,action} }
function confirmAction(){ const action=confirmState.value.action; confirmState.value.show=false; if(action) action() }
function showAlert(message,{title='Information',isDanger=false}={}){ alertState.value={show:true,title,message,isDanger} }
const errorMessage = ref('')
const moyenPaiementId = ref(props.moyensPaiement?.[0]?.id ?? null)
const showPaiementModal = ref(false)
const planSelectionne = ref(null)

const estSuspendue = computed(() => props.association?.statut === 'suspendue')
const estExpire = computed(() => props.joursRestants !== null && props.joursRestants < 0)

function formatMontant(value) {
    if (value === null || value === undefined || value === '') return '-'
    return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(Number(value)) + ' FCFA'
}

function estFormuleCourante(plan) {
    return props.courant && Number(props.courant.abonnement_id) === Number(plan.id)
}

function libelleAction(plan) {
    if (!props.courant) return 'Souscrire à cette formule'
    if (estFormuleCourante(plan)) return 'Renouveler cette formule'
    const actuel = Number(props.courant.abonnement?.montant || 0)
    return Number(plan.montant) >= actuel ? 'Passer à cette formule' : 'Changer pour cette formule'
}

function libelleType(type) {
    return ({
        souscription: 'Souscription initiale',
        renouvellement: 'Renouvellement',
        montee: 'Montée en gamme',
        descente: 'Descente / changement',
    })[type] || 'Souscription'
}

function choisirFormule(plan) {
    errorMessage.value = ''
    planSelectionne.value = plan
    if (!moyenPaiementId.value && props.moyensPaiement?.length) {
        moyenPaiementId.value = props.moyensPaiement[0].id
    }
    showPaiementModal.value = true
}

function fermerPaiementModal() {
    showPaiementModal.value = false
    planSelectionne.value = null
}

async function lancerSouscription(plan) {
    enCours.value = true
    errorMessage.value = ''

    try {
        const response = await fetch('/mon-abonnement/souscrire', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({ abonnement_id: plan.id, moyen_paiement_id: moyenPaiementId.value }),
        })

        const data = await response.json().catch(() => ({}))

        if (!response.ok || !data.payment_url) {
            errorMessage.value = data.message || "Impossible de préparer le paiement de l'abonnement."
            return
        }

        window.location.href = data.payment_url
    } catch (e) {
        errorMessage.value = "Erreur réseau : impossible de contacter le service de paiement."
    } finally {
        enCours.value = false
    }
}
</script>
