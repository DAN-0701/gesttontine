<template>
    <component :is="layoutComponent">
        <div class="max-w-4xl mx-auto space-y-6">
            <!-- En-tête -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2.5">
                        <UserCircle class="w-7 h-7 text-[#1B6B4A]" />
                        Mon profil
                    </h1>
                    <p class="text-sm text-gray-500 mt-1">
                        Consultez vos informations personnelles, modifiez votre profil ou mettez à jour votre mot de passe.
                    </p>
                </div>
            </div>

            <!-- Messages flash gérés par le layout commun -->

            <!-- Carte résumé utilisateur -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-xs p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-center gap-4">
                    <div class="w-14 h-14 rounded-2xl bg-[#1B6B4A] text-white flex items-center justify-center font-black text-lg shadow-xs shrink-0">
                        {{ initials }}
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-lg font-bold text-gray-900">{{ profil.name }}</h2>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-[#1B6B4A]/10 text-[#1B6B4A] capitalize">
                                {{ profil.role }}
                            </span>
                        </div>
                        <p class="text-sm text-gray-500 mt-0.5">{{ profil.email }}</p>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 mt-2 text-xs text-gray-500">
                            <span class="inline-flex items-center gap-1">
                                <Building2 class="w-3.5 h-3.5 text-gray-400" />
                                {{ profil.association_nom }}
                            </span>
                            <span class="inline-flex items-center gap-1 text-emerald-700 font-semibold">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                {{ profil.statut }}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="text-xs text-gray-500 space-y-1 sm:text-right border-t sm:border-t-0 pt-3 sm:pt-0 border-gray-100">
                    <p v-if="isMemberProfile && profil.membre_depuis">
                        Membre depuis <span class="font-semibold text-gray-700">{{ profil.membre_depuis }}</span>
                    </p>
                    <p v-if="profil.created_at">
                        Compte créé le <span class="font-semibold text-gray-700">{{ profil.created_at }}</span>
                    </p>
                    <p v-if="profil.last_login_at">
                        Dernière connexion : <span class="font-semibold text-gray-700">{{ profil.last_login_at }}</span>
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Carte 1 : Informations personnelles -->
                <div class="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50/60">
                        <div class="flex items-center gap-2">
                            <User class="w-4 h-4 text-[#1B6B4A]" />
                            <h3 class="text-sm font-bold text-gray-900">Informations personnelles</h3>
                        </div>
                        <button
                            v-if="!isEditingInfo"
                            type="button"
                            @click="startEditInfo"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-bold transition-colors cursor-pointer"
                        >
                            <Pencil class="w-3.5 h-3.5" />
                            Modifier
                        </button>
                    </div>

                    <div class="p-6">
                        <!-- Mode lecture -->
                        <div v-if="!isEditingInfo" class="space-y-4 text-sm">
                            <div>
                                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Nom complet</p>
                                <p class="font-semibold text-gray-900 mt-1">{{ profil.name }}</p>
                            </div>
                            <div>
                                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Adresse email</p>
                                <p class="font-semibold text-gray-900 mt-1">{{ profil.email }}</p>
                            </div>
                            <div v-if="isMemberProfile" class="grid grid-cols-2 gap-4">
                                <div>
                                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Téléphone</p>
                                    <p class="font-semibold text-gray-900 mt-1">{{ profil.telephone || '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Pays de résidence</p>
                                    <p class="font-semibold text-gray-900 mt-1">{{ paysResidenceLibelle }}</p>
                                </div>
                                <div class="col-span-2">
                                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Adresse</p>
                                    <p class="font-semibold text-gray-900 mt-1">{{ profil.adresse || '—' }}</p>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-4 pt-2 border-t border-gray-100">
                                <div>
                                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Rôle</p>
                                    <p class="font-semibold text-gray-800 mt-1 capitalize">{{ profil.role }}</p>
                                </div>
                                <div>
                                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Statut</p>
                                    <p class="font-semibold text-emerald-700 mt-1">{{ profil.statut }}</p>
                                </div>
                            </div>

                            <div class="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden">
                                <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50/60">
                                    <div>
                                        <h3 class="text-sm font-bold text-gray-900">Double authentification par e-mail</h3>
                                        <p class="text-xs text-gray-500 mt-1">Confirmez les nouvelles connexions par une demande Oui/Non envoyée par e-mail.</p>
                                    </div>
                                    <span
                                        :class="[
                                            'px-2.5 py-1 rounded-full text-[10px] font-bold',
                                            mfaEnabled ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600'
                                        ]"
                                    >
                                        {{ mfaEnabled ? 'Activée' : 'Désactivée' }}
                                    </span>
                                </div>
                                <div class="p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                                    <p class="text-xs text-gray-600">
                                        {{ mfaMandatory
                                            ? 'Cette protection est obligatoire pour les comptes administrateurs et ne peut pas être désactivée.'
                                            : 'Vous pouvez choisir de confirmer ou non chaque nouvelle connexion depuis votre e-mail.' }}
                                    </p>
                                    <button
                                        v-if="!mfaMandatory"
                                        type="button"
                                        @click="toggleMfa"
                                        :disabled="mfaForm.processing"
                                        :class="[
                                            'px-4 py-2 rounded-lg text-xs font-bold disabled:opacity-50',
                                            mfaEnabled ? 'border border-amber-200 bg-amber-50 text-amber-800' : 'bg-[#1B6B4A] text-white'
                                        ]"
                                    >
                                        {{ mfaForm.processing ? 'Mise à jour...' : (mfaEnabled ? 'Désactiver' : 'Activer') }}
                                    </button>
                                </div>
                                <p v-if="mfaForm.errors.enabled" class="px-6 pb-4 text-xs text-red-600">{{ mfaForm.errors.enabled }}</p>
                            </div>
                        </div>

                        <!-- Mode édition -->
                        <form v-else @submit.prevent="submitInfo" class="space-y-4">
                            <template v-if="isMemberProfile">
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1.5">Nom *</label>
                                        <input
                                            v-model="infoForm.nom"
                                            type="text"
                                            required
                                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-[#1B6B4A] focus:outline-none"
                                        />
                                        <p v-if="infoForm.errors.nom" class="text-xs text-red-600 mt-1">{{ infoForm.errors.nom }}</p>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1.5">Prénom *</label>
                                        <input
                                            v-model="infoForm.prenom"
                                            type="text"
                                            required
                                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-[#1B6B4A] focus:outline-none"
                                        />
                                        <p v-if="infoForm.errors.prenom" class="text-xs text-red-600 mt-1">{{ infoForm.errors.prenom }}</p>
                                    </div>
                                </div>

                                <CountrySelect
                                    v-model="infoForm.pays_residence"
                                    label="Pays de résidence"
                                    :error="infoForm.errors.pays_residence"
                                    hint="Indépendant du pays du numéro de téléphone."
                                />

                                <InternationalPhoneInput
                                    v-model="infoForm.telephone"
                                    :default-country="infoForm.pays_residence"
                                    label="Téléphone"
                                    :error="infoForm.errors.telephone"
                                    required
                                    hint="Ancien numéro local conservé tant qu'il n'est pas modifié."
                                />

                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1.5">Adresse</label>
                                    <input
                                        v-model="infoForm.adresse"
                                        type="text"
                                        class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-[#1B6B4A] focus:outline-none"
                                    />
                                    <p v-if="infoForm.errors.adresse" class="text-xs text-red-600 mt-1">{{ infoForm.errors.adresse }}</p>
                                </div>
                            </template>

                            <template v-else>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1.5">Nom complet *</label>
                                    <input
                                        v-model="infoForm.name"
                                        type="text"
                                        required
                                        class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-[#1B6B4A] focus:outline-none"
                                    />
                                    <p v-if="infoForm.errors.name" class="text-xs text-red-600 mt-1">{{ infoForm.errors.name }}</p>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1.5">Adresse email *</label>
                                    <input
                                        v-model="infoForm.email"
                                        type="email"
                                        required
                                        class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-[#1B6B4A] focus:outline-none"
                                    />
                                    <p v-if="infoForm.errors.email" class="text-xs text-red-600 mt-1">{{ infoForm.errors.email }}</p>
                                </div>
                            </template>

                            <div class="flex items-center gap-2.5 pt-2">
                                <button
                                    type="submit"
                                    :disabled="infoForm.processing"
                                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-bold transition-colors disabled:opacity-50 cursor-pointer"
                                >
                                    <Save class="w-3.5 h-3.5" />
                                    {{ infoForm.processing ? 'Enregistrement...' : 'Enregistrer' }}
                                </button>
                                <button
                                    type="button"
                                    @click="cancelEditInfo"
                                    class="px-4 py-2.5 rounded-xl border border-gray-300 hover:bg-gray-50 text-gray-700 text-xs font-semibold transition-colors cursor-pointer"
                                >
                                    Annuler
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Carte 2 : Changement de mot de passe -->
                <div
                    id="password-section"
                    ref="passwordSectionRef"
                    :class="[
                        'bg-white rounded-2xl border shadow-xs overflow-hidden transition-all',
                        highlightPassword ? 'border-[#1B6B4A] ring-2 ring-[#1B6B4A]/20' : 'border-gray-200'
                    ]"
                >
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-2 bg-gray-50/60">
                        <KeyRound class="w-4 h-4 text-[#1B6B4A]" />
                        <h3 class="text-sm font-bold text-gray-900">Changer mon mot de passe</h3>
                    </div>

                    <form @submit.prevent="submitPassword" class="p-6 space-y-4">
                        <p class="text-xs text-gray-500">
                            Pour votre sécurité, saisissez votre mot de passe actuel avant de définir un nouveau mot de passe (minimum 10 caractères, avec majuscule, minuscule, chiffre et symbole).
                        </p>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1.5">Ancien mot de passe *</label>
                            <div class="relative">
                                <input
                                    v-model="passwordForm.old_password"
                                    :type="showOld ? 'text' : 'password'"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Votre mot de passe actuel"
                                    class="w-full pl-3.5 pr-10 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-[#1B6B4A] focus:outline-none"
                                />
                                <button
                                    type="button"
                                    @click="showOld = !showOld"
                                    class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600 cursor-pointer"
                                >
                                    <EyeOff v-if="showOld" class="w-4 h-4 text-[#1B6B4A]" />
                                    <Eye v-else class="w-4 h-4" />
                                </button>
                            </div>
                            <p v-if="passwordForm.errors.old_password" class="text-xs text-red-600 mt-1">{{ passwordForm.errors.old_password }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1.5">Nouveau mot de passe *</label>
                            <div class="relative">
                                <input
                                    v-model="passwordForm.password"
                                    :type="showNew ? 'text' : 'password'"
                                    required
                                    minlength="10"
                                    autocomplete="new-password"
                                    placeholder="Min. 10 car. (majuscule, minuscule, chiffre, symbole)"
                                    class="w-full pl-3.5 pr-10 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-[#1B6B4A] focus:outline-none"
                                />
                                <button
                                    type="button"
                                    @click="showNew = !showNew"
                                    class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600 cursor-pointer"
                                >
                                    <EyeOff v-if="showNew" class="w-4 h-4 text-[#1B6B4A]" />
                                    <Eye v-else class="w-4 h-4" />
                                </button>
                            </div>
                            <p v-if="passwordForm.errors.password" class="text-xs text-red-600 mt-1">{{ passwordForm.errors.password }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1.5">Confirmer le nouveau mot de passe *</label>
                            <div class="relative">
                                <input
                                    v-model="passwordForm.password_confirmation"
                                    :type="showConfirm ? 'text' : 'password'"
                                    required
                                    minlength="10"
                                    autocomplete="new-password"
                                    placeholder="Retapez le nouveau mot de passe"
                                    class="w-full pl-3.5 pr-10 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B6B4A] focus:border-[#1B6B4A] focus:outline-none"
                                />
                                <button
                                    type="button"
                                    @click="showConfirm = !showConfirm"
                                    class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600 cursor-pointer"
                                >
                                    <EyeOff v-if="showConfirm" class="w-4 h-4 text-[#1B6B4A]" />
                                    <Eye v-else class="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        <div class="pt-2">
                            <button
                                type="submit"
                                :disabled="passwordForm.processing"
                                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-bold transition-colors disabled:opacity-50 cursor-pointer"
                            >
                                <KeyRound class="w-4 h-4" />
                                {{ passwordForm.processing ? 'Mise à jour...' : 'Mettre à jour mon mot de passe' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </component>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'
import {
    Building2,
    Eye,
    EyeOff,
    KeyRound,
    Pencil,
    Save,
    User,
    UserCircle,
} from 'lucide-vue-next'
import AppLayout from '@/Layouts/AppLayout.vue'
import MemberLayout from '@/Layouts/MemberLayout.vue'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import CountrySelect from '@/Components/CountrySelect.vue'
import InternationalPhoneInput from '@/Components/InternationalPhoneInput.vue'

const props = defineProps({
    profil: {
        type: Object,
        required: true,
    },
    initialSection: {
        type: String,
        default: 'infos',
    },
    memberMode: {
        type: Boolean,
        default: false,
    },
    updateUrl: {
        type: String,
        default: '/profil',
    },
    passwordUrl: {
        type: String,
        default: '/profil/password',
    },
    mfaUrl: {
        type: String,
        default: '/profil/mfa',
    },
})

const page = usePage()

const isMemberProfile = computed(() => {
    return props.memberMode || (!page.props.auth?.user && !!page.props.auth?.member)
})

const layoutComponent = computed(() => {
    if (isMemberProfile.value) {
        return MemberLayout
    }

    const u = page.props.auth?.user
    if (u?.is_super_admin && !u?.is_administering_association) {
        return SuperAdminLayout
    }
    return AppLayout
})

const paysResidenceLibelle = computed(() => {
    const iso = String(props.profil?.pays_residence || '').toUpperCase()
    if (!iso) return '—'
    try {
        return new Intl.DisplayNames(['fr'], { type: 'region' }).of(iso) || iso
    } catch {
        return iso
    }
})

const initials = computed(() => {
    const name = props.profil?.name || 'U'
    const parts = name.trim().split(/\s+/)
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase()
    }
    return name.slice(0, 2).toUpperCase()
})

const isEditingInfo = ref(false)
const showOld = ref(false)
const showNew = ref(false)
const showConfirm = ref(false)
const passwordSectionRef = ref(null)
const highlightPassword = ref(props.initialSection === 'password')

const infoForm = useForm({
    name: props.profil.name || '',
    email: props.profil.email || '',
    nom: props.profil.nom || '',
    prenom: props.profil.prenom || '',
    telephone: props.profil.telephone || '',
    pays_residence: props.profil.pays_residence || '',
    adresse: props.profil.adresse || '',
})

const passwordForm = useForm({
    old_password: '',
    password: '',
    password_confirmation: '',
})
const mfaEnabled = ref(props.profil.mfa_enabled ?? false)
const mfaMandatory = computed(() => props.profil.mfa_mandatory ?? false)
const mfaForm = useForm({ enabled: mfaEnabled.value })

function startEditInfo() {
    infoForm.name = props.profil.name || ''
    infoForm.email = props.profil.email || ''
    infoForm.nom = props.profil.nom || ''
    infoForm.prenom = props.profil.prenom || ''
    infoForm.telephone = props.profil.telephone || ''
    infoForm.pays_residence = props.profil.pays_residence || ''
    infoForm.adresse = props.profil.adresse || ''
    infoForm.clearErrors()
    isEditingInfo.value = true
}

function cancelEditInfo() {
    infoForm.clearErrors()
    isEditingInfo.value = false
}

function submitInfo() {
    infoForm.post(props.updateUrl, {
        preserveScroll: true,
        onSuccess: () => {
            isEditingInfo.value = false
        },
    })
}

function submitPassword() {
    passwordForm.post(props.passwordUrl, {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset()
            showOld.value = false
            showNew.value = false
            showConfirm.value = false
        },
    })
}

function toggleMfa() {
    mfaForm.enabled = !mfaEnabled.value
    mfaForm.post(props.mfaUrl, {
        preserveScroll: true,
        onSuccess: () => {
            mfaEnabled.value = mfaForm.enabled
        },
    })
}

onMounted(() => {
    if (props.initialSection === 'password' && passwordSectionRef.value) {
        passwordSectionRef.value.scrollIntoView({ behavior: 'smooth', block: 'center' })
    }
})
</script>
