<template>
    <SuperAdminLayout title="Souscriptions d'abonnements">
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-extrabold text-gray-900">Souscriptions vendues</h1>
                    <p class="text-sm text-gray-500 mt-1">Suivez les souscriptions d'abonnement et bloquez/réactivez une souscription (et l'association liée) si nécessaire. La gestion des clés se fait dans le menu Clés d'accès.</p>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                <form @submit.prevent="rechercher" class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par souscripteur, email, référence, formule, clé ou association..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="statut" @change="rechercher" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="">Tous les statuts</option>
                        <option value="paye">Payée</option>
                        <option value="en_attente">En attente</option>
                        <option value="annule">Bloquée / Annulée</option>
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer">
                        Rechercher
                    </button>
                    <button v-if="search || statut" type="button" @click="reinitialiser" class="px-3 py-2 rounded-xl border border-gray-200 text-xs font-semibold text-gray-600 hover:bg-gray-50 cursor-pointer">
                        Effacer
                    </button>
                </form>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-[#F5F5F0] text-gray-600 uppercase text-xs font-bold">
                            <tr>
                                <th class="px-4 py-3 text-left">Souscripteur</th>
                                <th class="px-4 py-3 text-left">Formule</th>
                                <th class="px-4 py-3 text-left">Montant</th>
                                <th class="px-4 py-3 text-left">Référence</th>
                                <th class="px-4 py-3 text-left">Clé d'accès</th>
                                <th class="px-4 py-3 text-left">Statut</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="sub in souscriptionsList" :key="sub.id" class="hover:bg-gray-50">
                                <td class="px-4 py-3">
                                    <div class="font-bold text-gray-900">{{ sub.prenom }} {{ sub.nom }}</div>
                                    <div class="text-xs text-gray-500">{{ sub.email }}</div>
                                    <div v-if="sub.telephone" class="text-xs text-gray-400">{{ sub.telephone }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-semibold text-gray-800">{{ sub.abonnement?.nom || '-' }}</span>
                                    <div v-if="sub.abonnement" class="text-xs text-gray-500">{{ sub.abonnement.duree_mois }} mois</div>
                                </td>
                                <td class="px-4 py-3 font-bold text-[#1B6B4A]">
                                    {{ formatMontant(montantSouscription(sub)) }} FCFA
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-gray-600">
                                    {{ sub.reference_paiement }}
                                </td>
                                <td class="px-4 py-3">
                                    <div v-if="sub.cle_acces">
                                        <span class="font-mono font-bold text-xs bg-gray-100 px-2 py-1 rounded">
                                            {{ sub.cle_acces.cle }}
                                        </span>
                                        <div class="text-[11px] mt-1">
                                            <span
                                                :class="{
                                                    'text-emerald-700': sub.cle_acces.statut === 'utilise',
                                                    'text-blue-700': sub.cle_acces.statut === 'non_utilise',
                                                    'text-red-600': sub.cle_acces.statut === 'revoque',
                                                }"
                                                class="font-bold uppercase"
                                            >
                                                {{ sub.cle_acces.statut }}
                                            </span>
                                            <span v-if="sub.cle_acces.association" class="text-gray-500">
                                                — {{ sub.cle_acces.association.nom }}
                                            </span>
                                        </div>
                                    </div>
                                    <span v-else class="text-xs text-gray-400">Aucune</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        :class="{
                                            'bg-emerald-100 text-emerald-700': sub.statut === 'paye',
                                            'bg-amber-100 text-amber-700': sub.statut === 'en_attente',
                                            'bg-red-100 text-red-700': sub.statut === 'annule' || sub.statut === 'bloque',
                                        }"
                                        class="px-2.5 py-0.5 rounded-full text-xs font-bold uppercase"
                                    >
                                        {{ sub.statut === 'annule' ? 'bloquée' : sub.statut }}
                                    </span>
                                    <div v-if="sub.association" class="text-[10px] text-gray-400 mt-1">Assoc. : {{ sub.association.nom }} ({{ sub.association.statut }})</div>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="flex justify-end gap-2">
                                        <button
                                            v-if="sub.statut === 'en_attente' && sub.moyen_paiement?.code_paiement === 'MAIN_EN_MAIN'"
                                            type="button"
                                            @click="validerMainEnMain(sub)"
                                            class="px-2.5 py-1 rounded-lg bg-[#1B6B4A] text-white hover:bg-[#145238] text-xs font-bold cursor-pointer"
                                        >
                                            Valider l'encaissement
                                        </button>
                                        <button
                                            v-if="sub.statut !== 'annule'"
                                            type="button"
                                            @click="bloquerSouscription(sub)"
                                            class="px-2.5 py-1 rounded-lg bg-red-50 text-red-700 hover:bg-red-100 text-xs font-bold cursor-pointer"
                                        >
                                            Bloquer
                                        </button>
                                        <button
                                            v-else
                                            type="button"
                                            @click="reactiverSouscription(sub)"
                                            class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 text-xs font-bold cursor-pointer"
                                        >
                                            Réactiver
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="souscriptionsList.length === 0">
                                <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                                    Aucune souscription enregistrée pour le moment.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="souscriptions.links"
                        :from="souscriptions.from"
                        :to="souscriptions.to"
                        :total="souscriptions.total"
                        :per-page="souscriptions.per_page"
                        @update:per-page="changePerPage"
                    />
                </div>
            </div>
        </div>

        <ConfirmModal
            :show="confirmState.show"
            :title="confirmState.title"
            :message="confirmState.message"
            :confirm-text="confirmState.confirmText"
            :is-danger="confirmState.isDanger"
            @confirm="confirmAction"
            @cancel="confirmState.show = false"
        />
    </SuperAdminLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import { Search } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'
import Pagination from '@/Components/Pagination.vue'

const props = defineProps({
    souscriptions: {
        type: [Array, Object],
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({ search: '', statut: '' }),
    },
})

const search = ref(props.filters?.search || '')
const statut = ref(props.filters?.statut || '')

function rechercher() {
    router.get('/super-admin/souscriptions', {
        search: search.value || undefined,
        statut: statut.value || undefined,
        per_page: props.souscriptions?.per_page || 10,
    }, { preserveState: true, preserveScroll: true, replace: true })
}

function reinitialiser() {
    search.value = ''
    statut.value = ''
    rechercher()
}

const confirmState = ref({
    show: false,
    title: '',
    message: '',
    confirmText: 'Confirmer',
    isDanger: false,
    action: null,
})

const souscriptionsList = computed(() =>
    Array.isArray(props.souscriptions) ? props.souscriptions : (props.souscriptions?.data || [])
)

function changePerPage(value) {
    router.get('/super-admin/souscriptions', {
        search: search.value || undefined,
        statut: statut.value || undefined,
        per_page: Number(value) || 10,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

function formatMontant(val) {
    return Number(val || 0).toLocaleString('fr-FR')
}

// Une souscription en attente n'a pas encore de montant encaissé : on affiche
// alors le tarif de la formule choisie plutôt qu'un « 0 FCFA » trompeur.
function montantSouscription(sub) {
    const paye = Number(sub?.montant_paye || 0)
    if (paye > 0) return paye
    return Number(sub?.abonnement?.montant || 0)
}

function askConfirm({ title, message, confirmText = 'Confirmer', isDanger = false, action }) {
    confirmState.value = { show: true, title, message, confirmText, isDanger, action }
}
function confirmAction() {
    const action = confirmState.value.action
    confirmState.value.show = false
    if (action) action()
}

function bloquerSouscription(sub) {
    askConfirm({
        title: 'Bloquer la souscription',
        message: "Bloquer cette souscription ? L'association liée sera suspendue et ses utilisateurs/membres ne pourront plus se connecter.",
        confirmText: 'Bloquer',
        isDanger: true,
        action: () => router.post(`/super-admin/souscriptions/${sub.id}/bloquer`, {}, { preserveScroll: true }),
    })
}

function reactiverSouscription(sub) {
    askConfirm({
        title: 'Réactiver la souscription',
        message: "Réactiver cette souscription et l'association liée ?",
        confirmText: 'Réactiver',
        isDanger: false,
        action: () => router.post(`/super-admin/souscriptions/${sub.id}/reactiver`, {}, { preserveScroll: true }),
    })
}

function validerMainEnMain(sub) {
    askConfirm({
        title: "Valider l'encaissement",
        message: "Confirmer que le montant a été reçu en main propre ? Une clé d'accès sera générée et envoyée par email au souscripteur.",
        confirmText: 'Valider',
        isDanger: false,
        action: () => router.post(`/super-admin/souscriptions/${sub.id}/valider-main-en-main`, {}, { preserveScroll: true }),
    })
}
</script>
