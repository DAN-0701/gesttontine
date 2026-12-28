<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Modèles de Cautions</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Créez des montants de caution réutilisables. Chaque modèle est lié à une devise disponible de l'association ;
                        le montant est ensuite copié et figé dans le cycle. Seuls les modèles de la devise du cycle sont proposés.
                    </p>
                </div>
                <button
                    v-if="can('creer_caution')"
                    type="button"
                    @click="openAjouter"
                    class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs transition-colors cursor-pointer whitespace-nowrap"
                >
                    + Ajouter un modèle
                </button>
            </div>

            <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-4 text-xs text-emerald-900">
                <span class="font-bold">Devises disponibles :</span>
                {{ deviseListe }}
                <span class="block mt-1 text-emerald-800">
                    Lors de la création d'un cycle, seuls les modèles de la même devise sont proposés.
                    La devise par défaut est présélectionnée dans le formulaire.
                </span>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par nom, description ou montant..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="deviseFilter" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">Toutes les devises</option>
                        <option v-for="code in devisesCodes" :key="code" :value="code">{{ code }}</option>
                    </select>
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
                                <th class="p-3.5">Nom</th>
                                <th class="p-3.5">Montant</th>
                                <th class="p-3.5">Description</th>
                                <th class="p-3.5 text-center">Devise</th>
                                <th class="p-3.5 text-center">Statut</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="m in filteredModeles" :key="m.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-bold text-gray-900">{{ m.nom }}</td>
                                <td class="p-3.5 font-semibold text-gray-800">{{ formatMoney(m.montant) }} {{ m.devise_symbole || 'FCFA' }}</td>
                                <td class="p-3.5 text-gray-600">{{ m.description || '—' }}</td>
                                <td class="p-3.5 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-100 text-gray-700">
                                        {{ m.devise_code || 'FCFA' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        m.est_actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ m.est_actif ? 'Actif' : 'Désactivé' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-right">
                                    <div v-if="can('modifier_caution')" class="inline-flex items-center gap-2">
                                        <button
                                            type="button"
                                            @click="openModifier(m)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                        >
                                            Modifier
                                        </button>
                                        <button
                                            type="button"
                                            @click="toggleModele(m)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                        >
                                            {{ m.est_actif ? 'Désactiver' : 'Activer' }}
                                        </button>
                                    </div>
                                    <span v-else class="text-[10px] text-gray-400">Action non autorisée</span>
                                </td>
                            </tr>
                            <tr v-if="filteredModeles.length === 0">
                                <td colspan="6" class="p-8 text-center text-gray-400">Aucun modèle de caution disponible.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div
            v-if="showModal"
            class="fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="fermerModal"
        >
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h2 class="text-base font-bold text-gray-900">
                        {{ modeleEnEdition ? 'Modifier le modèle' : 'Ajouter un modèle de caution' }}
                    </h2>
                    <button type="button" @click="fermerModal" class="text-gray-400 hover:text-gray-600 text-xl leading-none cursor-pointer">
                        &times;
                    </button>
                </div>

                <form @submit.prevent="soumettre" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Nom du modèle *</label>
                        <input
                            v-model="form.nom"
                            type="text"
                            required
                            placeholder="Ex : Caution standard"
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="form.errors.nom" class="text-xs text-red-600 mt-1">{{ form.errors.nom }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Devise *</label>
                        <select
                            v-model="form.devise_id"
                            required
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option v-for="d in devisesDisponibles" :key="d.id" :value="d.id">
                                {{ d.code }} — {{ d.nom }} ({{ d.symbole }})
                            </option>
                        </select>
                        <p v-if="form.errors.devise_id" class="text-xs text-red-600 mt-1">{{ form.errors.devise_id }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">
                            Montant ({{ deviseSymboleForm }}) *
                        </label>
                        <input
                            v-model.number="form.montant"
                            type="number"
                            min="0"
                            required
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="form.errors.montant" class="text-xs text-red-600 mt-1">{{ form.errors.montant }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Description</label>
                        <textarea
                            v-model="form.description"
                            rows="3"
                            placeholder="Ex : Caution pour les cycles mensuels"
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        ></textarea>
                        <p v-if="form.errors.description" class="text-xs text-red-600 mt-1">{{ form.errors.description }}</p>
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
                            {{ modeleEnEdition ? 'Enregistrer' : 'Ajouter' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useForm, router, usePage } from '@inertiajs/vue3'
import { Search } from 'lucide-vue-next'
import AppLayout from '@/Layouts/AppLayout.vue'

const props = defineProps({
    modeles: {
        type: Array,
        default: () => [],
    },
    devisesDisponibles: {
        type: Array,
        default: () => [],
    },
    deviseActive: {
        type: Object,
        default: null,
    },
})

const page = usePage()

const search = ref('')
const deviseFilter = ref('all')
const statutFilter = ref('all')

const devisesCodes = computed(() =>
    [...new Set((props.modeles || []).map((m) => m.devise_code || 'FCFA'))]
)

const filteredModeles = computed(() => {
    const q = search.value.trim().toLowerCase()
    return (props.modeles || []).filter((m) => {
        const matchText = !q
            || (m.nom || '').toLowerCase().includes(q)
            || (m.description || '').toLowerCase().includes(q)
            || String(m.montant ?? '').includes(q)
        const matchDevise = deviseFilter.value === 'all' || (m.devise_code || 'FCFA') === deviseFilter.value
        const matchStatut = statutFilter.value === 'all'
            || (statutFilter.value === 'actif' && m.est_actif)
            || (statutFilter.value === 'inactif' && !m.est_actif)
        return matchText && matchDevise && matchStatut
    })
})

const deviseListe = computed(() => {
    if (!props.devisesDisponibles || props.devisesDisponibles.length === 0) {
        return props.deviseActive ? `${props.deviseActive.code} (${props.deviseActive.symbole})` : 'FCFA'
    }
    return props.devisesDisponibles
        .map((d) => `${d.code}${props.deviseActive && Number(d.id) === Number(props.deviseActive.id) ? ' (par défaut)' : ''}`)
        .join(', ')
})

const deviseSymboleForm = computed(() => {
    const devise = props.devisesDisponibles.find((d) => Number(d.id) === Number(form.devise_id))
    if (devise) return devise.symbole || devise.code
    return props.deviseActive?.symbole || 'FCFA'
})

const showModal = ref(false)
const modeleEnEdition = ref(null)

const form = useForm({
    nom: '',
    montant: 0,
    description: '',
    devise_id: null,
})

function deviseParDefautId() {
    if (props.deviseActive) return props.deviseActive.id
    return props.devisesDisponibles[0]?.id ?? null
}

function can(permission) {
    const user = page.props.auth?.user
    if (!user) return false
    if (user.is_association_admin || user.is_super_admin) return true
    return !!user.permissions?.[permission]
}

function openAjouter() {
    modeleEnEdition.value = null
    form.reset()
    form.clearErrors()
    form.devise_id = deviseParDefautId()
    showModal.value = true
}

function openModifier(modele) {
    modeleEnEdition.value = modele
    form.clearErrors()
    form.nom = modele.nom
    form.montant = Number(modele.montant)
    form.description = modele.description || ''
    form.devise_id = modele.devise_id || deviseParDefautId()
    showModal.value = true
}

function fermerModal() {
    showModal.value = false
    modeleEnEdition.value = null
    form.reset()
    form.clearErrors()
}

function soumettre() {
    const options = {
        preserveScroll: true,
        onSuccess: () => fermerModal(),
    }

    if (modeleEnEdition.value) {
        form.post(`/administration/modeles-cautions/${modeleEnEdition.value.id}`, options)
    } else {
        form.post('/administration/modeles-cautions', options)
    }
}

function toggleModele(modele) {
    router.post(`/administration/modeles-cautions/${modele.id}/toggle`, {}, { preserveScroll: true })
}

function formatMoney(amount) {
    if (amount === undefined || amount === null) return '0'
    return Number(amount).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ')
}
</script>
