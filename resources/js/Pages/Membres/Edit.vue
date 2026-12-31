<template>
    <AppLayout>
        <div class="max-w-4xl mx-auto space-y-6">
            <!-- Back link & Header -->
            <div>
                <Link href="/membres" class="text-sm font-semibold text-[#1B6B4A] hover:underline inline-flex items-center gap-1 mb-2">
                    &larr; Retour aux membres
                </Link>
                <h1 class="text-2xl font-bold text-gray-900">
                    Modifier le membre
                </h1>
                <p class="text-sm text-gray-500 mt-1">
                    Modifiez les informations de {{ member.prenom }} {{ member.nom }}.
                </p>
            </div>

            <!-- Form Card -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-8">
                <form @submit.prevent="submit" class="space-y-6">
                    <!-- Row 1: Nom & Prénom -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Nom</label>
                            <input
                                v-model="form.nom"
                                type="text"
                                placeholder="Nom de famille"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                            />
                            <p v-if="form.errors.nom" class="mt-1 text-xs text-red-600">{{ form.errors.nom }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Prénom</label>
                            <input
                                v-model="form.prenom"
                                type="text"
                                placeholder="Prénom"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                            />
                            <p v-if="form.errors.prenom" class="mt-1 text-xs text-red-600">{{ form.errors.prenom }}</p>
                        </div>
                    </div>

                    <!-- Row 2: Pays de résidence & Email -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <CountrySelect
                            v-model="form.pays_residence"
                            label="Pays de résidence"
                            :error="form.errors.pays_residence"
                            hint="Indépendant du pays du numéro de téléphone."
                        />
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Email</label>
                            <input
                                v-model="form.email"
                                type="email"
                                placeholder="ex: exemple@mail.ci"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                            />
                            <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">{{ form.errors.email }}</p>
                        </div>
                    </div>

                    <!-- Row 2b: Téléphone international -->
                    <InternationalPhoneInput
                        v-model="form.telephone"
                        :default-country="form.pays_residence"
                        label="Téléphone"
                        :error="form.errors.telephone"
                        hint="Anciens numéros locaux conservés tels quels tant qu'ils ne sont pas modifiés."
                    />

                    <!-- Row 3: Adresse -->
                    <div>
                        <label class="block text-xs font-semibold text-gray-900 mb-1.5">Adresse</label>
                        <input
                            v-model="form.adresse"
                            type="text"
                            placeholder="Quartier, commune"
                            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                        />
                        <p v-if="form.errors.adresse" class="mt-1 text-xs text-red-600">{{ form.errors.adresse }}</p>
                    </div>

                    <!-- Row 4: Pièce d'identité dynamique -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Type de pièce d'identité</label>
                            <select
                                v-model="form.type_piece_identite"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            >
                                <option v-for="piece in typesPiecesList" :key="piece.code_piece" :value="piece.code_piece">
                                    {{ piece.nom_piece }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Numéro de pièce d'identité</label>
                            <input
                                v-model="form.numero_piece_identite"
                                type="text"
                                placeholder="ex: CI00293849"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            />
                            <p v-if="form.errors.numero_piece_identite" class="mt-1 text-xs text-red-600">{{ form.errors.numero_piece_identite }}</p>
                        </div>
                    </div>

                    <!-- Section Vérification documentaire OCR -->
                    <div class="rounded-2xl border border-gray-200 bg-[#F8F9FA] p-5 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="text-sm font-bold text-gray-900">Vérification documentaire</h3>
                                <p class="text-xs text-gray-500 mt-0.5">
                                    Modifier le nom, prénom, type ou numéro d'une pièce validée nécessite une nouvelle vérification OCR.
                                </p>
                            </div>
                            <span
                                :class="docBadgeClass(member.verification_documentaire_statut)"
                                class="px-2.5 py-1 rounded-full text-[11px] font-bold"
                            >
                                {{ docStatusLabel(member.verification_documentaire_statut) }}
                            </span>
                        </div>

                        <IdentityDocumentUpload
                            :type-piece="verifyForm.type_piece_identite"
                            v-model:recto="verifyForm.recto"
                            v-model:verso="verifyForm.verso"
                            :recto-error="verifyForm.errors.recto"
                            :verso-error="verifyForm.errors.verso"
                            required
                        />

                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <p v-if="verifyForm.errors.nom" class="text-xs text-red-600 font-medium">{{ verifyForm.errors.nom }}</p>
                            <p v-if="verifyForm.errors.prenom" class="text-xs text-red-600 font-medium">{{ verifyForm.errors.prenom }}</p>
                            <p v-if="verifyForm.errors.numero_piece_identite" class="text-xs text-red-600 font-medium">{{ verifyForm.errors.numero_piece_identite }}</p>
                            <p v-if="verifyForm.errors.type_piece_identite" class="text-xs text-red-600 font-medium">{{ verifyForm.errors.type_piece_identite }}</p>
                            <button
                                type="button"
                                @click="submitVerification"
                                :disabled="verifyForm.processing || !verifyForm.recto"
                                class="ml-auto px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-lg disabled:opacity-50 cursor-pointer"
                            >
                                {{ verifyForm.processing ? 'Vérification OCR...' : 'Vérifier la pièce d’identité' }}
                            </button>
                        </div>

                        <!-- Historique des vérifications -->
                        <div v-if="identityDocuments.length" class="pt-3 border-t border-gray-200 space-y-2">
                            <p class="text-[11px] font-bold uppercase text-gray-500">Historique des vérifications ({{ identityDocuments.length }})</p>
                            <div
                                v-for="doc in identityDocuments"
                                :key="doc.id"
                                class="bg-white rounded-xl border border-gray-200 p-3 flex flex-wrap items-center justify-between gap-2 text-xs"
                            >
                                <div>
                                    <span class="font-bold text-gray-900">{{ doc.code_piece_declare || '—' }}</span>
                                    <span class="text-gray-500 ml-1">· {{ doc.numero_piece || '—' }}</span>
                                    <span :class="docBadgeClass(doc.verification_status)" class="ml-2 px-2 py-0.5 rounded-full text-[10px] font-bold">
                                        {{ docStatusLabel(doc.verification_status) }}
                                    </span>
                                </div>
                                <div v-if="canViewDocuments && (doc.has_recto || doc.has_verso)" class="flex items-center gap-2">
                                    <a v-if="doc.has_recto" :href="doc.recto_url" target="_blank" class="text-[11px] font-bold text-[#1B6B4A] hover:underline">Recto</a>
                                    <a v-if="doc.has_verso" :href="doc.verso_url" target="_blank" class="text-[11px] font-bold text-[#1B6B4A] hover:underline">Verso</a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Row 5: Date d'adhésion & Statut -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Date d'adhésion</label>
                            <input
                                v-model="form.date_adhesion"
                                type="date"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                            />
                            <p v-if="form.errors.date_adhesion" class="mt-1 text-xs text-red-600">{{ form.errors.date_adhesion }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Statut <span class="text-red-500 font-bold">*</span></label>
                            <select
                                v-model="form.statut_id"
                                required
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent capitalize"
                            >
                                <option :value="null" disabled>Sélectionner un statut</option>
                                <option v-for="s in statutsList" :key="s.id" :value="s.id">
                                    {{ s.code_statut }} - {{ s.description_statut || s.code_statut }}
                                </option>
                            </select>
                            <p v-if="form.errors.statut_id" class="mt-1 text-xs text-red-600">{{ form.errors.statut_id }}</p>
                        </div>
                    </div>

                    <div v-if="isSuspendedSelected" class="rounded-xl border border-red-200 bg-red-50 p-4 space-y-1.5">
                        <label class="block text-xs font-semibold text-red-900">Motif de la suspension <span class="text-red-600">*</span></label>
                        <textarea
                            v-model="form.motif_suspension"
                            rows="2"
                            required
                            placeholder="Expliquez la raison de la suspension..."
                            class="w-full px-3.5 py-2 rounded-lg border border-red-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-red-500"
                        ></textarea>
                        <p v-if="form.errors.motif_suspension" class="text-xs text-red-600">{{ form.errors.motif_suspension }}</p>
                    </div>

                    <div v-if="isTemporaryDisabledSelected" class="rounded-xl border border-amber-200 bg-amber-50 p-4 space-y-1.5">
                        <label class="block text-xs font-semibold text-amber-900">Date et heure de fin de désactivation temporaire <span class="text-red-600">*</span></label>
                        <input
                            v-model="form.desactivation_fin"
                            type="datetime-local"
                            required
                            class="w-full px-3.5 py-2 rounded-lg border border-amber-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-amber-500"
                        />
                        <p class="text-[11px] text-amber-800">Le membre et ses opérations financières seront automatiquement réactivés à l'échéance.</p>
                        <p v-if="form.errors.desactivation_fin" class="text-xs text-red-600">{{ form.errors.desactivation_fin }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-900 mb-1.5">Catégorie de membre <span class="text-gray-400 font-normal">(optionnel)</span></label>
                        <select
                            v-model="form.categorie_membre_id"
                            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                        >
                            <option :value="null">Aucune catégorie</option>
                            <option v-for="cat in categoriesList" :key="cat.id" :value="cat.id">
                                {{ cat.nom }}{{ cat.description ? ` — ${cat.description}` : '' }}
                            </option>
                        </select>
                        <p v-if="form.errors.categorie_membre_id" class="mt-1 text-xs text-red-600">{{ form.errors.categorie_membre_id }}</p>
                    </div>

                    <!-- Actions Buttons -->
                    <div class="flex items-center gap-4 pt-4">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-5 py-2.5 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-sm font-semibold rounded-lg shadow-sm transition-colors disabled:opacity-50"
                        >
                            Enregistrer les modifications
                        </button>
                        <Link
                            href="/membres"
                            class="px-5 py-2.5 border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-lg transition-colors"
                        >
                            Annuler
                        </Link>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { computed } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import CountrySelect from '@/Components/CountrySelect.vue'
import InternationalPhoneInput from '@/Components/InternationalPhoneInput.vue'
import IdentityDocumentUpload from '@/Components/IdentityDocumentUpload.vue'

const props = defineProps({
    member: {
        type: Object,
        required: true,
    },
    statuts: Array,
    categories: {
        type: Array,
        default: () => [],
    },
    typesPieces: Array,
    identityDocuments: {
        type: Array,
        default: () => [],
    },
    canViewDocuments: {
        type: Boolean,
        default: false,
    },
})

const statutsList = computed(() => {
    if (props.statuts && props.statuts.length > 0) {
        return props.statuts
    }
    return [
        { id: 1, code_statut: 'actif', description_statut: 'Membre actif' },
        { id: 2, code_statut: 'desactive', description_statut: 'Membre désactivé' },
        { id: 3, code_statut: 'suspendu', description_statut: 'Membre suspendu' },
        { id: 4, code_statut: 'radie', description_statut: 'Membre radié' },
    ]
})

const typesPiecesList = computed(() => {
    if (props.typesPieces && props.typesPieces.length > 0) {
        return props.typesPieces
    }
    return [
        { code_piece: 'CNI', nom_piece: 'Carte Nationale d\'Identité (CNI)' },
        { code_piece: 'PASSEPORT', nom_piece: 'Passeport' },
        { code_piece: 'PERMIS', nom_piece: 'Permis de conduire' },
        { code_piece: 'AUTRE', nom_piece: 'Autre' },
    ]
})

const categoriesList = computed(() => props.categories || [])

// Pré-remplissage avec les anciennes valeurs du membre
const form = useForm({
    nom: props.member?.nom || '',
    prenom: props.member?.prenom || '',
    telephone: props.member?.telephone || '',
    pays_residence: props.member?.pays_residence || '',
    email: props.member?.email || '',
    adresse: props.member?.adresse || '',
    type_piece_identite: props.member?.type_piece_identite || (typesPiecesList.value[0]?.code_piece || 'CNI'),
    numero_piece_identite: props.member?.numero_piece_identite || '',
    date_adhesion: props.member?.date_adhesion || '',
    statut_id: props.member?.statut_id
        ?? statutsList.value.find(s => s.code_statut === props.member?.statut)?.id
        ?? null,
    motif_suspension: props.member?.motif_suspension || '',
    desactivation_fin: props.member?.desactivation_fin ? String(props.member.desactivation_fin).slice(0, 16) : '',
    categorie_membre_id: props.member?.categorie_membre_id ?? null,
})

const selectedStatutCode = computed(() => {
    const found = statutsList.value.find(s => Number(s.id) === Number(form.statut_id))
    return (found?.code_statut || '').toLowerCase()
})

const isSuspendedSelected = computed(() => selectedStatutCode.value.includes('suspend'))
const isTemporaryDisabledSelected = computed(() =>
    selectedStatutCode.value === 'desactive'
    || selectedStatutCode.value.includes('temporair')
    || selectedStatutCode.value.includes('temp_')
)

const verifyForm = useForm({
    nom: props.member?.nom || '',
    prenom: props.member?.prenom || '',
    type_piece_identite: props.member?.type_piece_identite || (typesPiecesList.value[0]?.code_piece || 'CNI'),
    numero_piece_identite: props.member?.numero_piece_identite || '',
    recto: null,
    verso: null,
})

function docStatusLabel(status) {
    return {
        correspondance_confirmee: 'Correspondance documentaire confirmée',
        verification_echouee: 'Vérification échouée',
        document_illisible: 'Document illisible',
        verification_en_cours: 'Vérification en cours',
        en_attente_document: 'En attente de document',
    }[status] || 'En attente de document'
}

function docBadgeClass(status) {
    if (status === 'correspondance_confirmee') return 'bg-emerald-100 text-emerald-800'
    if (status === 'verification_echouee') return 'bg-red-100 text-red-700'
    if (status === 'document_illisible') return 'bg-amber-100 text-amber-800'
    return 'bg-gray-100 text-gray-600'
}

function submitVerification() {
    verifyForm.nom = form.nom
    verifyForm.prenom = form.prenom
    verifyForm.type_piece_identite = form.type_piece_identite
    verifyForm.numero_piece_identite = form.numero_piece_identite
    verifyForm.post(`/members/${props.member.id}/documents/verifier`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            verifyForm.recto = null
            verifyForm.verso = null
        },
    })
}

function submit() {
    form.put(`/members/${props.member.id}`)
}
</script>
