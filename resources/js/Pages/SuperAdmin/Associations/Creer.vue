<template>
    <div class="min-h-screen bg-[#F5F5F0] flex flex-col justify-center py-12 sm:px-6 lg:px-8">
        <div class="sm:mx-auto sm:w-full sm:max-w-lg text-center mb-8">
            <Link href="/super-admin/associations" class="inline-flex items-center gap-2 text-2xl font-black text-[#1B6B4A]">
                <span>GestTontine</span>
            </Link>
            <h2 class="mt-4 text-3xl font-extrabold text-gray-900">
                Créer mon association
            </h2>
            <p class="mt-2 text-sm text-gray-600">
                Étape {{ step }} sur 4 · {{ stepLabels[step - 1] }}
            </p>
            <p class="mt-1 text-xs text-gray-500">
                Nouveau client entreprise : abonnement + association en une seule opération.
            </p>
        </div>

        <div class="sm:mx-auto sm:w-full" :class="step === 4 ? 'sm:max-w-2xl' : 'sm:max-w-xl'">
            <div class="bg-white py-8 px-6 shadow-xl rounded-2xl sm:px-10 border border-gray-200">
                <!-- Stepper header (identique au parcours public) -->
                <div class="flex items-center justify-between mb-8 pb-4 border-b border-gray-100 overflow-x-auto gap-2">
                    <template v-for="(label, index) in stepLabels" :key="label">
                        <button
                            type="button"
                            :disabled="index + 1 > step"
                            @click="step = index + 1"
                            class="flex items-center gap-2 shrink-0 cursor-pointer disabled:cursor-default"
                        >
                            <span
                                class="w-8 h-8 rounded-full flex items-center justify-center font-bold text-sm"
                                :class="index + 1 < step
                                    ? 'bg-emerald-100 text-emerald-700'
                                    : index + 1 === step
                                        ? 'bg-[#1B6B4A] text-white'
                                        : 'bg-gray-200 text-gray-700'"
                            >
                                {{ index + 1 < step ? '✓' : index + 1 }}
                            </span>
                            <span
                                class="text-xs sm:text-sm"
                                :class="index + 1 === step ? 'font-bold text-gray-900' : 'font-semibold text-gray-700'"
                            >
                                {{ label }}
                            </span>
                        </button>
                        <div
                            v-if="index < stepLabels.length - 1"
                            class="flex-1 min-w-[16px] h-0.5"
                            :class="index + 1 < step ? 'bg-[#1B6B4A]' : 'bg-gray-200'"
                        ></div>
                    </template>
                </div>

                <div v-if="form.errors.error" class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-sm text-red-700 font-medium">
                    {{ form.errors.error }}
                </div>

                <!-- Étape 1 : Abonnement & souscripteur -->
                <form v-if="step === 1" @submit.prevent="nextStep" class="space-y-6">
                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Formule d'abonnement <span class="text-red-500">*</span>
                        </label>
                        <select
                            v-model="form.abonnement_id"
                            required
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 bg-white text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                        >
                            <option value="" disabled>Sélectionner une formule</option>
                            <option v-for="pack in abonnements" :key="pack.id" :value="pack.id">
                                {{ pack.nom }} — {{ formatMontant(pack.montant) }} FCFA ({{ pack.duree_mois }} mois)
                            </option>
                        </select>
                        <p v-if="selectedAbonnement" class="mt-2 text-xs text-emerald-700 font-semibold">
                            {{ selectedAbonnement.nom }} · {{ formatMontant(selectedAbonnement.montant) }} FCFA pour {{ selectedAbonnement.duree_mois }} mois.
                        </p>
                        <p v-if="form.errors.abonnement_id" class="text-xs text-red-600 mt-1 font-semibold">{{ form.errors.abonnement_id }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Moyen de paiement <span class="text-red-500">*</span>
                        </label>
                        <select
                            v-model="form.moyen_paiement_id"
                            required
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 bg-white text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                        >
                            <option value="" disabled>Sélectionner un moyen de paiement</option>
                            <option v-for="moyen in moyensPaiement" :key="moyen.id" :value="moyen.id">
                                {{ moyen.nom_paiement }}{{ moyen.code_paiement === 'MAIN_EN_MAIN' ? ' (encaissement direct)' : '' }}
                            </option>
                        </select>
                        <p class="text-xs text-gray-500 mt-1">
                            Moyens proposés : paiement en ligne CinetPay et, pour le superadministrateur, les moyens généraux dont « main en main ».
                        </p>
                        <p v-if="estManuel" class="mt-2 rounded-xl bg-amber-50 border border-amber-200 p-3 text-xs text-amber-800">
                            Encaissement direct : la souscription sera validée immédiatement et l'association activée, sans redirection CinetPay.
                        </p>
                        <p v-if="form.errors.moyen_paiement_id" class="text-xs text-red-600 mt-1 font-semibold">{{ form.errors.moyen_paiement_id }}</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-bold text-gray-900 mb-1">Nom du souscripteur <span class="text-red-500">*</span></label>
                            <input v-model="form.souscripteur_nom" type="text" required placeholder="Ex: Dupont"
                                class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent" />
                            <p v-if="form.errors.souscripteur_nom" class="text-xs text-red-600 mt-1 font-semibold">{{ form.errors.souscripteur_nom }}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-gray-900 mb-1">Prénom</label>
                            <input v-model="form.souscripteur_prenom" type="text" placeholder="Ex: Jean"
                                class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-bold text-gray-900 mb-1">Email du souscripteur <span class="text-red-500">*</span></label>
                            <input v-model="form.souscripteur_email" type="email" required placeholder="contact@entreprise.ci"
                                class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent" />
                            <p v-if="form.errors.souscripteur_email" class="text-xs text-red-600 mt-1 font-semibold">{{ form.errors.souscripteur_email }}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-gray-900 mb-1">Téléphone</label>
                            <input v-model="form.souscripteur_telephone" type="text" placeholder="+225 00 00 00 00 00"
                                class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent" />
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                        <Link href="/super-admin/associations" class="text-sm font-semibold text-gray-600 hover:text-gray-900">
                            ← Retour aux associations
                        </Link>
                        <button type="submit"
                            class="px-6 py-3 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-sm shadow-md transition-all flex items-center gap-2 cursor-pointer">
                            <span>Continuer vers l'association</span>
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </button>
                    </div>
                </form>

                <!-- Étape 2 : Association -->
                <form v-else-if="step === 2" @submit.prevent="nextStep" class="space-y-6">
                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Nom de l'association ou tontine <span class="text-red-500">*</span>
                        </label>
                        <input v-model="form.association_nom" type="text" required placeholder="Ex: Mutuelle d'Épargne Solidarité"
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent" />
                        <p v-if="form.errors.association_nom" class="text-xs text-red-600 mt-1 font-semibold">{{ form.errors.association_nom }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">Adresse / Siège</label>
                        <input v-model="form.association_adresse" type="text" placeholder="Ex: Abidjan, Cocody Angré"
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent" />
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Moyen de paiement principal (facultatif)
                        </label>
                        <select
                            v-model="form.association_moyen_paiement"
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent bg-white"
                        >
                            <option value="">Sélectionner un moyen de paiement</option>
                            <option value="Mobile Money (Wave, Orange, MTN)">Mobile Money (Wave, Orange, MTN)</option>
                            <option value="Espèces">Espèces en main propre</option>
                            <option value="Virement bancaire">Virement bancaire</option>
                        </select>
                    </div>

                    <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                        <button type="button" @click="step--" class="text-sm font-semibold text-gray-600 hover:text-gray-900 cursor-pointer">
                            ← Retour à l'abonnement
                        </button>
                        <button type="submit"
                            class="px-6 py-3 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-sm shadow-md transition-all flex items-center gap-2 cursor-pointer">
                            <span>Continuer vers l'administrateur</span>
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </button>
                    </div>
                </form>

                <!-- Étape 3 : Administrateur -->
                <form v-else-if="step === 3" @submit.prevent="nextStep" class="space-y-5">
                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Nom et prénom de l'administrateur <span class="text-red-500">*</span>
                        </label>
                        <input v-model="form.admin_nom" type="text" required placeholder="Ex: Kouamé N'Guessan"
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent" />
                        <p v-if="form.errors.admin_nom" class="text-xs text-red-600 mt-1 font-semibold">{{ form.errors.admin_nom }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">
                            Adresse email professionnelle <span class="text-red-500">*</span>
                        </label>
                        <input v-model="form.admin_email" type="email" required placeholder="admin@association.ci"
                            class="w-full px-4 py-3 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent" />
                        <p v-if="form.errors.admin_email" class="text-xs text-red-600 mt-1 font-semibold">{{ form.errors.admin_email }}</p>
                    </div>

                    <p class="rounded-xl bg-emerald-50 border border-emerald-100 p-4 text-sm text-emerald-800">
                        Un mot de passe temporaire sécurisé sera envoyé par e-mail à l'administrateur. Il devra le changer à la première connexion.
                    </p>

                    <div>
                        <label class="block text-sm font-bold text-gray-900 mb-1">Rôle attribué</label>
                        <div class="w-full px-4 py-3 rounded-xl border border-[#1B6B4A]/30 bg-[#1B6B4A]/5">
                            <span class="text-sm font-bold text-[#1B6B4A] capitalize">{{ adminRole?.nom || 'Administrateur' }}</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                        <button type="button" @click="step--" class="text-sm font-semibold text-gray-600 hover:text-gray-900 cursor-pointer">
                            ← Retour à l'association
                        </button>
                        <button type="submit"
                            class="px-6 py-3 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-sm shadow-md transition-all flex items-center gap-2 cursor-pointer">
                            <span>Continuer vers les documents</span>
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </button>
                    </div>
                </form>

                <!-- Étape 4 : Documents + récapitulatif -->
                <form v-else @submit.prevent="submit" class="space-y-6">
                    <div class="mb-6 p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs leading-relaxed">
                        <strong>Note :</strong> Cette étape est facultative. Vous pouvez saisir la charte et l'organigramme en texte, joindre des PDF, ou valider directement la création.
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="p-4 rounded-xl border border-gray-200 bg-gray-50/50 space-y-3">
                            <h4 class="text-sm font-bold text-gray-900">Charte / Règlement intérieur</h4>
                            <input type="file" accept=".pdf" @change="handleFileChange($event, 'doc_charte')"
                                class="w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#1B6B4A]/10 file:text-[#1B6B4A] cursor-pointer" />
                            <textarea v-model="form.contenu" rows="3" placeholder="Règles de l'association..."
                                class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A]"></textarea>
                        </div>
                        <div class="p-4 rounded-xl border border-gray-200 bg-gray-50/50 space-y-3">
                            <h4 class="text-sm font-bold text-gray-900">Organigramme</h4>
                            <input type="file" accept=".pdf" @change="handleFileChange($event, 'doc_organigramme')"
                                class="w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#1B6B4A]/10 file:text-[#1B6B4A] cursor-pointer" />
                            <textarea v-model="form.contenu_organigramme" rows="3" placeholder="Président, Trésorier, Secrétaire..."
                                class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:ring-2 focus:ring-[#1B6B4A]"></textarea>
                        </div>
                    </div>

                    <div class="p-4 rounded-xl border border-[#1B6B4A]/20 bg-[#1B6B4A]/5 text-xs text-gray-700 space-y-2">
                        <h4 class="text-sm font-bold text-gray-900">Récapitulatif</h4>
                        <p><strong>Association :</strong> {{ form.association_nom || '-' }}</p>
                        <p><strong>Formule :</strong> {{ selectedAbonnement?.nom || '-' }} — {{ formatMontant(selectedAbonnement?.montant) }} FCFA</p>
                        <p><strong>Paiement :</strong> {{ selectedMoyen?.nom_paiement || '-' }}</p>
                        <p><strong>Administrateur :</strong> {{ form.admin_nom || '-' }} ({{ form.admin_email || '-' }})</p>
                    </div>

                    <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                        <button type="button" @click="step--" class="px-5 py-2.5 rounded-xl border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 font-semibold text-sm transition-all cursor-pointer">
                            ← Retour à l'administrateur
                        </button>
                        <button type="submit" :disabled="form.processing"
                            class="px-6 py-3 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-sm shadow-md transition-all disabled:opacity-50 flex items-center gap-2 cursor-pointer">
                            <span>{{ form.processing ? 'Création en cours...' : 'Créer l\'association' }}</span>
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                            </svg>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'

const props = defineProps({
    abonnements: {
        type: Array,
        default: () => [],
    },
    moyensPaiement: {
        type: Array,
        default: () => [],
    },
    adminRole: {
        type: Object,
        default: null,
    },
})

const stepLabels = ['Abonnement', 'Association', 'Administrateur', 'Documents']
const step = ref(1)

const form = useForm({
    abonnement_id: props.abonnements[0]?.id || '',
    moyen_paiement_id: props.moyensPaiement.find((m) => m.code_paiement === 'MAIN_EN_MAIN')?.id
        || props.moyensPaiement[0]?.id
        || '',
    souscripteur_nom: '',
    souscripteur_prenom: '',
    souscripteur_email: '',
    souscripteur_telephone: '',
    association_nom: '',
    association_adresse: '',
    association_moyen_paiement: '',
    admin_nom: '',
    admin_email: '',
    contenu: '',
    contenu_organigramme: '',
    doc_charte: null,
    doc_organigramme: null,
})

const selectedAbonnement = computed(() =>
    props.abonnements.find((pack) => pack.id === form.abonnement_id) || null
)

const selectedMoyen = computed(() =>
    props.moyensPaiement.find((moyen) => moyen.id === form.moyen_paiement_id) || null
)

const estManuel = computed(() => selectedMoyen.value?.type_paiement === 'manuel')

function nextStep() {
    step.value = Math.min(4, step.value + 1)
}

function handleFileChange(event, field) {
    form[field] = event.target.files[0] || null
}

function formatMontant(valeur) {
    return Number(valeur || 0).toLocaleString('fr-FR')
}

function submit() {
    form.post('/super-admin/associations/creer', {
        forceFormData: true,
        preserveScroll: true,
        onError: () => {
            const firstError = Object.keys(form.errors)[0]
            const stepByField = {
                abonnement_id: 1,
                moyen_paiement_id: 1,
                souscripteur_nom: 1,
                souscripteur_email: 1,
                association_nom: 2,
                admin_nom: 3,
                admin_email: 3,
                error: 4,
            }
            const targetStep = stepByField[firstError] || 1
            if (form.errors[firstError]) {
                step.value = targetStep
            }
        },
    })
}
</script>
