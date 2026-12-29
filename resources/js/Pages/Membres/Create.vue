<template>
    <AppLayout>
        <div class="max-w-4xl mx-auto space-y-6">
            <!-- Back link & Header -->
            <div>
                <Link href="/membres" class="text-sm font-semibold text-[#1B6B4A] hover:underline inline-flex items-center gap-1 mb-2">
                    &larr; Retour aux membres
                </Link>
                <h1 class="text-2xl font-bold text-gray-900">
                    Nouveau membre
                </h1>
                <p class="text-sm text-gray-500 mt-1">
                    Le téléphone accepte les formats internationaux (ex: +2250700123456, +33612345678). Un compte d'accès à l'espace membre sera automatiquement créé avec son email.
                </p>
            </div>

            <!-- Form Card -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-8">
                <form @submit.prevent="submit" class="space-y-6">
                    <!-- Résumé global des erreurs de validation / OCR -->
                    <div
                        v-if="errorMessages.length > 0"
                        class="rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-800 space-y-1"
                    >
                        <p class="font-bold">Impossible de créer le membre :</p>
                        <ul class="list-disc list-inside space-y-0.5 text-xs">
                            <li v-for="(msg, idx) in errorMessages" :key="idx">{{ msg }}</li>
                        </ul>
                    </div>

                    <!-- Row 1: Nom & Prénom -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Nom <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.nom"
                                type="text"
                                required
                                placeholder="ex: Gnahoré"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                            />
                            <p v-if="form.errors.nom" class="mt-1 text-xs text-red-600">{{ form.errors.nom }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Prénom <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.prenom"
                                type="text"
                                required
                                placeholder="ex: Estelle"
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
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Email (Login portail membre) <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.email"
                                type="email"
                                required
                                placeholder="ex: estelle.gnahore@mail.ci"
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
                        required
                        hint="Le pays de résidence propose un indicatif par défaut ; vous pouvez choisir un autre pays."
                    />

                    <!-- Row 3: Adresse -->
                    <div>
                        <label class="block text-xs font-semibold text-gray-900 mb-1.5">Adresse <span class="text-red-500 font-bold">*</span></label>
                        <input
                            v-model="form.adresse"
                            type="text"
                            required
                            placeholder="ex: Quartier, commune"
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
                            <p v-if="form.errors.type_piece_identite" class="mt-1 text-xs text-red-600">{{ form.errors.type_piece_identite }}</p>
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

                    <IdentityDocumentUpload
                        :type-piece="form.type_piece_identite"
                        v-model:recto="form.recto"
                        v-model:verso="form.verso"
                        :recto-error="form.errors.recto"
                        :verso-error="form.errors.verso"
                        required
                    />

                    <!-- Row 5: Date d'adhésion & Statut dynamique -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Date d'adhésion <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.date_adhesion"
                                type="date"
                                required
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent"
                            />
                            <p v-if="form.errors.date_adhesion" class="mt-1 text-xs text-red-600">{{ form.errors.date_adhesion }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Statut <span class="text-red-500 font-bold">*</span></label>
                            <select
                                v-model="form.statut_id"
                                required
                                :disabled="statutsList.length === 0"
                                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent capitalize"
                            >
                                <option v-if="statutsList.length === 0" value="">Aucun statut actif disponible</option>
                                <option v-for="s in statutsList" :key="s.id" :value="s.id">
                                    {{ s.code_statut }} - {{ s.description_statut || s.code_statut }}
                                </option>
                            </select>
                            <p v-if="form.errors.statut_id" class="mt-1 text-xs text-red-600">{{ form.errors.statut_id }}</p>
                            <p v-else-if="statutsList.length === 0" class="mt-1 text-xs text-amber-700">Aucun statut actif ne permet de créer un membre. Contactez un administrateur.</p>
                        </div>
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

                    <p class="rounded-xl bg-emerald-50 border border-emerald-100 p-4 text-sm text-emerald-800">
                        Un mot de passe temporaire sécurisé sera envoyé à l’adresse e-mail du membre. Il devra le changer à sa première connexion.
                    </p>

                    <!-- Actions Buttons -->
                    <div class="flex items-center gap-4 pt-4 border-t border-gray-100">
                        <button
                            type="submit"
                            :disabled="form.processing || statutsList.length === 0"
                            class="px-5 py-2.5 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-sm font-semibold rounded-lg shadow-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                        >
                            {{ form.processing ? 'Enregistrement...' : 'Enregistrer le membre' }}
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
import { ref, computed } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import CountrySelect from '@/Components/CountrySelect.vue'
import InternationalPhoneInput from '@/Components/InternationalPhoneInput.vue'
import IdentityDocumentUpload from '@/Components/IdentityDocumentUpload.vue'

const props = defineProps({
    statuts: Array,
    categories: {
        type: Array,
        default: () => [],
    },
    typesPieces: Array,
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

const statutsList = computed(() => {
    return props.statuts || []
})

const categoriesList = computed(() => props.categories || [])

const form = useForm({
    nom: '',
    prenom: '',
    telephone: '',
    pays_residence: '',
    email: '',
    adresse: '',
    type_piece_identite: typesPiecesList.value.length > 0 ? typesPiecesList.value[0].code_piece : 'CNI',
    numero_piece_identite: '',
    recto: null,
    verso: null,
    date_adhesion: new Date().toISOString().substring(0, 10),
    statut_id: statutsList.value.length > 0 ? statutsList.value[0].id : null,
    categorie_membre_id: null,
})

const errorMessages = computed(() =>
    Object.values(form.errors || {}).flat().filter(Boolean).map(String)
)

function submit() {
    form.post('/members', {
        forceFormData: true,
        preserveScroll: false,
    })
}
</script>
