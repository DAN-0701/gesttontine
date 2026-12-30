<template>
    <SuperAdminLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Gestion des Moyens de Paiement</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Définissez les moyens de paiement globaux disponibles pour toutes les associations de la plateforme.
                    </p>
                </div>
                <button
                    type="button"
                    @click="openCreateModal"
                    class="px-4 py-2.5 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs cursor-pointer"
                >
                    + Nouveau moyen de paiement
                </button>
            </div>

            <!-- Liste -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par code, nom, fournisseur ou description..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="typeFilter" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">Tous les types</option>
                        <option value="en_ligne">En ligne</option>
                        <option value="manuel">Manuel</option>
                    </select>
                    <select v-model="statutFilter" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">Tous les statuts</option>
                        <option value="actif">Actif</option>
                        <option value="inactif">Inactif</option>
                    </select>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Code</th>
                                <th class="p-3.5">Nom</th>
                                <th class="p-3.5">Description</th>
                                <th class="p-3.5">Portée</th>
                                <th class="p-3.5">Type</th>
                                <th class="p-3.5">Fournisseur</th>
                                <th class="p-3.5 text-center">Statut</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="m in filteredMoyens" :key="m.id" class="hover:bg-gray-50/50">
                                <td class="p-3.5 font-mono font-bold text-gray-900">{{ m.code_paiement }}</td>
                                <td class="p-3.5 font-bold text-gray-900">{{ m.nom_paiement }}</td>
                                <td class="p-3.5 text-gray-500 max-w-xs truncate">{{ m.description || '—' }}</td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        m.plateforme_seulement ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-700'
                                    ]">
                                        {{ m.plateforme_seulement ? 'Plateforme uniquement' : 'Global' }}
                                    </span>
                                </td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        m.type_paiement === 'en_ligne' ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800'
                                    ]">
                                        {{ m.type_paiement === 'en_ligne' ? 'En ligne' : 'Manuel' }}
                                    </span>
                                </td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase',
                                        m.fournisseur === 'cinetpay' ? 'bg-indigo-100 text-indigo-800' : 'bg-gray-100 text-gray-700'
                                    ]">
                                        {{ m.fournisseur || (m.type_paiement === 'en_ligne' ? 'cinetpay' : 'manuel') }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        m.statut === 'actif' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ m.statut === 'actif' ? 'Actif' : 'Inactif' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-right space-x-2 whitespace-nowrap">
                                    <button
                                        type="button"
                                        @click="openEditModal(m)"
                                        class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                    >
                                        Modifier
                                    </button>
                                    <button
                                        type="button"
                                        @click="toggle(m)"
                                        class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                    >
                                        {{ m.statut === 'actif' ? 'Désactiver' : 'Activer' }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modal Création / Édition -->
            <div v-if="showModal" class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" @click.self="showModal = false">
                <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl space-y-4">
                    <h2 class="text-base font-bold text-gray-900">
                        {{ editingMoyen ? 'Modifier le moyen de paiement' : 'Nouveau moyen de paiement global' }}
                    </h2>
                    <form @submit.prevent="submit" class="space-y-4">
                        <div v-if="!editingMoyen">
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Code unique *</label>
                            <input v-model="form.code_paiement" type="text" required placeholder="ex: MOOV_MONEY" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs uppercase" />
                            <p v-if="form.errors.code_paiement" class="text-xs text-red-600 mt-1">{{ form.errors.code_paiement }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Nom affiché *</label>
                            <input v-model="form.nom_paiement" type="text" required placeholder="ex: Moov Money" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Type de paiement *</label>
                            <select v-model="form.type_paiement" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs">
                                <option value="en_ligne">En ligne (passerelle)</option>
                                <option value="manuel">Manuel (physique / virement)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Fournisseur *</label>
                            <select v-model="form.fournisseur" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs">
                                <option value="cinetpay">CinetPay</option>
                                <option value="manuel">Manuel</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Description</label>
                            <textarea v-model="form.description" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs"></textarea>
                        </div>
                        <label class="flex items-start gap-2.5 p-3 rounded-xl border border-purple-200 bg-purple-50/50 cursor-pointer">
                            <input
                                v-model="form.plateforme_seulement"
                                type="checkbox"
                                class="mt-0.5 rounded border-purple-300 text-purple-700 focus:ring-purple-600"
                            />
                            <span class="text-xs text-gray-700">
                                <strong class="block text-purple-900">Réserver uniquement à la plateforme</strong>
                                Ce moyen sera utilisable pour les abonnements et paiements plateforme, mais invisible pour les gestionnaires d'associations.
                            </span>
                        </label>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="showModal = false" class="px-4 py-2 border border-gray-300 rounded-lg text-xs font-semibold">Annuler</button>
                            <button type="submit" :disabled="form.processing" class="px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white rounded-lg text-xs font-bold">
                                {{ editingMoyen ? 'Enregistrer' : 'Créer' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useForm, router } from '@inertiajs/vue3'
import { Search } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'

const props = defineProps({
    moyens: Array,
})

const search = ref('')
const typeFilter = ref('all')
const statutFilter = ref('all')

const filteredMoyens = computed(() => {
    const q = search.value.trim().toLowerCase()
    return (props.moyens || []).filter((m) => {
        const matchText = !q
            || (m.code_paiement || '').toLowerCase().includes(q)
            || (m.nom_paiement || '').toLowerCase().includes(q)
            || (m.description || '').toLowerCase().includes(q)
            || (m.fournisseur || '').toLowerCase().includes(q)
        const matchType = typeFilter.value === 'all' || m.type_paiement === typeFilter.value
        const matchStatut = statutFilter.value === 'all' || m.statut === statutFilter.value
        return matchText && matchType && matchStatut
    })
})

const showModal = ref(false)
const editingMoyen = ref(null)

const form = useForm({
    code_paiement: '',
    nom_paiement: '',
    type_paiement: 'en_ligne',
    fournisseur: 'cinetpay',
    description: '',
    plateforme_seulement: false,
})

function openCreateModal() {
    editingMoyen.value = null
    form.reset()
    form.type_paiement = 'en_ligne'
    form.fournisseur = 'cinetpay'
    form.plateforme_seulement = false
    showModal.value = true
}

function openEditModal(m) {
    editingMoyen.value = m
    form.code_paiement = m.code_paiement
    form.nom_paiement = m.nom_paiement
    form.type_paiement = m.type_paiement
    form.fournisseur = m.fournisseur || (m.type_paiement === 'en_ligne' ? 'cinetpay' : 'manuel')
    form.description = m.description || ''
    form.plateforme_seulement = !!m.plateforme_seulement
    showModal.value = true
}

function submit() {
    if (editingMoyen.value) {
        form.post(`/super-admin/moyens-paiement/${editingMoyen.value.id}`, {
            onSuccess: () => { showModal.value = false }
        })
    } else {
        form.post('/super-admin/moyens-paiement', {
            onSuccess: () => { showModal.value = false; form.reset() }
        })
    }
}

function toggle(m) {
    router.post(`/super-admin/moyens-paiement/${m.id}/toggle`, {}, { preserveScroll: true })
}
</script>
