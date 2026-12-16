<template>
    <SuperAdminLayout title="Souscriptions d'abonnements">
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-extrabold text-gray-900">Souscriptions vendues</h1>
                    <p class="text-sm text-gray-500 mt-1">Suivez les paiements d'abonnement, les emails souscripteurs, enregistrez les souscriptions en entreprise et gérez les clés d'accès.</p>
                </div>
                <button
                    type="button"
                    @click="openModal"
                    class="px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145238] text-white text-sm font-bold shadow-sm transition-colors cursor-pointer"
                >
                    + Enregistrer une souscription
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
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
                                            'bg-red-100 text-red-700': sub.statut === 'annule',
                                        }"
                                        class="px-2.5 py-0.5 rounded-full text-xs font-bold uppercase"
                                    >
                                        {{ sub.statut }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                        <button
                                            v-if="sub.cle_acces"
                                            type="button"
                                            @click="renvoyerCle(sub)"
                                            class="px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-100 text-xs font-bold cursor-pointer"
                                        >
                                            Renvoyer
                                        </button>
                                        <button
                                            v-if="sub.statut === 'paye' && (!sub.cle_acces || sub.cle_acces.statut !== 'utilise')"
                                            type="button"
                                            @click="regenererCle(sub)"
                                            class="px-2.5 py-1 rounded-lg bg-amber-50 text-amber-700 hover:bg-amber-100 text-xs font-bold cursor-pointer"
                                        >
                                            Régénérer
                                        </button>
                                        <button
                                            v-if="sub.cle_acces && sub.cle_acces.statut !== 'revoque'"
                                            type="button"
                                            @click="revoquerCle(sub)"
                                            class="px-2.5 py-1 rounded-lg bg-red-50 text-red-700 hover:bg-red-100 text-xs font-bold cursor-pointer"
                                        >
                                            Révoquer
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

        <!-- Modal Enregistrement Souscription (en entreprise) -->
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
            <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-6 sm:p-8 relative">
                <button
                    type="button"
                    @click="showModal = false"
                    class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 cursor-pointer"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>

                <div class="mb-5">
                    <span class="inline-block px-2.5 py-0.5 rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold mb-2">Souscription en entreprise</span>
                    <h3 class="text-xl font-extrabold text-gray-900">Enregistrer une souscription</h3>
                    <p v-if="selectedPack" class="text-sm text-gray-600 mt-1">
                        Montant à encaisser : <strong class="text-[#1B6B4A]">{{ formatMontant(selectedPack.montant) }} FCFA</strong>
                        ({{ selectedPack.duree_mois }} mois)
                    </p>
                </div>

                <form @submit.prevent="submitSouscription" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Formule d'abonnement *</label>
                        <select
                            v-model="form.abonnement_id"
                            required
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]"
                        >
                            <option v-for="pack in abonnements" :key="pack.id" :value="pack.id">
                                {{ pack.nom }} — {{ formatMontant(pack.montant) }} FCFA ({{ pack.duree_mois }} mois)
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Nom *</label>
                            <input v-model="form.nom" type="text" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" placeholder="Ex: Dupont" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Prénom *</label>
                            <input v-model="form.prenom" type="text" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" placeholder="Ex: Jean" />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Email *</label>
                        <input v-model="form.email" type="email" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" placeholder="jean.dupont@email.com" />
                        <p class="text-[11px] text-gray-500 mt-1">La clé d'accès générée sera envoyée à cette adresse.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Téléphone *</label>
                        <input v-model="form.telephone" type="text" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" placeholder="+237 6XX XXX XXX" />
                    </div>

                    <div class="pt-2 flex items-center justify-end gap-3">
                        <button type="button" @click="showModal = false" class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">
                            Annuler
                        </button>
                        <button type="submit" :disabled="form.processing" class="px-5 py-2.5 rounded-lg bg-[#1B6B4A] hover:bg-[#145238] text-white text-sm font-bold disabled:opacity-50 cursor-pointer">
                            {{ form.processing ? 'Enregistrement...' : 'Valider et générer la clé' }}
                        </button>
                    </div>
                </form>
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
import { router, useForm } from '@inertiajs/vue3'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'
import Pagination from '@/Components/Pagination.vue'

const props = defineProps({
    souscriptions: {
        type: [Array, Object],
        default: () => [],
    },
    abonnements: {
        type: Array,
        default: () => [],
    },
})

const souscriptionsList = computed(() =>
    Array.isArray(props.souscriptions) ? props.souscriptions : (props.souscriptions?.data || [])
)

function changePerPage(value) {
    router.get('/super-admin/souscriptions', { per_page: Number(value) || 10 }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

const showModal = ref(false)
const confirmState = ref({ show: false, title: '', message: '', confirmText: 'Confirmer', isDanger: false, action: null })
const form = useForm({
    abonnement_id: '',
    nom: '',
    prenom: '',
    email: '',
    telephone: '',
})

const selectedPack = computed(() => {
    return (props.abonnements || []).find(p => p.id === form.abonnement_id) || null
})

function openModal() {
    form.reset()
    form.abonnement_id = props.abonnements?.[0]?.id || ''
    showModal.value = true
}

function submitSouscription() {
    form.post('/super-admin/souscriptions', {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false
            form.reset()
        },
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

function renvoyerCle(sub) {
    askConfirm({
        title: 'Renvoyer la clé',
        message: `Renvoyer une nouvelle clé d'accès à ${sub.email || 'ce souscripteur'} ? L'ancienne clé sera révoquée et la nouvelle sera envoyée par email.`,
        confirmText: 'Renvoyer la clé',
        isDanger: false,
        action: () => router.post(`/super-admin/souscriptions/${sub.id}/renvoyer-cle`, {}, { preserveScroll: true }),
    })
}

function regenererCle(sub) {
    askConfirm({
        title: 'Régénérer la clé',
        message: "Régénérer une nouvelle clé et révoquer l'ancienne ? La nouvelle clé sera envoyée par email au souscripteur.",
        confirmText: 'Régénérer',
        isDanger: true,
        action: () => router.post(`/super-admin/souscriptions/${sub.id}/regenerer-cle`, {}, { preserveScroll: true }),
    })
}

function revoquerCle(sub) {
    askConfirm({
        title: 'Révoquer la clé',
        message: "Voulez-vous vraiment révoquer cette clé d'accès ? Elle ne pourra plus être utilisée.",
        confirmText: 'Révoquer',
        isDanger: true,
        action: () => router.post(`/super-admin/souscriptions/${sub.id}/revoquer-cle`, {}, { preserveScroll: true }),
    })
}
</script>
