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

                    <!-- Row 2: Téléphone & Email -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1.5">Téléphone</label>
                            <input
                                v-model="form.telephone"
                                type="text"
                                placeholder="ex: 0700123456"
                                :class="[
                                    'w-full px-4 py-2.5 rounded-lg border text-sm text-gray-900 focus:outline-none',
                                    form.errors.telephone
                                        ? 'border-red-500 focus:ring-2 focus:ring-red-400'
                                        : 'border-gray-300 bg-white focus:ring-2 focus:ring-[#1B6B4A] focus:border-transparent'
                                ]"
                            />
                            <p v-if="form.errors.telephone" class="mt-1.5 text-xs text-red-600 font-medium leading-relaxed">
                                {{ form.errors.telephone }}
                            </p>
                        </div>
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
    email: props.member?.email || '',
    adresse: props.member?.adresse || '',
    type_piece_identite: props.member?.type_piece_identite || (typesPiecesList.value[0]?.code_piece || 'CNI'),
    numero_piece_identite: props.member?.numero_piece_identite || '',
    date_adhesion: props.member?.date_adhesion || '',
    statut_id: props.member?.statut_id
        ?? statutsList.value.find(s => s.code_statut === props.member?.statut)?.id
        ?? null,
    categorie_membre_id: props.member?.categorie_membre_id ?? null,
})

function submit() {
    form.put(`/members/${props.member.id}`)
}
</script>
