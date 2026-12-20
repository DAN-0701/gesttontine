<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-8">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">{{ sectionTitles[activeSection] || 'Paramètres Globaux de la Plateforme' }}</h1>
                    <p v-if="activeSection === 'overview'" class="text-xs text-gray-500 mt-1">Définissez les rôles, statuts, périodicités et devises proposés par défaut lors de la création d'une association.</p>
                </div>
            </div>

            <div :class="activeSection === 'overview' ? 'grid md:grid-cols-2 gap-6' : 'grid grid-cols-1 gap-6'">
                <!-- Rôles par défaut -->
                <div v-if="activeSection === 'overview'" class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <h3 class="text-base font-bold text-gray-900">Rôles système par défaut</h3>
                    <div class="overflow-x-auto border border-gray-100 rounded-xl">
                        <table class="w-full min-w-[420px] text-left text-xs text-gray-700">
                            <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                                <tr>
                                    <th class="p-3">Rôle</th>
                                    <th class="p-3">Description</th>
                                    <th class="p-3 text-center">État</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="r in roles" :key="r.id">
                                    <td class="p-3 font-semibold capitalize">{{ r.nom }}</td>
                                    <td class="p-3">{{ r.description || 'Rôle standard' }}</td>
                                    <td class="p-3 text-center">{{ r.statut ? 'Actif' : 'Désactivé' }}</td>
                                </tr>
                                <tr v-if="!roles || roles.length === 0">
                                    <td colspan="3" class="p-4 text-center text-gray-400">Aucun rôle global.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Périodicités par défaut -->
                <div v-if="activeSection === 'overview' || activeSection === 'periodicites'" class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-base font-bold text-gray-900">Périodicités de cotisations par défaut</h3>
                        <button type="button" @click="openCreate('periodicites')" class="px-4 py-2 rounded-lg bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm">Ajouter</button>
                    </div>
                    <div class="overflow-x-auto border border-gray-100 rounded-xl">
                        <table class="w-full min-w-[680px] text-left text-xs text-gray-700">
                            <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                                <tr>
                                    <th class="p-3">Code</th>
                                    <th class="p-3">Description</th>
                                    <th class="p-3">Durée</th>
                                    <th class="p-3 text-center">État</th>
                                    <th class="p-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="p in periodicites" :key="p.id">
                                    <td class="p-3 font-mono font-semibold">{{ p.code_periodicite }}</td>
                                    <td class="p-3">{{ p.description }}</td>
                                    <td class="p-3">{{ p.duree_jours }} jours<span v-if="p.duree_mois"> · {{ p.duree_mois }} mois</span></td>
                                    <td class="p-3 text-center">
                                        <span :class="p.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'" class="px-2 py-0.5 rounded-full text-[10px] font-bold">
                                            {{ p.actif ? 'Active' : 'Désactivée' }}
                                        </span>
                                    </td>
                                    <td class="p-3 text-right whitespace-nowrap">
                                        <button type="button" @click="openEdit('periodicites', p)" class="px-2 py-1 text-[10px] font-bold rounded-lg border border-gray-300 hover:bg-white">Modifier</button>
                                        <button
                                            type="button"
                                            @click="toggle('periodicites', p)"
                                            :class="p.actif
                                                ? 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100'
                                                : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'"
                                            class="ml-1 px-2 py-1 text-[10px] font-bold rounded-lg border transition-colors duration-150 cursor-pointer"
                                        >
                                            {{ p.actif ? 'Désactiver' : 'Activer' }}
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="!periodicites || periodicites.length === 0">
                                    <td colspan="5" class="p-4 text-center text-gray-400">Aucune périodicité globale.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Statuts Membres par défaut -->
                <div v-if="activeSection === 'overview' || activeSection === 'statuts-membres'" class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-base font-bold text-gray-900">Statuts des Membres par défaut</h3>
                        <button type="button" @click="openCreate('statuts-membres')" class="px-4 py-2 rounded-lg bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm">Ajouter</button>
                    </div>
                    <div class="overflow-x-auto border border-gray-100 rounded-xl">
                        <table class="w-full min-w-[620px] text-left text-xs text-gray-700">
                            <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                                <tr>
                                    <th class="p-3">Code</th>
                                    <th class="p-3">Description</th>
                                    <th class="p-3 text-center">État</th>
                                    <th class="p-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="sm in statutsMembres" :key="sm.id">
                                    <td class="p-3 font-mono font-semibold">{{ sm.code_statut }}</td>
                                    <td class="p-3">{{ sm.description_statut }}</td>
                                    <td class="p-3 text-center">
                                        <span :class="sm.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'" class="px-2 py-0.5 rounded-full text-[10px] font-bold">
                                            {{ sm.actif ? 'Actif' : 'Désactivé' }}
                                        </span>
                                    </td>
                                    <td class="p-3 text-right whitespace-nowrap">
                                        <button type="button" @click="openEdit('statuts-membres', sm)" class="px-2 py-1 text-[10px] font-bold rounded-lg border border-gray-300 hover:bg-white">Modifier</button>
                                        <button
                                            type="button"
                                            @click="toggle('statuts-membres', sm)"
                                            :class="sm.actif
                                                ? 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100'
                                                : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'"
                                            class="ml-1 px-2 py-1 text-[10px] font-bold rounded-lg border transition-colors duration-150 cursor-pointer"
                                        >
                                            {{ sm.actif ? 'Désactiver' : 'Activer' }}
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="!statutsMembres || statutsMembres.length === 0">
                                    <td colspan="4" class="p-4 text-center text-gray-400">Aucun statut membre global.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Statuts Utilisateurs par défaut -->
                <div v-if="activeSection === 'overview' || activeSection === 'statuts-utilisateurs'" class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-base font-bold text-gray-900">Statuts des Utilisateurs par défaut</h3>
                        <button type="button" @click="openCreate('statuts-utilisateurs')" class="px-4 py-2 rounded-lg bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm">Ajouter</button>
                    </div>
                    <div class="overflow-x-auto border border-gray-100 rounded-xl">
                        <table class="w-full min-w-[620px] text-left text-xs text-gray-700">
                            <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                                <tr>
                                    <th class="p-3">Code</th>
                                    <th class="p-3">Description</th>
                                    <th class="p-3 text-center">État</th>
                                    <th class="p-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="su in statutsUsers" :key="su.id">
                                    <td class="p-3 font-mono font-semibold">{{ su.code_statut }}</td>
                                    <td class="p-3">{{ su.description_statut }}</td>
                                    <td class="p-3 text-center">
                                        <span :class="su.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'" class="px-2 py-0.5 rounded-full text-[10px] font-bold">
                                            {{ su.actif ? 'Actif' : 'Désactivé' }}
                                        </span>
                                    </td>
                                    <td class="p-3 text-right whitespace-nowrap">
                                        <button type="button" @click="openEdit('statuts-utilisateurs', su)" class="px-2 py-1 text-[10px] font-bold rounded-lg border border-gray-300 hover:bg-white">Modifier</button>
                                        <button
                                            type="button"
                                            @click="toggle('statuts-utilisateurs', su)"
                                            :class="su.actif
                                                ? 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100'
                                                : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'"
                                            class="ml-1 px-2 py-1 text-[10px] font-bold rounded-lg border transition-colors duration-150 cursor-pointer"
                                        >
                                            {{ su.actif ? 'Désactiver' : 'Activer' }}
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="!statutsUsers || statutsUsers.length === 0">
                                    <td colspan="4" class="p-4 text-center text-gray-400">Aucun statut utilisateur global.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Devises par défaut -->
                <div v-if="activeSection === 'overview'" class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <h3 class="text-base font-bold text-gray-900">Devises monétaires par défaut</h3>
                    <div class="overflow-x-auto border border-gray-100 rounded-xl">
                        <table class="w-full min-w-[360px] text-left text-xs text-gray-700">
                            <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                                <tr>
                                    <th class="p-3">Code</th>
                                    <th class="p-3">Devise</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="d in devises" :key="d.id">
                                    <td class="p-3 font-mono font-semibold">{{ d.code_devise }}</td>
                                    <td class="p-3">{{ d.nom_devise }}</td>
                                </tr>
                                <tr v-if="!devises || devises.length === 0">
                                    <td colspan="2" class="p-4 text-center text-gray-400">Aucune devise globale.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div v-if="activeSection === 'penalites'" class="md:col-span-2 bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="p-6 pb-0">
                            <h3 class="text-base font-bold text-gray-900">Catalogue global des pénalités</h3>
                            <p class="text-xs text-gray-500 mt-1">Catalogue des actions, conditions et modes d’application proposés par la plateforme.</p>
                        </div>
                        <button type="button" @click="openCreate('penalites')" class="mx-6 mt-4 sm:mt-0 px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm transition-all">+ Nouveau paramètre</button>
                    </div>
                    <div class="mt-5 flex flex-wrap items-center gap-2 border-b border-gray-200 px-6">
                        <button
                            v-for="category in penaltyCategories"
                            :key="category.value"
                            type="button"
                            @click="activePenaltyCategory = category.value"
                            :class="[
                                'px-4 py-2.5 text-xs font-bold border-b-2 transition-colors cursor-pointer',
                                activePenaltyCategory === category.value
                                    ? 'border-[#1B6B4A] text-[#1B6B4A]'
                                    : 'border-transparent text-gray-500 hover:text-gray-800'
                            ]"
                        >
                            {{ category.label }}
                            <span class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] bg-gray-100 text-gray-600">
                                {{ penaltyItems(category.value).length }}
                            </span>
                        </button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[900px] text-left text-xs text-gray-700">
                            <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                                <tr>
                                    <th class="p-3.5">Code / Nom</th>
                                    <th class="p-3.5">Description</th>
                                    <th class="p-3.5">Portée</th>
                                    <th class="p-3.5 text-center">Automatique</th>
                                    <th class="p-3.5 text-center">Manuelle</th>
                                    <th class="p-3.5 text-center">Statut</th>
                                    <th class="p-3.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 font-medium">
                                <tr v-for="item in penaltyItems(activePenaltyCategory)" :key="item.id" class="hover:bg-gray-50/60">
                                    <td class="p-3.5">
                                        <p class="font-mono font-bold text-gray-900">{{ item.code }}</p>
                                        <p class="text-[11px] text-gray-500">{{ item.nom }}</p>
                                    </td>
                                    <td class="p-3.5 max-w-sm">
                                        <p class="text-gray-600">{{ item.description || '—' }}</p>
                                        <p v-if="item.unite_valeur" class="text-[10px] text-gray-400 mt-0.5">Unité : {{ item.unite_valeur }}</p>
                                    </td>
                                    <td class="p-3.5">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">Plateforme</span>
                                    </td>
                                    <td class="p-3.5 text-center">
                                        <span :class="item.autorise_automatique ? 'text-emerald-600' : 'text-gray-300'">{{ item.autorise_automatique ? 'Oui' : 'Non' }}</span>
                                    </td>
                                    <td class="p-3.5 text-center">
                                        <span :class="item.autorise_manuelle ? 'text-emerald-600' : 'text-gray-300'">{{ item.autorise_manuelle ? 'Oui' : 'Non' }}</span>
                                    </td>
                                    <td class="p-3.5 text-center">
                                        <span :class="[
                                            'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                            item.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                        ]">{{ item.actif ? 'Actif' : 'Inactif' }}</span>
                                    </td>
                                    <td class="p-3.5 text-right whitespace-nowrap space-x-2">
                                        <button type="button" @click="openEdit('penalites', item)" class="px-2.5 py-1 rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-50 text-xs font-bold">Modifier</button>
                                        <button
                                            type="button"
                                            @click="toggle('penalites', item)"
                                            :class="item.actif
                                                ? 'bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-100'
                                                : 'bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100'"
                                            class="px-2.5 py-1 rounded-lg text-xs font-bold transition-colors duration-150 cursor-pointer"
                                        >{{ item.actif ? 'Désactiver' : 'Activer' }}</button>
                                    </td>
                                </tr>
                                <tr v-if="penaltyItems(activePenaltyCategory).length === 0">
                                    <td colspan="7" class="p-10 text-center text-gray-400">Aucun paramètre dans cette catégorie.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div v-if="editor.show" class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" @click.self="closeEditor">
            <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl space-y-4 max-h-[90vh] overflow-y-auto">
                <h2 class="text-base font-bold text-gray-900">{{ editor.item ? 'Modifier le paramètre global' : 'Ajouter un paramètre global' }}</h2>
                <form @submit.prevent="submitEditor" class="space-y-3">
                    <div v-if="editor.kind === 'penalites'">
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Catégorie</label>
                        <select v-model="form.categorie" :disabled="!!editor.item" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs disabled:bg-gray-100">
                            <option value="action">Action</option>
                            <option value="condition">Condition</option>
                            <option value="mode">Mode</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Code {{ editor.item ? '(non modifiable)' : '*' }}</label>
                        <input v-model="form.code" :disabled="!!editor.item" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs font-mono disabled:bg-gray-100" />
                        <p v-if="form.errors.code || form.errors.code_statut || form.errors.code_periodicite" class="text-xs text-red-600 mt-1">{{ form.errors.code || form.errors.code_statut || form.errors.code_periodicite }}</p>
                    </div>
                    <div v-if="editor.kind === 'penalites'">
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Nom *</label>
                        <input v-model="form.nom" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs" />
                        <p v-if="form.errors.nom" class="text-xs text-red-600 mt-1">{{ form.errors.nom }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">{{ editor.kind === 'penalites' ? 'Description' : 'Libellé' }} *</label>
                        <input v-if="editor.kind === 'statuts-membres' || editor.kind === 'statuts-utilisateurs'" v-model="form.description_statut" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs" />
                        <textarea v-else v-model="form.description" :required="editor.kind !== 'penalites'" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs"></textarea>
                        <p v-if="form.errors.description || form.errors.description_statut" class="text-xs text-red-600 mt-1">{{ form.errors.description || form.errors.description_statut }}</p>
                    </div>
                    <div v-if="editor.kind === 'periodicites'" class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Durée en jours *</label>
                            <input v-model="form.duree_jours" type="number" min="1" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs" />
                            <p v-if="form.errors.duree_jours" class="text-xs text-red-600 mt-1">{{ form.errors.duree_jours }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Durée en mois</label>
                            <input v-model="form.duree_mois" type="number" min="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs" />
                        </div>
                    </div>
                    <div v-if="editor.kind === 'penalites'" class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Unité de valeur</label>
                            <input v-model="form.unite_valeur" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs" placeholder="Ex. FCFA, %, jours" />
                        </div>
                        <label class="flex items-center gap-2 text-xs text-gray-700">
                            <input v-model="form.autorise_automatique" type="checkbox" class="rounded" />
                            Autorisé en application automatique
                        </label>
                        <label class="flex items-center gap-2 text-xs text-gray-700">
                            <input v-model="form.autorise_manuelle" type="checkbox" class="rounded" />
                            Autorisé en application manuelle
                        </label>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="closeEditor" class="px-4 py-2 border border-gray-300 rounded-lg text-xs font-semibold">Annuler</button>
                        <button type="submit" :disabled="form.processing" class="px-4 py-2 bg-[#1B6B4A] text-white rounded-lg text-xs font-bold disabled:opacity-50">
                            {{ form.processing ? 'Enregistrement...' : 'Enregistrer' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <ConfirmModal :show="confirmState.show" :title="confirmState.title" :message="confirmState.message" :confirm-text="confirmState.confirmText" :is-danger="confirmState.isDanger" @confirm="confirmAction" @cancel="confirmState.show = false" />
    </SuperAdminLayout>
</template>

<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3'
import { ref } from 'vue'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'

const confirmState = ref({ show: false, title: '', message: '', confirmText: 'Confirmer', isDanger: false, action: null })
const editor = ref({ show: false, kind: null, item: null })
const page = usePage()
const penaltyCategories = [
    { value: 'action', label: 'Actions' },
    { value: 'condition', label: 'Conditions' },
    { value: 'mode', label: 'Modes' },
]
const activePenaltyCategory = ref('action')
const sectionTitles = {
    overview: 'Paramètres Globaux de la Plateforme',
    penalites: 'Catalogue global des pénalités',
    'statuts-membres': 'Statuts des membres',
    'statuts-utilisateurs': 'Statuts des utilisateurs',
    periodicites: 'Périodicités de cotisations',
}
const form = useForm({
    code: '',
    code_statut: '',
    code_periodicite: '',
    description_statut: '',
    description: '',
    nom: '',
    duree_jours: 1,
    duree_mois: 0,
    categorie: 'action',
    unite_valeur: '',
    autorise_automatique: false,
    autorise_manuelle: true,
})

defineProps({
    roles: Array,
    permissions: Array,
    statutsMembres: Array,
    statutsUsers: Array,
    periodicites: Array,
    devises: Array,
    parametresPenalites: Array,
    activeSection: { type: String, default: 'overview' },
})

function askConfirm({ title, message, confirmText = 'Confirmer', isDanger = false, action }) {
    confirmState.value = { show: true, title, message, confirmText, isDanger, action }
}

function confirmAction() {
    const action = confirmState.value.action
    confirmState.value.show = false
    if (action) action()
}

function openCreate(kind) {
    form.reset()
    form.clearErrors()
    if (kind === 'penalites') {
        form.categorie = activePenaltyCategory.value
    }
    editor.value = { show: true, kind, item: null }
}

function openEdit(kind, item) {
    form.clearErrors()
    form.code = item.code_statut || item.code_periodicite || item.code || ''
    form.code_statut = item.code_statut || ''
    form.code_periodicite = item.code_periodicite || ''
    form.description_statut = item.description_statut || ''
    form.description = item.description || ''
    form.nom = item.nom || ''
    form.duree_jours = item.duree_jours ?? 1
    form.duree_mois = item.duree_mois ?? 0
    form.categorie = item.categorie || 'action'
    form.unite_valeur = item.unite_valeur || ''
    form.autorise_automatique = !!item.autorise_automatique
    form.autorise_manuelle = !!item.autorise_manuelle
    editor.value = { show: true, kind, item }
}

function closeEditor() {
    editor.value.show = false
    form.clearErrors()
}

function submitEditor() {
    const base = `/super-admin/parametres/${editor.value.kind}`
    const url = editor.value.item ? `${base}/${editor.value.item.id}` : base

    form.transform((data) => {
        const payload = { ...data }
        if (editor.value.kind === 'statuts-membres' || editor.value.kind === 'statuts-utilisateurs') {
            payload.code_statut = data.code
        } else if (editor.value.kind === 'periodicites') {
            payload.code_periodicite = data.code
        }
        delete payload.code

        return payload
    })
    form.post(url, {
        preserveScroll: true,
        onSuccess: closeEditor,
    })
}

function penaltyItems(category) {
    return (page.props.parametresPenalites || []).filter((item) => item.categorie === category)
}

function toggle(type, item) {
    const label = item.code_periodicite || item.code_statut || item.nom_statut || item.nom_devise || item.nom || item.id
    askConfirm({
        title: 'Changer le statut',
        message: `Changer le statut de « ${label} » ?`,
        confirmText: 'Confirmer',
        isDanger: false,
        action: () => router.post(`/super-admin/parametres/${type}/${item.id}/toggle`, {}, { preserveScroll: true }),
    })
}
</script>
