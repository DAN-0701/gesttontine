<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Statuts des Membres</h1>
                    <p class="text-xs text-gray-500 mt-1">Gérez les statuts des membres. Les statuts de base sont fournis par la plateforme : vous pouvez les activer/désactiver pour votre association, et créer vos propres statuts personnalisés.</p>
                </div>

                <button
                    v-if="can('creer_statut_membre')"
                    type="button"
                    @click="openAjouter"
                    class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs transition-colors cursor-pointer whitespace-nowrap"
                >
                    + Ajouter un statut
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="searchStatut"
                            type="text"
                            placeholder="Rechercher un statut par code ou description..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="statutFilter" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">Tous les statuts</option>
                        <option value="actif">Actif</option>
                        <option value="inactif">Désactivé</option>
                    </select>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Code Statut</th>
                                <th class="p-3.5">Description</th>
                                <th class="p-3.5">Origine</th>
                                <th class="p-3.5 text-center">Statut</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="s in filteredStatuts" :key="s.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-bold text-gray-900 capitalize">{{ s.code_statut }}</td>
                                <td class="p-3.5">{{ s.description_statut }}</td>
                                <td class="p-3.5">
                                    <div class="flex flex-col items-start gap-1">
                                        <span :class="[
                                            'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                            (!s.est_global ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-700')
                                        ]">
                                            {{ (s.est_global ? 'Base plateforme' : 'Personnalisé (association)') }}
                                        </span>
                                        <span v-if="s.est_global" class="text-[10px] text-gray-400">
                                            <span v-if="s.global_actif === false">Désactivé par la plateforme (indisponible)</span>
                                            <span v-else>Géré par la plateforme (activable/désactivable pour votre association)</span>
                                        </span>
                                        <span v-if="s.est_global && s.personnalise" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-violet-100 text-violet-800">Personnalisé pour cette association</span>
                                    </div>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        s.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ s.actif ? 'Actif' : 'Désactivé' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-right">
                                    <div v-if="can('modifier_statut_membre')" class="inline-flex items-center gap-2">
                                        <button
                                            v-if="s.peut_modifier"
                                            type="button"
                                            @click="openModifier(s)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                        >
                                            Modifier
                                        </button>
                                        <button
                                            v-else-if="s.est_global && s.global_actif !== false && can('modifier_statut_membre')"
                                            type="button"
                                            @click="openModifier(s)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-[#1B6B4A]/30 text-[#1B6B4A] hover:bg-emerald-50 cursor-pointer"
                                        >
                                            Personnaliser
                                        </button>
                                        <button
                                            type="button"
                                            @click="toggleStatut(s)"
                                            :disabled="s.global_actif === false"
                                            :class="s.global_actif === false ? 'opacity-50 cursor-not-allowed' : 'hover:bg-gray-50 cursor-pointer'"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200"
                                        >
                                            {{ s.actif ? 'Désactiver' : 'Activer' }}
                                        </button>
                                    </div>
                                    <span v-else class="text-[10px] text-gray-400">Action non autorisée</span>
                                </td>
                            </tr>
                            <tr v-if="filteredStatuts.length === 0">
                                <td colspan="5" class="p-8 text-center text-gray-400">Aucun statut disponible.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- SECTION 2 : Catégories de Membres -->
            <div class="pt-4 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h2 class="text-xl font-black text-gray-900">Catégories de Membres</h2>
                        <p class="text-xs text-gray-500 mt-1">Définissez la position ou le profil des membres (ex. VIP, Standard, Membre d'honneur) indépendamment de leur statut d'accès.</p>
                    </div>

                    <button
                        v-if="can('creer_statut_membre')"
                        type="button"
                        @click="openAjouterCategorie"
                        class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs transition-colors cursor-pointer whitespace-nowrap"
                    >
                        + Ajouter une catégorie
                    </button>
                </div>

                <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                    <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                        <div class="relative flex-1">
                            <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input
                                v-model="searchCategorie"
                                type="text"
                                placeholder="Rechercher une catégorie par code, nom ou description..."
                                class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            />
                        </div>
                        <select v-model="categorieStatutFilter" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                            <option value="all">Tous les statuts</option>
                            <option value="actif">Actif</option>
                            <option value="inactif">Désactivé</option>
                        </select>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs text-gray-700">
                            <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                                <tr>
                                    <th class="p-3.5">Code</th>
                                    <th class="p-3.5">Nom</th>
                                    <th class="p-3.5">Description</th>
                                    <th class="p-3.5">Origine</th>
                                    <th class="p-3.5 text-center">Statut</th>
                                    <th class="p-3.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 font-medium">
                                <tr v-for="c in filteredCategories" :key="c.id" class="hover:bg-gray-50">
                                    <td class="p-3.5 font-mono text-gray-600">{{ c.code_categorie }}</td>
                                    <td class="p-3.5 font-bold text-gray-900">{{ c.nom }}</td>
                                    <td class="p-3.5">{{ c.description || '—' }}</td>
                                    <td class="p-3.5">
                                        <span :class="[
                                            'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                            (!c.est_global ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-700')
                                        ]">
                                            {{ c.est_global ? 'Base plateforme' : 'Personnalisé (association)' }}
                                        </span>
                                    </td>
                                    <td class="p-3.5 text-center">
                                        <span :class="[
                                            'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                            c.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                        ]">
                                            {{ c.actif ? 'Actif' : 'Désactivé' }}
                                        </span>
                                    </td>
                                    <td class="p-3.5 text-right">
                                        <div v-if="can('modifier_statut_membre')" class="inline-flex items-center gap-2">
                                            <button
                                                v-if="c.peut_modifier"
                                                type="button"
                                                @click="openModifierCategorie(c)"
                                                class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                            >
                                                Modifier
                                            </button>
                                            <button
                                                v-else-if="c.est_global && c.global_actif !== false"
                                                type="button"
                                                @click="openModifierCategorie(c)"
                                                class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-[#1B6B4A]/30 text-[#1B6B4A] hover:bg-emerald-50 cursor-pointer"
                                            >
                                                Personnaliser
                                            </button>
                                            <button
                                                type="button"
                                                @click="toggleCategorie(c)"
                                                :disabled="c.global_actif === false"
                                                :class="c.global_actif === false ? 'opacity-50 cursor-not-allowed' : 'hover:bg-gray-50 cursor-pointer'"
                                                class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200"
                                            >
                                                {{ c.actif ? 'Désactiver' : 'Activer' }}
                                            </button>
                                        </div>
                                        <span v-else class="text-[10px] text-gray-400">Action non autorisée</span>
                                    </td>
                                </tr>
                                <tr v-if="!categories || categories.length === 0">
                                    <td colspan="6" class="p-8 text-center text-gray-400">Aucune catégorie configurée.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Formulaire modal Catégorie : Ajouter / Modifier -->
        <div
            v-if="showCategorieModal"
            class="fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="fermerCategorieModal"
        >
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h2 class="text-base font-bold text-gray-900">
                        {{ categorieEnEdition ? 'Modifier la catégorie' : 'Ajouter une catégorie' }}
                    </h2>
                    <button type="button" @click="fermerCategorieModal" class="text-gray-400 hover:text-gray-600 text-xl leading-none cursor-pointer">
                        &times;
                    </button>
                </div>

                <form @submit.prevent="soumettreCategorie" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Code catégorie *</label>
                        <input
                            v-model="categorieForm.code_categorie"
                            type="text"
                            required
                            :disabled="categorieEnEdition?.est_global"
                            placeholder="Ex : vip"
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] disabled:bg-gray-100"
                        />
                        <p v-if="categorieForm.errors.code_categorie" class="text-xs text-red-600 mt-1">{{ categorieForm.errors.code_categorie }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Nom affiché *</label>
                        <input
                            v-model="categorieForm.nom"
                            type="text"
                            required
                            placeholder="Ex : VIP"
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="categorieForm.errors.nom" class="text-xs text-red-600 mt-1">{{ categorieForm.errors.nom }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Description</label>
                        <input
                            v-model="categorieForm.description"
                            type="text"
                            placeholder="Ex : Membre VIP à cotisation prioritaire"
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>

                    <div class="flex gap-3 pt-2">
                        <button
                            type="button"
                            @click="fermerCategorieModal"
                            class="flex-1 py-2.5 rounded-xl border border-gray-200 text-sm font-semibold text-gray-600 hover:bg-gray-50 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="categorieForm.processing"
                            class="flex-1 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-sm font-semibold disabled:opacity-50 cursor-pointer"
                        >
                            {{ categorieEnEdition ? 'Enregistrer' : 'Ajouter' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Formulaire modal : Ajouter / Modifier -->
        <div
            v-if="showModal"
            class="fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="fermerModal"
        >
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h2 class="text-base font-bold text-gray-900">
                        {{ statutEnEdition ? 'Modifier le statut' : 'Ajouter un statut' }}
                    </h2>
                    <button type="button" @click="fermerModal" class="text-gray-400 hover:text-gray-600 text-xl leading-none cursor-pointer">
                        &times;
                    </button>
                </div>

                <form @submit.prevent="soumettre" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Code du statut *</label>
                        <input
                            v-model="form.code_statut"
                            type="text"
                            required
                            placeholder="Ex : suspendu"
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="form.errors.code_statut" class="text-xs text-red-600 mt-1">{{ form.errors.code_statut }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Description *</label>
                        <input
                            v-model="form.description_statut"
                            type="text"
                            required
                            placeholder="Ex : Membre temporairement suspendu"
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="form.errors.description_statut" class="text-xs text-red-600 mt-1">{{ form.errors.description_statut }}</p>
                    </div>

                    <div class="flex gap-3 pt-2">
                        <button
                            type="button"
                            @click="fermerModal"
                            class="flex-1 py-2.5 rounded-xl border border-gray-200 text-sm font-semibold text-gray-600 hover:bg-gray-50 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="flex-1 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-sm font-semibold disabled:opacity-50 cursor-pointer"
                        >
                            {{ statutEnEdition ? 'Enregistrer' : 'Ajouter' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useForm, router, usePage } from '@inertiajs/vue3'
import { Search } from 'lucide-vue-next'
import AppLayout from '@/Layouts/AppLayout.vue'

const props = defineProps({
    statuts: Array,
    categories: {
        type: Array,
        default: () => [],
    },
})

const searchStatut = ref('')
const statutFilter = ref('all')
const searchCategorie = ref('')
const categorieStatutFilter = ref('all')

const filteredStatuts = computed(() => {
    const q = searchStatut.value.trim().toLowerCase()
    return (props.statuts || []).filter((s) => {
        const matchText = !q
            || (s.code_statut || '').toLowerCase().includes(q)
            || (s.description_statut || '').toLowerCase().includes(q)
        const matchStatut = statutFilter.value === 'all'
            || (statutFilter.value === 'actif' && s.actif)
            || (statutFilter.value === 'inactif' && !s.actif)
        return matchText && matchStatut
    })
})

const filteredCategories = computed(() => {
    const q = searchCategorie.value.trim().toLowerCase()
    return (props.categories || []).filter((c) => {
        const matchText = !q
            || (c.code_categorie || '').toLowerCase().includes(q)
            || (c.nom || '').toLowerCase().includes(q)
            || (c.description || '').toLowerCase().includes(q)
        const matchStatut = categorieStatutFilter.value === 'all'
            || (categorieStatutFilter.value === 'actif' && c.actif)
            || (categorieStatutFilter.value === 'inactif' && !c.actif)
        return matchText && matchStatut
    })
})

const page = usePage()

const showModal = ref(false)
const statutEnEdition = ref(null)
const showCategorieModal = ref(false)
const categorieEnEdition = ref(null)

const form = useForm({
    code_statut: '',
    description_statut: '',
})

const categorieForm = useForm({
    code_categorie: '',
    nom: '',
    description: '',
})

function can(permission) {
    const user = page.props.auth?.user
    if (!user) return false
    if (user.is_association_admin || user.is_super_admin) return true
    return !!user.permissions?.[permission]
}

function openAjouter() {
    statutEnEdition.value = null
    form.reset()
    form.clearErrors()
    showModal.value = true
}

function openModifier(statut) {
    statutEnEdition.value = statut
    form.clearErrors()
    form.code_statut = statut.code_statut
    form.description_statut = statut.description_statut
    showModal.value = true
}

function fermerModal() {
    showModal.value = false
    statutEnEdition.value = null
    form.reset()
    form.clearErrors()
}

function soumettre() {
    const options = {
        preserveScroll: true,
        onSuccess: () => fermerModal(),
    }

    if (statutEnEdition.value) {
        form.post(`/administration/statuts-membres/${statutEnEdition.value.id}`, options)
    } else {
        form.post('/administration/statuts-membres', options)
    }
}

function toggleStatut(s) {
    router.post(`/administration/statuts-membres/${s.id}/toggle`, {}, { preserveScroll: true })
}

function openAjouterCategorie() {
    categorieEnEdition.value = null
    categorieForm.reset()
    categorieForm.clearErrors()
    showCategorieModal.value = true
}

function openModifierCategorie(cat) {
    categorieEnEdition.value = cat
    categorieForm.clearErrors()
    categorieForm.code_categorie = cat.code_categorie
    categorieForm.nom = cat.nom
    categorieForm.description = cat.description || ''
    showCategorieModal.value = true
}

function fermerCategorieModal() {
    showCategorieModal.value = false
    categorieEnEdition.value = null
    categorieForm.reset()
    categorieForm.clearErrors()
}

function soumettreCategorie() {
    const options = {
        preserveScroll: true,
        onSuccess: () => fermerCategorieModal(),
    }

    if (categorieEnEdition.value) {
        categorieForm.post(`/administration/categories-membres/${categorieEnEdition.value.id}`, options)
    } else {
        categorieForm.post('/administration/categories-membres', options)
    }
}

function toggleCategorie(c) {
    router.post(`/administration/categories-membres/${c.id}/toggle`, {}, { preserveScroll: true })
}
</script>
