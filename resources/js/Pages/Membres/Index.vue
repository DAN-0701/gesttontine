<template>
    <AppLayout>
        <div class="max-w-[1440px] mx-auto space-y-6">
            <!-- Header avec actions et boutons + icônes -->
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">Membres</h1>
                    <p class="text-sm text-gray-500 mt-1">Les personnes inscrites dans la tontine.</p>
                </div>
                <div v-if="canCreateMember" class="flex items-center gap-3">
                    <!-- Bouton Importer / Télécharger Modèle Excel fusionné (Demande 2) -->
                    <button
                        type="button"
                        @click="showImportModal = true"
                        class="inline-flex items-center gap-2 px-3.5 py-2 border border-gray-300 bg-white hover:bg-gray-50 text-gray-800 text-sm font-semibold rounded-lg shadow-2xs transition-colors cursor-pointer"
                    >
                        <svg class="w-4 h-4 text-emerald-700" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                        </svg>
                        <span>Importer des membres (Excel)</span>
                    </button>

                    <!-- Bouton Nouveau membre -->
                    <Link
                        href="/membres/create"
                        class="inline-flex items-center gap-2 px-4 py-2 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-sm font-semibold rounded-lg shadow-sm transition-colors cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>Nouveau membre</span>
                    </Link>
                </div>
            </div>

            <!-- Filtres -->
            <div class="flex flex-col md:flex-row gap-4 items-end">
                <div class="flex-1 w-full">
                    <label class="block text-xs font-semibold text-gray-800 mb-1.5">Rechercher par nom ou téléphone</label>
                    <input
                        v-model="search"
                        type="text"
                        placeholder="ex: 0700 ou Kouadio"
                        class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    />
                </div>
                <div class="w-full md:w-44">
                    <label class="block text-xs font-semibold text-gray-800 mb-1.5">Statut</label>
                    <select
                        v-model="statut"
                        class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    >
                        <option value="tous">Tous</option>
                        <option v-for="s in statutsList" :key="s.id" :value="s.code_statut">
                            {{ s.description_statut || s.code_statut }}
                        </option>
                    </select>
                </div>
                <div class="w-full md:w-44">
                    <label class="block text-xs font-semibold text-gray-800 mb-1.5">Catégorie</label>
                    <select
                        v-model="categorie"
                        @change="handleSearch"
                        class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    >
                        <option value="tous">Toutes</option>
                        <option value="sans">Sans catégorie</option>
                        <option v-for="c in categoriesList" :key="c.id" :value="c.code_categorie">
                            {{ c.nom }}
                        </option>
                    </select>
                </div>
                <div class="w-full md:w-48">
                    <label class="block text-xs font-semibold text-gray-800 mb-1.5">Vérification doc.</label>
                    <select
                        v-model="verificationDoc"
                        @change="handleSearch"
                        class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    >
                        <option value="tous">Tous</option>
                        <option value="en_attente_document">En attente</option>
                        <option value="correspondance_confirmee">Correspondance confirmée</option>
                        <option value="verification_echouee">Vérification échouée</option>
                        <option value="document_illisible">Document illisible</option>
                    </select>
                </div>
                <div>
                    <button
                        @click="handleSearch"
                        class="w-full md:w-auto inline-flex items-center gap-2 px-5 py-2.5 border border-gray-300 bg-white hover:bg-gray-50 text-gray-800 text-sm font-semibold rounded-lg transition-colors cursor-pointer"
                    >
                        <svg class="w-4 h-4 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <span>Rechercher</span>
                    </button>
                </div>
            </div>

            <!-- Tableau des membres -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-7">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <p v-if="search" class="text-sm text-gray-600 font-medium">
                        {{ displayedMembres.length }} résultat(s) pour « {{ search }} »
                    </p>
                    <div class="flex flex-wrap items-center gap-3 text-[11px] font-semibold ml-auto">
                        <span class="inline-flex items-center gap-1.5 text-amber-800">
                            <span class="w-2.5 h-2.5 rounded-sm bg-amber-100 border border-amber-300"></span>
                            Pièce non vérifiée
                        </span>
                        <span class="inline-flex items-center gap-1.5 text-red-700">
                            <span class="w-2.5 h-2.5 rounded-sm bg-red-100 border border-red-300"></span>
                            Vérification échouée
                        </span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="text-gray-500 text-[11px] uppercase tracking-wide border-b border-gray-100">
                                <th class="pb-3 pr-3 font-semibold whitespace-nowrap">Membre</th>
                                <th class="pb-3 px-3 font-semibold whitespace-nowrap">Contact</th>
                                <th class="pb-3 px-3 font-semibold whitespace-nowrap">Catégorie</th>
                                <th class="pb-3 px-3 font-semibold whitespace-nowrap">Adhésion</th>
                                <th class="pb-3 px-3 font-semibold whitespace-nowrap">Statut</th>
                                <th class="pb-3 px-3 font-semibold whitespace-nowrap">Pièce</th>
                                <th class="pb-3 pl-3 font-semibold text-right whitespace-nowrap">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr
                                v-for="membre in displayedMembres"
                                :key="membre.id"
                                :class="docRowClass(membre.verification_documentaire_statut)"
                                class="transition-colors align-middle"
                            >
                                <td class="py-3 pr-3 font-semibold text-gray-900 whitespace-nowrap">
                                    {{ membre.prenom }} {{ membre.nom }}
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <div class="text-gray-800 font-medium">{{ membre.telephone }}</div>
                                    <div class="text-[11px] text-gray-400 truncate max-w-[180px]">{{ membre.email || '—' }}</div>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span
                                        v-if="membre.categorie_model"
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200"
                                    >
                                        {{ membre.categorie_model.nom }}
                                    </span>
                                    <span v-else class="text-gray-400">—</span>
                                </td>
                                <td class="py-3 px-3 text-gray-600 whitespace-nowrap">{{ formatDate(membre.date_adhesion) }}</td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span
                                        :class="[
                                            'inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-semibold border',
                                            statutStyle(membre.statut_code).badge
                                        ]"
                                    >
                                        <span :class="['w-1.5 h-1.5 rounded-full', statutStyle(membre.statut_code).dot]"></span>
                                        {{ membre.statut_nom || statutLabel(membre.statut_code) }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span
                                        :class="docBadgeClass(membre.verification_documentaire_statut)"
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold"
                                    >
                                        {{ docStatusLabel(membre.verification_documentaire_statut) }}
                                    </span>
                                </td>
                                <td class="py-3 pl-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1.5 flex-nowrap">
                                        <button
                                            type="button"
                                            @click="viewDetails(membre)"
                                            class="inline-flex items-center gap-1 px-2 py-1 text-[11px] font-semibold rounded-md bg-gray-100 hover:bg-gray-200 text-gray-700 transition-colors cursor-pointer"
                                            title="Voir les détails"
                                        >
                                            <svg class="w-3.5 h-3.5 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                            <span>Détails</span>
                                        </button>

                                        <Link
                                            v-if="canEditMember"
                                            :href="`/members/${membre.id}/edit`"
                                            class="inline-flex items-center gap-1 px-2 py-1 text-[11px] font-semibold rounded-md bg-emerald-50 hover:bg-emerald-100 text-[#1B6B4A] transition-colors"
                                            title="Modifier le membre"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                            <span>Modifier</span>
                                        </Link>

                                        <select
                                            v-if="canEditMember"
                                            :value="membre.statut_id ?? ''"
                                            @change="updateStatut(membre, $event)"
                                            class="max-w-[140px] px-2 py-1 rounded-md border border-gray-200 bg-white text-[11px] font-semibold text-gray-700 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] cursor-pointer"
                                            title="Changer le statut"
                                        >
                                            <option v-if="!membre.statut_id" value="" disabled>Statut</option>
                                            <option v-for="s in statutsList" :key="s.id" :value="s.id">
                                                {{ s.description_statut || s.code_statut }}
                                            </option>
                                        </select>

                                        <select
                                            v-if="canEditMember"
                                            :value="membre.categorie_membre_id ?? ''"
                                            @change="updateCategorie(membre, $event)"
                                            class="max-w-[115px] px-2 py-1 rounded-md border border-gray-200 bg-white text-[11px] font-semibold text-gray-700 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] cursor-pointer"
                                            title="Changer la catégorie"
                                        >
                                            <option value="">Catégorie</option>
                                            <option v-for="c in categoriesList" :key="c.id" :value="c.id">
                                                {{ c.nom }}
                                            </option>
                                        </select>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="displayedMembres.length === 0">
                                <td colspan="7" class="py-8 text-center text-gray-400">
                                    Aucun membre trouvé.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <Pagination
                    v-if="paginationLinks.length"
                    :links="paginationLinks"
                    :from="membresPagination?.from"
                    :to="membresPagination?.to"
                    :total="membresPagination?.total"
                    :per-page="perPage"
                    @update:per-page="changePerPage"
                />
            </div>

            <!-- Modal Détails du membre (Demande 1) -->
            <div
                v-if="showDetailsModal && selectedMember"
                class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4 backdrop-blur-xs animate-in fade-in duration-150"
                @click.self="showDetailsModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <div>
                            <h3 class="text-lg font-bold text-gray-900">
                                {{ selectedMember.prenom }} {{ selectedMember.nom }}
                            </h3>
                            <p class="text-xs text-gray-500">Fiche détaillée du membre</p>
                        </div>
                        <button
                            @click="showDetailsModal = false"
                            class="text-gray-400 hover:text-gray-600 font-bold p-1 text-sm"
                        >
                            &times;
                        </button>
                    </div>

                    <div class="grid grid-cols-2 gap-4 text-sm">
                        <div>
                            <p class="text-xs text-gray-400 font-medium">Téléphone</p>
                            <p class="font-semibold text-gray-800 mt-0.5">{{ selectedMember.telephone }}</p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-400 font-medium">Email</p>
                            <p class="font-semibold text-gray-800 mt-0.5">{{ selectedMember.email || 'Non renseigné' }}</p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-400 font-medium">Adresse</p>
                            <p class="font-semibold text-gray-800 mt-0.5">{{ selectedMember.adresse || '—' }}</p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-400 font-medium">Date d'adhésion</p>
                            <p class="font-semibold text-gray-800 mt-0.5">{{ formatDate(selectedMember.date_adhesion) }}</p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-400 font-medium">Statut actuel</p>
                            <span
                                :class="[
                                    'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border mt-1',
                                    statutStyle(selectedMember.statut_code).badge
                                ]"
                            >
                                <span :class="['w-1.5 h-1.5 rounded-full', statutStyle(selectedMember.statut_code).dot]"></span>
                                {{ selectedMember.statut_nom || statutLabel(selectedMember.statut_code) }}
                            </span>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-gray-100 flex justify-end">
                        <button
                            type="button"
                            @click="showDetailsModal = false"
                            class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg transition-colors cursor-pointer"
                        >
                            Fermer
                        </button>
                    </div>
                </div>
            </div>

            <!-- Modal Motif de suspension / Durée de désactivation temporaire -->
            <div
                v-if="showStatutReasonModal && statutModalTarget"
                class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4 backdrop-blur-xs"
                @click.self="cancelStatutReasonModal"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4">
                    <div>
                        <h3 class="text-base font-bold text-gray-900">
                            {{ statutModalMode === 'suspendu' ? 'Suspendre le membre' : 'Désactivation temporaire' }}
                        </h3>
                        <p class="text-xs text-gray-500 mt-1">
                            Membre : <span class="font-semibold text-gray-800">{{ statutModalTarget.prenom }} {{ statutModalTarget.nom }}</span>
                        </p>
                    </div>

                    <div v-if="statutModalMode === 'suspendu'" class="space-y-1.5">
                        <label class="block text-xs font-semibold text-gray-800">Motif de la suspension *</label>
                        <textarea
                            v-model="statutModalForm.motif_suspension"
                            rows="3"
                            required
                            placeholder="Expliquez la raison de la suspension..."
                            class="w-full px-3 py-2 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        ></textarea>
                        <p v-if="statutModalForm.errors.motif_suspension" class="text-xs text-red-600">
                            {{ statutModalForm.errors.motif_suspension }}
                        </p>
                    </div>

                    <div v-else class="space-y-1.5">
                        <label class="block text-xs font-semibold text-gray-800">Date et heure de fin de désactivation *</label>
                        <input
                            v-model="statutModalForm.desactivation_fin"
                            type="datetime-local"
                            required
                            class="w-full px-3 py-2 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p class="text-[11px] text-gray-500">
                            Le membre et ses opérations financières seront automatiquement réactivés à cette échéance.
                        </p>
                        <p v-if="statutModalForm.errors.desactivation_fin" class="text-xs text-red-600">
                            {{ statutModalForm.errors.desactivation_fin }}
                        </p>
                    </div>

                    <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                        <button
                            type="button"
                            @click="cancelStatutReasonModal"
                            class="px-4 py-2 text-xs font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="button"
                            @click="submitStatutReasonModal"
                            :disabled="statutModalForm.processing"
                            class="px-4 py-2 text-xs font-semibold text-white bg-[#1B6B4A] hover:bg-[#155A3E] rounded-lg disabled:opacity-50 cursor-pointer"
                        >
                            Confirmer
                        </button>
                    </div>
                </div>
            </div>

            <!-- Modal Import Excel & Téléchargement Modèle (Demande 2) -->
            <div
                v-if="showImportModal"
                class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4 backdrop-blur-xs animate-in fade-in duration-150"
                @click.self="showImportModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">Importer des membres</h3>
                            <p class="text-xs text-gray-500">Créez votre fichier directement avec le modèle officiel ou téléversez-le</p>
                        </div>
                        <button
                            @click="showImportModal = false"
                            class="text-gray-400 hover:text-gray-600 font-bold p-1 text-sm cursor-pointer"
                        >
                            &times;
                        </button>
                    </div>

                    <!-- Étape 1 : Téléchargement du Modèle Excel pré-formaté -->
                    <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-100 flex items-center justify-between gap-4">
                        <div>
                            <p class="text-xs font-bold text-emerald-900">1. Obtenir le modèle avec les colonnes bien alignées</p>
                            <p class="text-[11px] text-emerald-700 mt-0.5">
                                Téléchargez le modèle, ouvrez-le dans Excel, saisissez vos membres et enregistrez.
                            </p>
                        </div>
                        <a
                            href="/members/template"
                            class="shrink-0 inline-flex items-center gap-1.5 px-3 py-2 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-semibold rounded-lg shadow-sm transition-colors cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                            <span>Télécharger le modèle Excel (.xlsx)</span>
                        </a>
                    </div>

                    <!-- Étape 2 : Envoyer le fichier rempli -->
                    <form @submit.prevent="submitImport" class="space-y-4">
                        <div>
                            <p class="text-xs font-bold text-gray-900 mb-1">2. Envoyer le fichier complété</p>
                            <p class="text-[11px] text-gray-500 mb-2">
                                Formats acceptés : .xlsx, .xls, .csv. Les doublons et membres existants seront automatiquement détectés.
                            </p>
                            <input
                                type="file"
                                accept=".xlsx,.xls,.csv,.txt"
                                @change="handleFileChange"
                                required
                                class="w-full text-xs text-gray-600 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#1B6B4A] file:text-white hover:file:bg-[#155A3E] cursor-pointer"
                            />
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                            <button
                                type="button"
                                @click="showImportModal = false"
                                class="px-4 py-2 text-xs font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg cursor-pointer"
                            >
                                Annuler
                            </button>
                            <button
                                type="submit"
                                :disabled="importForm.processing"
                                class="px-5 py-2 text-xs font-semibold text-white bg-[#1B6B4A] hover:bg-[#155A3E] rounded-lg disabled:opacity-50 flex items-center gap-1.5 cursor-pointer"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                                </svg>
                                <span>{{ importForm.processing ? 'Importation en cours...' : 'Lancer l\'importation' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Link, router, usePage, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import { formatDateFr } from '@/utils/date'
import { statutStyle, statutLabel } from '@/utils/statut'

const props = defineProps({
    membres: {
        type: [Array, Object],
        default: () => []
    },
    statuts: {
        type: Array,
        default: () => [],
    },
    categories: {
        type: Array,
        default: () => [],
    },
    filters: Object,
})

const categoriesList = computed(() => props.categories || [])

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

const page = usePage()

const membresPagination = computed(() => {
    return Array.isArray(props.membres) ? null : props.membres
})

const paginationLinks = computed(() => {
    return membresPagination.value?.links || []
})

const canCreateMember = computed(() => {
    if (page.props.auth?.user?.permissions) {
        return !!page.props.auth.user.permissions.creer_membre
    }
    const role = page.props.auth?.user?.role
    return role === 'administrateur' || role === 'gestionnaire'
})

const canEditMember = computed(() => {
    if (page.props.auth?.user?.permissions) {
        return !!page.props.auth.user.permissions.modifier_membre
    }
    const role = page.props.auth?.user?.role
    return role === 'administrateur' || role === 'gestionnaire'
})

const search = ref(props.filters?.search || '')
const statut = ref(props.filters?.statut || 'tous')
const categorie = ref(props.filters?.categorie || 'tous')
const verificationDoc = ref(props.filters?.verification_documentaire_statut || 'tous')
const perPage = ref(Number(props.filters?.per_page) || 10)

function docStatusLabel(status) {
    return {
        correspondance_confirmee: 'Confirmée',
        verification_echouee: 'Échouée',
        document_illisible: 'Illisible',
        verification_en_cours: 'En cours',
        en_attente_document: 'En attente',
    }[status] || 'En attente'
}

function docBadgeClass(status) {
    if (status === 'correspondance_confirmee') return 'bg-emerald-100 text-emerald-800'
    if (status === 'verification_echouee') return 'bg-red-100 text-red-700'
    if (status === 'document_illisible') return 'bg-amber-100 text-amber-800'
    return 'bg-gray-100 text-gray-600'
}

function docRowClass(status) {
    if (status === 'verification_echouee') return 'bg-red-50/70 hover:bg-red-50'
    if (status !== 'correspondance_confirmee') return 'bg-amber-50/60 hover:bg-amber-50'
    return 'hover:bg-gray-50/50'
}

const displayedMembres = computed(() => {
    if (Array.isArray(props.membres)) {
        return props.membres
    }
    return props.membres?.data || []
})

function handleSearch() {
    router.get('/membres', {
        search: search.value,
        statut: statut.value,
        categorie: categorie.value,
        verification_documentaire_statut: verificationDoc.value,
        per_page: perPage.value,
    }, { preserveState: true })
}

function changePerPage(value) {
    perPage.value = Number(value) || 10
    handleSearch()
}

// Modal Détails (Demande 1)
const showDetailsModal = ref(false)
const selectedMember = ref(null)

function viewDetails(membre) {
    selectedMember.value = membre
    showDetailsModal.value = true
}

// Changement rapide de statut depuis la liste
const showStatutReasonModal = ref(false)
const statutModalTarget = ref(null)
const statutModalSelectEl = ref(null)
const statutModalMode = ref('suspendu')
const statutModalForm = useForm({
    statut_id: null,
    motif_suspension: '',
    desactivation_fin: '',
})

function updateStatut(membre, event) {
    const statutId = Number(event.target.value)
    if (!statutId || statutId === membre.statut_id) return

    const chosen = statutsList.value.find((s) => Number(s.id) === statutId)
    const normalizedCode = (chosen?.code_statut || '').toLowerCase()

    if (normalizedCode.includes('suspend')) {
        statutModalTarget.value = membre
        statutModalSelectEl.value = event.target
        statutModalMode.value = 'suspendu'
        statutModalForm.reset()
        statutModalForm.clearErrors()
        statutModalForm.statut_id = statutId
        showStatutReasonModal.value = true
        return
    }

    if (normalizedCode === 'desactive' || normalizedCode.includes('temporair') || normalizedCode.includes('temp_')) {
        statutModalTarget.value = membre
        statutModalSelectEl.value = event.target
        statutModalMode.value = 'temporaire'
        statutModalForm.reset()
        statutModalForm.clearErrors()
        statutModalForm.statut_id = statutId
        showStatutReasonModal.value = true
        return
    }

    router.post(`/members/${membre.id}/statut`, { statut_id: statutId }, {
        preserveScroll: true,
        onError: () => {
            event.target.value = membre.statut_id ?? ''
        },
    })
}

function cancelStatutReasonModal() {
    if (statutModalSelectEl.value && statutModalTarget.value) {
        statutModalSelectEl.value.value = statutModalTarget.value.statut_id ?? ''
    }
    showStatutReasonModal.value = false
    statutModalTarget.value = null
    statutModalSelectEl.value = null
}

function submitStatutReasonModal() {
    if (!statutModalTarget.value) return
    statutModalForm.post(`/members/${statutModalTarget.value.id}/statut`, {
        preserveScroll: true,
        onSuccess: () => {
            showStatutReasonModal.value = false
            statutModalTarget.value = null
            statutModalSelectEl.value = null
        },
    })
}

// Changement rapide de catégorie depuis la liste
function updateCategorie(membre, event) {
    const raw = event.target.value
    const categorieId = raw ? Number(raw) : null
    if (categorieId === (membre.categorie_membre_id ?? null)) return

    router.post(`/members/${membre.id}/categorie`, { categorie_membre_id: categorieId }, {
        preserveScroll: true,
        onError: () => {
            event.target.value = membre.categorie_membre_id ?? ''
        },
    })
}

// Import Excel / CSV (Demande 10)
const showImportModal = ref(false)
const importForm = useForm({
    fichier: null,
})

function handleFileChange(e) {
    importForm.fichier = e.target.files[0]
}

function submitImport() {
    if (!importForm.fichier) return
    importForm.post('/members/import', {
        onSuccess: () => {
            showImportModal.value = false
            importForm.reset()
        }
    })
}

function formatDate(dateStr) {
    return formatDateFr(dateStr, '—')
}
</script>
