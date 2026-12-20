<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Paramètres de Pénalités</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Catalogue des actions, conditions et modes d'application. Les paramètres globaux sont fournis par la plateforme ;
                        vous pouvez créer vos propres paramètres pour votre association.
                    </p>
                </div>

                <button
                    v-if="can('creer_parametre_penalite')"
                    type="button"
                    @click="openCreate()"
                    class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm transition-all"
                >
                    + Nouveau paramètre
                </button>
            </div>

            <!-- Onglets -->
            <div class="flex flex-wrap items-center gap-2 border-b border-gray-200">
                <button
                    v-for="tab in tabs"
                    :key="tab.value"
                    type="button"
                    @click="activeTab = tab.value"
                    :class="[
                        'px-4 py-2.5 text-xs font-bold border-b-2 transition-colors cursor-pointer',
                        activeTab === tab.value
                            ? 'border-[#1B6B4A] text-[#1B6B4A]'
                            : 'border-transparent text-gray-500 hover:text-gray-800'
                    ]"
                >
                    {{ tab.label }}
                    <span class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] bg-gray-100 text-gray-600">
                        {{ parametresParCategorie(tab.value).length }}
                    </span>
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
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
                            <tr v-for="p in parametresParCategorie(activeTab)" :key="p.id" class="hover:bg-gray-50/60">
                                <td class="p-3.5">
                                    <p class="font-mono font-bold text-gray-900">{{ p.code }}</p>
                                    <p class="text-[11px] text-gray-500">{{ p.nom }}</p>
                                </td>
                                <td class="p-3.5 max-w-sm">
                                    <p class="text-gray-600">{{ p.description || '—' }}</p>
                                    <p v-if="p.unite_valeur" class="text-[10px] text-gray-400 mt-0.5">
                                        Unité : {{ p.unite_valeur }}
                                    </p>
                                </td>
                                <td class="p-3.5">
                                    <span
                                        :class="[
                                            'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                            p.est_global ? 'bg-slate-100 text-slate-700' : 'bg-emerald-100 text-emerald-800'
                                        ]"
                                    >
                                        {{ p.est_global ? 'Global' : 'Association' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="p.autorise_automatique ? 'text-emerald-600' : 'text-gray-300'">
                                        {{ p.autorise_automatique ? 'Oui' : 'Non' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="p.autorise_manuelle ? 'text-emerald-600' : 'text-gray-300'">
                                        {{ p.autorise_manuelle ? 'Oui' : 'Non' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span
                                        :class="[
                                            'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                            p.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                        ]"
                                    >
                                        {{ p.actif ? 'Actif' : 'Inactif' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-right whitespace-nowrap space-x-2">
                                    <button
                                        type="button"
                                        @click="detailParametre = p"
                                        class="px-2.5 py-1 rounded-lg border border-[#1B6B4A]/30 text-[#1B6B4A] hover:bg-emerald-50 text-xs font-bold cursor-pointer"
                                    >
                                        Détail
                                    </button>
                                    <template v-if="!p.est_global">
                                        <button
                                            v-if="can('modifier_parametre_penalite')"
                                            type="button"
                                            @click="openEdit(p)"
                                            class="px-2.5 py-1 rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-50 text-xs font-bold cursor-pointer"
                                        >
                                            Modifier
                                        </button>
                                        <button
                                            v-if="p.actif ? can('desactiver_parametre_penalite') : can('activer_parametre_penalite')"
                                            type="button"
                                            @click="toggle(p)"
                                            class="px-2.5 py-1 rounded-lg text-xs font-bold cursor-pointer"
                                            :class="p.actif
                                                ? 'bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-100'
                                                : 'bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100'"
                                        >
                                            {{ p.actif ? 'Désactiver' : 'Activer' }}
                                        </button>
                                        <button
                                            v-if="can('supprimer_parametre_penalite')"
                                            type="button"
                                            @click="supprimer(p)"
                                            class="px-2.5 py-1 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 text-xs font-bold cursor-pointer"
                                        >
                                            Supprimer
                                        </button>
                                        <span v-if="!peutAgir(p)" class="text-[10px] text-gray-400">
                                            Action non autorisée
                                        </span>
                                    </template>
                                    <template v-else>
                                        <button
                                            v-if="can('creer_parametre_penalite') || can('modifier_parametre_penalite')"
                                            type="button"
                                            @click="personnaliser(p)"
                                            class="px-2.5 py-1 rounded-lg border border-[#1B6B4A]/30 text-[#1B6B4A] hover:bg-emerald-50 text-xs font-bold cursor-pointer"
                                        >
                                            Personnaliser
                                        </button>
                                        <span v-else class="text-[10px] text-gray-400">Lecture seule</span>
                                    </template>
                                </td>
                            </tr>
                            <tr v-if="parametresParCategorie(activeTab).length === 0">
                                <td colspan="7" class="p-10 text-center text-gray-400">
                                    Aucun paramètre dans cette catégorie.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-if="detailParametre" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4" @click.self="detailParametre = null">
                <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 space-y-4">
                    <div class="flex items-start justify-between gap-4 pb-3 border-b border-gray-100">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">{{ detailParametre.nom }}</h3>
                            <p class="text-xs text-gray-500 mt-1">{{ detailParametre.code }}</p>
                        </div>
                        <button type="button" @click="detailParametre = null" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                    </div>
                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                        <div>
                            <dt class="text-gray-500">Catégorie</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ tabs.find((tab) => tab.value === detailParametre.categorie)?.label || detailParametre.categorie }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Unité de valeur</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ detailParametre.unite_valeur || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Portée</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ detailParametre.est_global ? 'Global' : 'Association' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Statut</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ detailParametre.actif ? 'Actif' : 'Inactif' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Application automatique</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ detailParametre.autorise_automatique ? 'Autorisée' : 'Non autorisée' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Application manuelle</dt>
                            <dd class="font-semibold text-gray-900 mt-1">{{ detailParametre.autorise_manuelle ? 'Autorisée' : 'Non autorisée' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-gray-500">Description</dt>
                            <dd class="font-semibold text-gray-900 mt-1 whitespace-pre-wrap">{{ detailParametre.description || 'Aucune description.' }}</dd>
                        </div>
                    </dl>
                    <div class="flex justify-end pt-3 border-t border-gray-100">
                        <button type="button" @click="detailParametre = null" class="px-4 py-2 rounded-lg bg-gray-100 text-gray-700 text-xs font-semibold hover:bg-gray-200">
                            Fermer
                        </button>
                    </div>
                </div>
            </div>

            <!-- MODAL -->
            <div v-if="showModal" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 space-y-4 max-h-[90vh] overflow-y-auto">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">
                            {{ editing ? 'Modifier le paramètre' : 'Nouveau paramètre' }}
                        </h3>
                        <button @click="showModal = false" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                    </div>

                    <form @submit.prevent="submit" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Catégorie</label>
                            <select v-model="form.categorie" class="w-full px-3 py-2 border rounded-lg text-xs bg-white">
                                <option v-for="tab in tabs" :key="tab.value" :value="tab.value">{{ tab.label }}</option>
                            </select>
                            <p v-if="form.errors.categorie" class="text-[11px] text-red-600 mt-1">{{ form.errors.categorie }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Code</label>
                            <input
                                v-model="form.code"
                                type="text"
                                required
                                placeholder="EX: AMENDE_SPECIALE"
                                class="w-full px-3 py-2 border rounded-lg text-xs font-mono uppercase"
                            />
                            <p class="text-[10px] text-gray-400 mt-1">Majuscules, chiffres et underscores uniquement.</p>
                            <p v-if="form.errors.code" class="text-[11px] text-red-600 mt-1">{{ form.errors.code }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nom</label>
                            <input v-model="form.nom" type="text" required placeholder="Ex: Amende spéciale" class="w-full px-3 py-2 border rounded-lg text-xs" />
                            <p v-if="form.errors.nom" class="text-[11px] text-red-600 mt-1">{{ form.errors.nom }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Description</label>
                            <textarea v-model="form.description" rows="2" class="w-full px-3 py-2 border rounded-lg text-xs"></textarea>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Unité de valeur</label>
                            <input v-model="form.unite_valeur" type="text" placeholder="FCFA, %, jours, nombre..." class="w-full px-3 py-2 border rounded-lg text-xs" />
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="flex items-center gap-2 text-xs font-semibold text-gray-700">
                                <input v-model="form.autorise_automatique" type="checkbox" class="rounded" />
                                Application automatique
                            </label>
                            <label class="flex items-center gap-2 text-xs font-semibold text-gray-700">
                                <input v-model="form.autorise_manuelle" type="checkbox" class="rounded" />
                                Application manuelle
                            </label>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                            <button type="button" @click="showModal = false" class="px-4 py-2 border rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                Annuler
                            </button>
                            <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-lg disabled:opacity-60">
                                {{ editing ? 'Mettre à jour' : 'Créer le paramètre' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <ConfirmModal :show="confirmState.show" :title="confirmState.title" :message="confirmState.message" :confirm-text="confirmState.confirmText" :is-danger="confirmState.isDanger" @confirm="confirmAction" @cancel="confirmState.show = false" />
    </AppLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { router, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'

const props = defineProps({
    parametres: { type: Array, default: () => [] },
})
const page = usePage()

const tabs = [
    { value: 'action', label: 'Actions' },
    { value: 'condition', label: 'Conditions' },
    { value: 'mode', label: 'Modes' },
]

const activeTab = ref('action')
const showModal = ref(false)
const detailParametre = ref(null)
const confirmState = ref({ show:false,title:'',message:'',confirmText:'Confirmer',isDanger:false,action:null })
function askConfirm({title,message,confirmText='Confirmer',isDanger=false,action}){ confirmState.value={show:true,title,message,confirmText,isDanger,action} }
function confirmAction(){ const action=confirmState.value.action; confirmState.value.show=false; if(action) action() }
const editing = ref(null)

function can(permission) {
    const user = page.props.auth?.user
    if (!user) return false
    if (user.is_association_admin || user.is_super_admin) return true
    return !!user.permissions?.[permission]
}

function peutAgir(parametre) {
    return can('modifier_parametre_penalite')
        || (parametre.actif ? can('desactiver_parametre_penalite') : can('activer_parametre_penalite'))
        || can('supprimer_parametre_penalite')
}

const form = useForm({
    categorie: 'action',
    code: '',
    nom: '',
    description: '',
    unite_valeur: '',
    autorise_automatique: false,
    autorise_manuelle: true,
})

function parametresParCategorie(categorie) {
    return props.parametres.filter((p) => p.categorie === categorie)
}

function resetForm() {
    form.clearErrors()
    form.categorie = activeTab.value
    form.code = ''
    form.nom = ''
    form.description = ''
    form.unite_valeur = ''
    form.autorise_automatique = false
    form.autorise_manuelle = true
}

function openCreate() {
    editing.value = null
    resetForm()
    showModal.value = true
}

function openEdit(parametre) {
    editing.value = parametre
    form.clearErrors()
    form.categorie = parametre.categorie
    form.code = parametre.code
    form.nom = parametre.nom
    form.description = parametre.description || ''
    form.unite_valeur = parametre.unite_valeur || ''
    form.autorise_automatique = !!parametre.autorise_automatique
    form.autorise_manuelle = !!parametre.autorise_manuelle
    showModal.value = true
}

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false
            editing.value = null
            resetForm()
        },
    }

    if (editing.value) {
        form.post(`/administration/parametres-penalites/${editing.value.id}`, options)
    } else {
        form.post('/administration/parametres-penalites', options)
    }
}

function toggle(parametre) {
    router.post(`/administration/parametres-penalites/${parametre.id}/toggle`, {}, { preserveScroll: true })
}

function personnaliser(parametre) {
    router.post(`/administration/parametres-penalites/${parametre.id}/personnaliser`, {}, { preserveScroll: true })
}

function supprimer(parametre) {
    const label = parametre.nom || 'cet élément'
    askConfirm({
        title: 'Confirmer la suppression',
        message: `Supprimer « ${label} » ?`,
        confirmText: 'Supprimer',
        isDanger: true,
        action: () => router.post(`/administration/parametres-penalites/${parametre.id}/supprimer`, {}, { preserveScroll: true }),
    })
}
</script>
