<template>
    <AppLayout>
        <div class="max-w-3xl mx-auto space-y-6">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Demande d'accès à votre association</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Un Super Administrateur demande l'autorisation d'intervenir sur votre association.
                    </p>
                </div>
                <span :class="statutBadgeClass" class="px-3 py-1 rounded-full text-[11px] font-bold">
                    {{ statutLabel }}
                </span>
            </div>

            <!-- Information sur le demandeur -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="bg-[#F5F5F0] px-5 py-3 border-b border-gray-100">
                    <p class="text-[11px] font-bold text-gray-600 uppercase tracking-wide">Demandeur</p>
                </div>
                <div class="p-5 grid sm:grid-cols-2 gap-4 text-xs">
                    <div>
                        <p class="text-gray-500">Super Administrateur</p>
                        <p class="font-bold text-gray-900 mt-0.5">{{ demande.super_admin?.name || 'Super Administrateur' }}</p>
                        <p class="text-gray-500 mt-0.5">{{ demande.super_admin?.email }}</p>
                    </div>
                    <div>
                        <p class="text-gray-500">Association concernée</p>
                        <p class="font-bold text-gray-900 mt-0.5">{{ demande.association?.nom }}</p>
                    </div>
                    <div>
                        <p class="text-gray-500">Type d'assistance demandé</p>
                        <p class="font-bold text-[#1B6B4A] mt-0.5">{{ libelleType }}</p>
                    </div>
                    <div>
                        <p class="text-gray-500">Date de la demande</p>
                        <p class="font-bold text-gray-900 mt-0.5">{{ formatDate(demande.date_demande) }}</p>
                    </div>
                </div>
            </div>

            <!-- Motif -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-5 space-y-2">
                <p class="text-[11px] font-bold text-gray-600 uppercase tracking-wide">Motif communiqué</p>
                <p class="text-sm text-gray-800 leading-relaxed whitespace-pre-line">{{ demande.motif }}</p>
            </div>

            <!-- Explication des portées -->
            <div class="rounded-2xl bg-amber-50 border border-amber-200 p-5 text-xs text-amber-900 leading-relaxed space-y-2">
                <p class="font-bold uppercase tracking-wide text-[11px]">Ce que cela implique</p>
                <p v-if="demande.type_assistance === 'lecture_seule'">
                    <strong>Lecture seule :</strong> le Super Administrateur pourra uniquement consulter les membres,
                    utilisateurs, cycles, paiements, cotisations et paramètres. Toute création, modification ou
                    suppression lui sera interdite.
                </p>
                <p v-else>
                    <strong>Assistance complète :</strong> le Super Administrateur disposera temporairement des mêmes
                    droits qu'un administrateur de votre association.
                </p>
                <p>
                    En cas d'acceptation, une autorisation temporaire de <strong>{{ dureeHeures }} heure(s)</strong>
                    sera créée. Toutes ses actions seront journalisées et vous pourrez suivre l'historique.
                </p>
            </div>

            <!-- Actions -->
            <div v-if="demande.statut === 'en_attente'" class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-5 space-y-4">
                <div>
                    <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">
                        Commentaire facultatif
                    </label>
                    <textarea
                        v-model="commentaire"
                        rows="3"
                        maxlength="1000"
                        placeholder="Ajoutez un commentaire à votre décision (facultatif)..."
                        class="w-full px-3 py-2 rounded-xl border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    ></textarea>
                </div>

                <div class="flex flex-col sm:flex-row items-center justify-end gap-2">
                    <button
                        type="button"
                        :disabled="envoi"
                        @click="repondre('refuser')"
                        class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-bold disabled:opacity-50"
                    >
                        Refuser
                    </button>
                    <button
                        type="button"
                        :disabled="envoi"
                        @click="repondre('accepter')"
                        class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold disabled:opacity-50"
                    >
                        {{ envoi ? 'Traitement...' : 'Accepter la demande' }}
                    </button>
                </div>
            </div>

            <!-- Déjà traitée -->
            <div v-else class="rounded-2xl border border-gray-200 bg-white p-5 text-xs text-gray-600">
                <p>
                    Cette demande a déjà été traitée le <strong>{{ formatDate(demande.date_reponse) }}</strong>.
                    Statut : <strong>{{ statutLabel }}</strong>.
                </p>
                <p v-if="demande.commentaire_reponse" class="mt-2">
                    Commentaire : <em>{{ demande.commentaire_reponse }}</em>
                </p>
            </div>

            <div class="text-center">
                <a href="/administration/assistance" class="text-xs font-semibold text-[#1B6B4A] hover:underline">
                    Voir l'historique des demandes d'assistance
                </a>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

const props = defineProps({
    demande: Object,
    decision: String,
    dureeHeures: Number,
})

const commentaire = ref('')
const envoi = ref(false)

const libelleType = computed(() => {
    return props.demande.type_assistance === 'complete' ? 'Assistance complète' : 'Lecture seule'
})

const statutLabel = computed(() => {
    const labels = {
        en_attente: 'En attente',
        acceptee: 'Acceptée',
        refusee: 'Refusée',
        annulee: 'Annulée',
        expiree: 'Expirée',
    }
    return labels[props.demande.statut] || props.demande.statut
})

const statutBadgeClass = computed(() => {
    switch (props.demande.statut) {
        case 'acceptee':
            return 'bg-emerald-100 text-emerald-800'
        case 'refusee':
            return 'bg-red-100 text-red-800'
        case 'en_attente':
            return 'bg-amber-100 text-amber-800'
        default:
            return 'bg-gray-100 text-gray-700'
    }
})

function formatDate(value) {
    if (!value) return '—'
    try {
        return new Date(value).toLocaleString('fr-FR', {
            day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit',
        })
    } catch {
        return value
    }
}

function repondre(decision) {
    if (decision === 'refuser' && !confirm('Refuser cette demande d\'accès ? Aucun accès ne sera accordé.')) {
        return
    }

    envoi.value = true
    router.post(`/assistance/demandes/${props.demande.id}/repondre`, {
        decision,
        commentaire: commentaire.value.trim() || null,
    }, {
        onFinish: () => {
            envoi.value = false
        },
    })
}
</script>
