<template>
    <div class="min-h-screen bg-[#F5F5F0] flex flex-col justify-center py-12 px-4 sm:px-6 lg:px-8">
        <div class="sm:mx-auto sm:w-full sm:max-w-md text-center mb-8">
            <Link href="/" class="inline-flex items-center gap-2 text-2xl font-black text-[#1B6B4A]">
                <span>GestTontine</span>
            </Link>
            <h2 class="mt-4 text-3xl font-extrabold text-gray-900">
                Choisir un abonnement
            </h2>
            <p class="mt-2 text-sm text-gray-600">
                Étape 1 sur 4 · Sélectionnez votre formule pour obtenir votre clé d'accès
            </p>
        </div>

        <div class="max-w-5xl mx-auto w-full">
            <div class="bg-white py-8 px-6 shadow-xl rounded-2xl sm:px-10 border border-gray-200">
                <!-- Stepper header (4 étapes) -->
                <div class="flex items-center justify-between mb-8 pb-5 border-b border-gray-100 overflow-x-auto gap-2">
                    <div class="flex items-center gap-2.5 shrink-0">
                        <span class="w-8 h-8 rounded-full bg-[#1B6B4A] text-white flex items-center justify-center font-bold text-sm">1</span>
                        <span class="text-sm font-bold text-gray-900">Abonnement</span>
                    </div>
                    <div class="flex-1 min-w-[20px] h-0.5 bg-gray-200"></div>
                    <div class="flex items-center gap-2.5 opacity-40 shrink-0">
                        <span class="w-8 h-8 rounded-full bg-gray-200 text-gray-700 flex items-center justify-center font-bold text-sm">2</span>
                        <span class="text-sm font-medium text-gray-600">Association</span>
                    </div>
                    <div class="flex-1 min-w-[20px] h-0.5 bg-gray-200"></div>
                    <div class="flex items-center gap-2.5 opacity-40 shrink-0">
                        <span class="w-8 h-8 rounded-full bg-gray-200 text-gray-700 flex items-center justify-center font-bold text-sm">3</span>
                        <span class="text-sm font-medium text-gray-600">Administrateur</span>
                    </div>
                    <div class="flex-1 min-w-[20px] h-0.5 bg-gray-200"></div>
                    <div class="flex items-center gap-2.5 opacity-40 shrink-0">
                        <span class="w-8 h-8 rounded-full bg-gray-200 text-gray-700 flex items-center justify-center font-bold text-sm">4</span>
                        <span class="text-sm font-medium text-gray-600">Documents</span>
                    </div>
                </div>

                <!-- Bandeau "Déjà une clé ?" -->
                <div class="mb-8 p-4 rounded-xl bg-[#F5F5F0] border border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="text-sm text-gray-700">
                        <strong class="text-gray-900">Vous possédez déjà une clé d'accès ?</strong>
                        <span class="block text-xs text-gray-500 mt-0.5">Passez directement à l'étape de création de votre association.</span>
                    </div>
                    <Link
                        :href="'/creer-association?mode=cle'"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-[#1B6B4A] text-[#1B6B4A] hover:bg-[#1B6B4A] hover:text-white font-bold text-xs transition-colors shrink-0"
                    >
                        <span>J'ai déjà une clé</span>
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                        </svg>
                    </Link>
                </div>

                <!-- Grille des abonnements -->
                <div v-if="abonnements && abonnements.length" class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div
                        v-for="(pack, idx) in abonnements"
                        :key="pack.id"
                        :class="[
                            'rounded-2xl border p-6 flex flex-col justify-between transition-all hover:shadow-lg relative bg-[#F5F5F0]/50',
                            idx === 1 ? 'border-[#1B6B4A] ring-2 ring-[#1B6B4A]/15 bg-white' : 'border-gray-200 bg-white'
                        ]"
                    >
                        <span
                            v-if="idx === 1"
                            class="absolute -top-3 left-1/2 -translate-x-1/2 px-3 py-0.5 rounded-full bg-[#1B6B4A] text-white text-[11px] font-bold"
                        >
                            Recommandé
                        </span>

                        <div>
                            <div class="flex items-center justify-between mb-3">
                                <h3 class="text-lg font-extrabold text-gray-900">{{ pack.nom }}</h3>
                                <span class="px-2.5 py-0.5 rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold">
                                    {{ pack.duree_mois }} mois
                                </span>
                            </div>
                            <p class="text-xs text-gray-600 mb-5 min-h-[2.5rem]">{{ pack.description }}</p>

                            <div class="mb-5 pb-5 border-b border-gray-100">
                                <div class="flex items-baseline gap-1">
                                    <span class="text-3xl font-black text-[#1B6B4A]">{{ formatMontant(pack.montant) }}</span>
                                    <span class="text-xs font-semibold text-gray-500">FCFA</span>
                                </div>
                                <p class="text-[11px] text-gray-500 mt-1">Pour {{ pack.duree_mois }} mois d'accès</p>
                            </div>

                            <ul class="space-y-2.5 text-xs text-gray-700 mb-6">
                                <li class="flex items-center gap-2">
                                    <svg class="w-4 h-4 text-[#1B6B4A] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    <span>Frais de gestion : <strong>{{ formatMontant(pack.frais_gestion_cycle) }} FCFA</strong> / cycle</span>
                                </li>
                                <li class="flex items-center gap-2">
                                    <svg class="w-4 h-4 text-[#1B6B4A] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    <span>Clé d'accès envoyée par email</span>
                                </li>
                                <li class="flex items-center gap-2">
                                    <svg class="w-4 h-4 text-[#1B6B4A] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    <span>Cycles, cautions & paiements illimités</span>
                                </li>
                            </ul>
                        </div>

                        <button
                            type="button"
                            @click="openSubscribeModal(pack)"
                            class="w-full py-3 px-4 rounded-xl bg-[#1B6B4A] hover:bg-[#145238] text-white font-bold text-xs transition-colors shadow-sm cursor-pointer"
                        >
                            Choisir cet abonnement
                        </button>
                    </div>
                </div>
                <div v-else class="text-center text-gray-500 py-8 text-sm">
                    Aucun abonnement disponible pour le moment.
                </div>

                <div class="mt-8 pt-4 border-t border-gray-100 flex items-center justify-between">
                    <Link
                        :href="isSuperAdmin ? '/super-admin/associations' : '/'"
                        class="text-sm font-semibold text-gray-600 hover:text-gray-900"
                    >
                        {{ isSuperAdmin ? '← Retour aux associations' : "← Retour à l'accueil" }}
                    </Link>
                </div>
            </div>
        </div>

        <!-- Modal Souscription -->
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
            <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-6 sm:p-8 relative">
                <button
                    type="button"
                    @click="closeModal"
                    class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 cursor-pointer"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>

                <div class="mb-6">
                    <span class="inline-block px-2.5 py-0.5 rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold mb-2">Souscription</span>
                    <h3 class="text-xl font-extrabold text-gray-900">{{ selectedPack?.nom }}</h3>
                    <p class="text-sm text-gray-600 mt-1">
                        Montant à payer : <strong class="text-[#1B6B4A]">{{ formatMontant(selectedPack?.montant) }} FCFA</strong>
                        ({{ selectedPack?.duree_mois }} mois)
                    </p>
                </div>

                <div v-if="subscribeError" class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">
                    {{ subscribeError }}
                </div>

                <form @submit.prevent="submitSubscription" class="space-y-4">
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
                        <p class="text-[11px] text-gray-500 mt-1">Votre clé d'accès sera envoyée à cette adresse.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Téléphone *</label>
                        <input v-model="form.telephone" type="text" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" placeholder="+237 6XX XXX XXX" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Moyen de paiement *</label>
                        <select v-model="form.moyen_paiement_id" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]">
                            <option v-for="moyen in moyensPaiement" :key="moyen.id" :value="moyen.id">{{ moyen.nom_paiement }}</option>
                        </select>
                        <p class="text-[11px] text-gray-500 mt-1">Choisissez le moyen avec lequel vous allez payer votre abonnement.</p>
                    </div>

                    <div class="pt-2 flex items-center justify-end gap-3">
                        <button type="button" @click="closeModal" class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">
                            Annuler
                        </button>
                        <button type="submit" :disabled="submitting" class="px-5 py-2.5 rounded-lg bg-[#1B6B4A] hover:bg-[#145238] text-white text-sm font-bold disabled:opacity-50 cursor-pointer">
                            {{ submitting ? 'Redirection...' : 'Procéder au paiement' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'

const page = usePage()
const isSuperAdmin = computed(() => !!page.props.auth?.user?.is_super_admin)

const props = defineProps({
    abonnements: {
        type: Array,
        default: () => [],
    },
    moyensPaiement: {
        type: Array,
        default: () => [],
    },
})

const showModal = ref(false)
const selectedPack = ref(null)
const submitting = ref(false)
const subscribeError = ref('')

const form = ref({
    nom: '',
    prenom: '',
    email: '',
    telephone: '',
    moyen_paiement_id: null,
})

function initMoyenPaiement() {
    form.value.moyen_paiement_id = props.moyensPaiement?.[0]?.id ?? null
}
initMoyenPaiement()

function formatMontant(val) {
    return Number(val || 0).toLocaleString('fr-FR')
}

function openSubscribeModal(pack) {
    selectedPack.value = pack
    subscribeError.value = ''
    showModal.value = true
}

function closeModal() {
    showModal.value = false
    selectedPack.value = null
    subscribeError.value = ''
}

async function submitSubscription() {
    if (!selectedPack.value || submitting.value) return
    submitting.value = true
    subscribeError.value = ''

    try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        const response = await fetch('/abonnements/souscrire', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                abonnement_id: selectedPack.value.id,
                moyen_paiement_id: form.value.moyen_paiement_id,
                nom: form.value.nom,
                prenom: form.value.prenom,
                email: form.value.email,
                telephone: form.value.telephone,
            }),
        })

        const data = await response.json()
        if (!response.ok || !data.success) {
            subscribeError.value = data.message || 'Une erreur est survenue lors de la souscription.'
            return
        }

        if (data.main_en_main) {
            showModal.value = false
            window.location.href = `/abonnements/resultat/${data.reference}`
            return
        }
        if (data.payment_url) {
            window.location.href = data.payment_url
        } else {
            subscribeError.value = 'URL de paiement introuvable.'
        }
    } catch (err) {
        subscribeError.value = 'Erreur réseau lors de la connexion au service de paiement.'
    } finally {
        submitting.value = false
    }
}
</script>
