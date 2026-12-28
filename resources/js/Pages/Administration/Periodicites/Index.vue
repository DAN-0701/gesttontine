<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Périodicités des Cycles</h1>
                    <p class="text-xs text-gray-500 mt-1">Configurez les cadences de cotisation. Les périodicités de base sont fournies par la plateforme : vous pouvez les activer/désactiver pour votre association, et créer vos propres périodicités personnalisées.</p>
                </div>

                <button
                    v-if="can('creer_periodicite')"
                    type="button"
                    @click="openAjouter"
                    class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs transition-colors cursor-pointer whitespace-nowrap"
                >
                    + Ajouter une périodicité
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par code, description ou durée..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="origineFilter" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">Toutes les origines</option>
                        <option value="global">Base plateforme</option>
                        <option value="local">Personnalisée</option>
                    </select>
                    <select v-model="statutFilter" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">Tous les statuts</option>
                        <option value="actif">Active</option>
                        <option value="inactif">Désactivée</option>
                    </select>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Code</th>
                                <th class="p-3.5">Description</th>
                                <th class="p-3.5">Durée en jours</th>
                                <th class="p-3.5">Origine</th>
                                <th class="p-3.5 text-center">Statut</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="p in filteredPeriodicites" :key="p.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-bold text-gray-900 capitalize">{{ p.code_periodicite }}</td>
                                <td class="p-3.5">{{ p.description }}</td>
                                <td class="p-3.5 font-mono">{{ p.duree_jours }} jours</td>
                                <td class="p-3.5">
                                    <div class="flex flex-col items-start gap-1">
                                        <span :class="[
                                            'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                            (!p.est_global ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-700')
                                        ]">
                                            {{ (p.est_global ? 'Base plateforme' : 'Personnalisée (association)') }}
                                        </span>
                                        <span v-if="p.est_global" class="text-[10px] text-gray-400">
                                            <span v-if="p.global_actif === false">Désactivée par la plateforme (indisponible)</span>
                                            <span v-else>Gérée par la plateforme (activable/désactivable pour votre association)</span>
                                        </span>
                                        <span v-if="p.est_global && p.personnalise" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-violet-100 text-violet-800">Personnalisé pour cette association</span>
                                    </div>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        p.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ p.actif ? 'Active' : 'Désactivée' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-right">
                                    <div v-if="can('modifier_periodicite')" class="inline-flex items-center gap-2">
                                        <button
                                            v-if="p.peut_modifier"
                                            type="button"
                                            @click="openModifier(p)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                        >
                                            Modifier
                                        </button>
                                        <button
                                            v-else-if="p.est_global && p.global_actif !== false && can('modifier_periodicite')"
                                            type="button"
                                            @click="openModifier(p)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-[#1B6B4A]/30 text-[#1B6B4A] hover:bg-emerald-50 cursor-pointer"
                                        >
                                            Personnaliser
                                        </button>
                                        <button
                                            type="button"
                                            @click="toggleStatut(p)"
                                            :disabled="p.global_actif === false"
                                            :class="p.global_actif === false ? 'opacity-50 cursor-not-allowed' : 'hover:bg-gray-50 cursor-pointer'"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200"
                                        >
                                            {{ p.actif ? 'Désactiver' : 'Activer' }}
                                        </button>
                                    </div>
                                    <span v-else class="text-[10px] text-gray-400">Action non autorisée</span>
                                </td>
                            </tr>
                            <tr v-if="filteredPeriodicites.length === 0">
                                <td colspan="6" class="p-8 text-center text-gray-400">Aucune périodicité disponible.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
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
                        {{ periodiciteEnEdition ? 'Modifier la périodicité' : 'Ajouter une périodicité' }}
                    </h2>
                    <button type="button" @click="fermerModal" class="text-gray-400 hover:text-gray-600 text-xl leading-none cursor-pointer">
                        &times;
                    </button>
                </div>

                <form @submit.prevent="soumettre" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Code *</label>
                        <input
                            v-model="form.code_periodicite"
                            type="text"
                            required
                            placeholder="Ex : bimensuel"
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="form.errors.code_periodicite" class="text-xs text-red-600 mt-1">{{ form.errors.code_periodicite }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Description *</label>
                        <input
                            v-model="form.description"
                            type="text"
                            required
                            placeholder="Ex : Tous les quinze jours"
                            class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="form.errors.description" class="text-xs text-red-600 mt-1">{{ form.errors.description }}</p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Durée (jours) *</label>
                            <input
                                v-model.number="form.duree_jours"
                                type="number"
                                min="1"
                                required
                                class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            />
                            <p v-if="form.errors.duree_jours" class="text-xs text-red-600 mt-1">{{ form.errors.duree_jours }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Durée (mois)</label>
                            <input
                                v-model.number="form.duree_mois"
                                type="number"
                                min="0"
                                class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            />
                            <p v-if="form.errors.duree_mois" class="text-xs text-red-600 mt-1">{{ form.errors.duree_mois }}</p>
                        </div>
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
                            {{ periodiciteEnEdition ? 'Enregistrer' : 'Ajouter' }}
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
    periodicites: Array,
})

const search = ref('')
const origineFilter = ref('all')
const statutFilter = ref('all')

const filteredPeriodicites = computed(() => {
    const q = search.value.trim().toLowerCase()
    return (props.periodicites || []).filter((p) => {
        const matchText = !q
            || (p.code_periodicite || '').toLowerCase().includes(q)
            || (p.description || '').toLowerCase().includes(q)
            || String(p.duree_jours ?? '').includes(q)
        const matchOrigine = origineFilter.value === 'all'
            || (origineFilter.value === 'global' && p.est_global)
            || (origineFilter.value === 'local' && !p.est_global)
        const matchStatut = statutFilter.value === 'all'
            || (statutFilter.value === 'actif' && p.actif)
            || (statutFilter.value === 'inactif' && !p.actif)
        return matchText && matchOrigine && matchStatut
    })
})

const page = usePage()

const showModal = ref(false)
const periodiciteEnEdition = ref(null)

const form = useForm({
    code_periodicite: '',
    description: '',
    duree_jours: 15,
    duree_mois: 0,
})

function can(permission) {
    const user = page.props.auth?.user
    if (!user) return false
    if (user.is_association_admin || user.is_super_admin) return true
    return !!user.permissions?.[permission]
}

function openAjouter() {
    periodiciteEnEdition.value = null
    form.reset()
    form.clearErrors()
    showModal.value = true
}

function openModifier(periodicite) {
    periodiciteEnEdition.value = periodicite
    form.clearErrors()
    form.code_periodicite = periodicite.code_periodicite
    form.description = periodicite.description
    form.duree_jours = periodicite.duree_jours
    form.duree_mois = periodicite.duree_mois ?? 0
    showModal.value = true
}

function fermerModal() {
    showModal.value = false
    periodiciteEnEdition.value = null
    form.reset()
    form.clearErrors()
}

function soumettre() {
    const options = {
        preserveScroll: true,
        onSuccess: () => fermerModal(),
    }

    if (periodiciteEnEdition.value) {
        form.post(`/administration/periodicites/${periodiciteEnEdition.value.id}`, options)
    } else {
        form.post('/administration/periodicites', options)
    }
}

function toggleStatut(p) {
    router.post(`/administration/periodicites/${p.id}/toggle`, {}, { preserveScroll: true })
}
</script>
