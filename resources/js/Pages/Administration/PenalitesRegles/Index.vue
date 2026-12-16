<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Règles de Pénalités</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Combinez une condition, une action et un mode d'application. Seul le retard de cotisation peut être appliqué automatiquement.
                    </p>
                </div>

                <button
                    type="button"
                    @click="openCreate()"
                    class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm transition-all"
                >
                    + Nouvelle règle
                </button>
            </div>

            <div class="grid md:grid-cols-2 gap-6">
                <div
                    v-for="r in regles"
                    :key="r.id"
                    class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-3"
                >
                    <div class="flex items-start justify-between gap-3 pb-2 border-b border-gray-100">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">{{ r.nom }}</h3>
                            <p class="text-[11px] text-gray-500 mt-0.5">{{ r.mode_parametre?.nom || 'Mode non défini' }}</p>
                        </div>
                        <span
                            :class="[
                                'px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0',
                                r.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600'
                            ]"
                        >
                            {{ r.actif ? 'Active' : 'Désactivée' }}
                        </span>
                    </div>

                    <p class="text-xs text-gray-600">{{ r.description || 'Règle de pénalité de l\'association.' }}</p>

                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <div class="p-2.5 rounded-lg bg-[#F5F5F0]">
                            <span class="text-gray-500 text-[10px]">Condition</span>
                            <p class="font-bold text-gray-900 mt-0.5">{{ r.condition_parametre?.nom || '—' }}</p>
                            <p v-if="r.seuil !== null && r.seuil !== undefined" class="text-[10px] text-gray-500">
                                Seuil : {{ r.seuil }} {{ r.condition_parametre?.unite_valeur || '' }}
                            </p>
                        </div>
                        <div class="p-2.5 rounded-lg bg-[#F5F5F0]">
                            <span class="text-gray-500 text-[10px]">Action & valeur</span>
                            <p class="font-bold text-gray-900 mt-0.5">{{ r.action_parametre?.nom || '—' }}</p>
                            <p class="text-[10px] text-gray-500">
                                {{ formatValeur(r) }} {{ r.action_parametre?.unite_valeur || '' }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                        <button
                            type="button"
                            @click="openEdit(r)"
                            class="px-2.5 py-1 rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-50 text-xs font-bold cursor-pointer"
                        >
                            Modifier
                        </button>
                        <button
                            type="button"
                            @click="toggle(r)"
                            class="px-2.5 py-1 rounded-lg text-xs font-bold cursor-pointer"
                            :class="r.actif
                                ? 'bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-100'
                                : 'bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100'"
                        >
                            {{ r.actif ? 'Désactiver' : 'Activer' }}
                        </button>
                        <button
                            type="button"
                            @click="supprimer(r)"
                            class="px-2.5 py-1 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 text-xs font-bold cursor-pointer"
                        >
                            Supprimer
                        </button>
                    </div>
                </div>
            </div>

            <div v-if="regles.length === 0" class="bg-white rounded-2xl border border-gray-200 p-12 text-center text-gray-400 text-sm">
                Aucune règle de pénalité configurée.
            </div>

            <!-- MODAL -->
            <div v-if="showModal" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 space-y-4 max-h-[90vh] overflow-y-auto">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">
                            {{ editing ? 'Modifier la règle' : 'Configurer une règle de pénalité' }}
                        </h3>
                        <button @click="showModal = false" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                    </div>

                    <form @submit.prevent="submit" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nom de la règle</label>
                            <input v-model="form.nom" type="text" required placeholder="Ex: Retard supérieur à 3 jours" class="w-full px-3 py-2 border rounded-lg text-xs" />
                            <p v-if="form.errors.nom" class="text-[11px] text-red-600 mt-1">{{ form.errors.nom }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Description</label>
                            <textarea v-model="form.description" rows="2" class="w-full px-3 py-2 border rounded-lg text-xs"></textarea>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Condition d'application</label>
                            <select v-model="form.condition_parametre_id" required class="w-full px-3 py-2 border rounded-lg text-xs bg-white">
                                <option :value="null" disabled>Sélectionner une condition</option>
                                <option v-for="c in conditions" :key="c.id" :value="c.id">{{ c.nom }} ({{ c.code }})</option>
                            </select>
                            <p v-if="form.errors.condition_parametre_id" class="text-[11px] text-red-600 mt-1">{{ form.errors.condition_parametre_id }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Seuil (facultatif)</label>
                            <input v-model.number="form.seuil" type="number" min="0" placeholder="Ex: 3" class="w-full px-3 py-2 border rounded-lg text-xs" />
                            <p class="text-[10px] text-gray-400 mt-1">Nombre de jours ou d'occurrences à partir duquel la règle s'applique.</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Action à effectuer</label>
                            <select v-model="form.action_parametre_id" required class="w-full px-3 py-2 border rounded-lg text-xs bg-white">
                                <option :value="null" disabled>Sélectionner une action</option>
                                <option v-for="a in actions" :key="a.id" :value="a.id">{{ a.nom }} ({{ a.code }})</option>
                            </select>
                            <p v-if="form.errors.action_parametre_id" class="text-[11px] text-red-600 mt-1">{{ form.errors.action_parametre_id }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">
                                Valeur <span v-if="actionSelectionnee?.unite_valeur" class="text-gray-400">({{ actionSelectionnee.unite_valeur }})</span>
                            </label>
                            <input v-model.number="form.valeur" type="number" min="0" step="0.01" placeholder="Ex: 5000" class="w-full px-3 py-2 border rounded-lg text-xs" />
                            <p class="text-[10px] text-gray-400 mt-1">
                                Montant de l'amende, pourcentage de la cotisation ou durée de la sanction selon l'action.
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Mode d'application</label>
                            <select v-model="form.mode_parametre_id" required class="w-full px-3 py-2 border rounded-lg text-xs bg-white">
                                <option :value="null" disabled>Sélectionner un mode</option>
                                <option v-for="m in modes" :key="m.id" :value="m.id">{{ m.nom }} ({{ m.code }})</option>
                            </select>
                            <p v-if="form.errors.mode_parametre_id" class="text-[11px] text-red-600 mt-1">{{ form.errors.mode_parametre_id }}</p>
                        </div>
                        <label class="flex items-center gap-2 text-xs font-semibold text-gray-700">
                            <input v-model="form.actif" type="checkbox" class="rounded" />
                            Règle active
                        </label>

                        <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                            <button type="button" @click="showModal = false" class="px-4 py-2 border rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                Annuler
                            </button>
                            <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-lg disabled:opacity-60">
                                {{ editing ? 'Mettre à jour' : 'Enregistrer la règle' }}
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
import { router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'

const props = defineProps({
    regles: { type: Array, default: () => [] },
    actions: { type: Array, default: () => [] },
    conditions: { type: Array, default: () => [] },
    modes: { type: Array, default: () => [] },
})

const showModal = ref(false)
const confirmState = ref({ show:false,title:'',message:'',confirmText:'Confirmer',isDanger:false,action:null })
function askConfirm({title,message,confirmText='Confirmer',isDanger=false,action}){ confirmState.value={show:true,title,message,confirmText,isDanger,action} }
function confirmAction(){ const action=confirmState.value.action; confirmState.value.show=false; if(action) action() }
const editing = ref(null)

const form = useForm({
    nom: '',
    description: '',
    condition_parametre_id: null,
    action_parametre_id: null,
    mode_parametre_id: null,
    seuil: null,
    valeur: 0,
    actif: true,
})

const actionSelectionnee = computed(() =>
    props.actions.find((a) => a.id === form.action_parametre_id) || null
)

function formatValeur(regle) {
    if (regle.valeur === null || regle.valeur === undefined) return '—'
    return Number(regle.valeur).toLocaleString('fr-FR')
}

function openCreate() {
    editing.value = null
    form.clearErrors()
    form.nom = ''
    form.description = ''
    form.condition_parametre_id = null
    form.action_parametre_id = null
    form.mode_parametre_id = null
    form.seuil = null
    form.valeur = 0
    form.actif = true
    showModal.value = true
}

function openEdit(regle) {
    editing.value = regle
    form.clearErrors()
    form.nom = regle.nom
    form.description = regle.description || ''
    form.condition_parametre_id = regle.condition_parametre_id
    form.action_parametre_id = regle.action_parametre_id
    form.mode_parametre_id = regle.mode_parametre_id
    form.seuil = regle.seuil
    form.valeur = regle.valeur !== null ? Number(regle.valeur) : 0
    form.actif = !!regle.actif
    showModal.value = true
}

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false
            editing.value = null
        },
    }

    if (editing.value) {
        form.post(`/administration/penalites-regles/${editing.value.id}`, options)
    } else {
        form.post('/administration/penalites-regles', options)
    }
}

function toggle(regle) {
    router.post(`/administration/penalites-regles/${regle.id}/toggle`, {}, { preserveScroll: true })
}

function supprimer(regle) {
    const label = regle.nom || 'cet élément'
    askConfirm({
        title: 'Confirmer la suppression',
        message: `Supprimer « ${label} » ?`,
        confirmText: 'Supprimer',
        isDanger: true,
        action: () => router.post(`/administration/penalites-regles/${regle.id}/supprimer`, {}, { preserveScroll: true }),
    })
}
</script>
