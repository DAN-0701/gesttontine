<template>
    <SuperAdminLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2.5">
                        <Coins class="w-6 h-6 text-[#1B6B4A]" />
                        <span>Référentiel des Devises</span>
                    </h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Gérez les devises autorisées sur la plateforme et leur compatibilité avec les paiements en ligne CinetPay.
                    </p>
                </div>
                <button
                    type="button"
                    @click="openCreate"
                    class="inline-flex items-center gap-1.5 px-4 py-2.5 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs cursor-pointer"
                >
                    <Plus class="w-4 h-4" />
                    <span>Nouvelle devise</span>
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par code, nom ou symbole..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="cinetpayFilter" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">CinetPay : Tous</option>
                        <option value="oui">Compatible en ligne</option>
                        <option value="non">Manuel uniquement</option>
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
                                <th class="p-3.5">Symbole</th>
                                <th class="p-3.5 text-center">Supporte CinetPay</th>
                                <th class="p-3.5 text-center">Statut</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="d in filteredDevises" :key="d.id" class="hover:bg-gray-50/60">
                                <td class="p-3.5 font-mono font-bold text-gray-900">{{ d.code_devise }}</td>
                                <td class="p-3.5 font-bold text-gray-900">{{ d.nom_devise }}</td>
                                <td class="p-3.5 font-semibold text-gray-700">{{ d.symbole || d.code_devise }}</td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2.5 py-0.5 rounded-full text-[10px] font-bold',
                                        d.supporte_cinetpay ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-600'
                                    ]">
                                        {{ d.supporte_cinetpay ? 'Compatible en ligne' : 'Manuel uniquement' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase',
                                        d.statut === 'actif' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ d.statut }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-right space-x-2 whitespace-nowrap">
                                    <button
                                        type="button"
                                        @click="openEdit(d)"
                                        class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                    >
                                        Modifier
                                    </button>
                                    <button
                                        type="button"
                                        @click="toggle(d)"
                                        class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                    >
                                        {{ d.statut === 'actif' ? 'Désactiver' : 'Activer' }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modal Création / Modification -->
            <div v-if="showModal" class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" @click.self="showModal = false">
                <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl space-y-4">
                    <h2 class="text-base font-bold text-gray-900">
                        {{ editingDevise ? `Modifier ${editingDevise.code_devise}` : 'Nouvelle devise plateforme' }}
                    </h2>
                    <form @submit.prevent="submit" class="space-y-4">
                        <div v-if="!editingDevise">
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Code ISO *</label>
                            <input v-model="form.code_devise" type="text" required placeholder="ex: XOF" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs uppercase" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Nom de la devise *</label>
                            <input v-model="form.nom_devise" type="text" required placeholder="ex: FCFA UEMOA" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Symbole *</label>
                            <input v-model="form.symbole" type="text" required placeholder="ex: FCFA, €, $" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs" />
                        </div>
                        <label class="flex items-center gap-2 text-xs font-semibold text-gray-800 cursor-pointer">
                            <input type="checkbox" v-model="form.supporte_cinetpay" class="rounded text-[#1B6B4A]" />
                            <span>Supporte les paiements en ligne CinetPay</span>
                        </label>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="showModal = false" class="px-4 py-2 border border-gray-300 rounded-lg text-xs font-semibold cursor-pointer">Annuler</button>
                            <button type="submit" :disabled="form.processing" class="px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white rounded-lg text-xs font-bold cursor-pointer">
                                {{ editingDevise ? 'Enregistrer' : 'Créer' }}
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
import { router, useForm } from '@inertiajs/vue3'
import { Coins, Plus, Search } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'

const props = defineProps({
    devises: Array,
})

const search = ref('')
const cinetpayFilter = ref('all')
const statutFilter = ref('all')

const filteredDevises = computed(() => {
    const q = search.value.trim().toLowerCase()
    return (props.devises || []).filter((d) => {
        const matchText = !q
            || (d.code_devise || '').toLowerCase().includes(q)
            || (d.nom_devise || '').toLowerCase().includes(q)
            || (d.symbole || '').toLowerCase().includes(q)
        const matchCp = cinetpayFilter.value === 'all'
            || (cinetpayFilter.value === 'oui' && d.supporte_cinetpay)
            || (cinetpayFilter.value === 'non' && !d.supporte_cinetpay)
        const matchStatut = statutFilter.value === 'all'
            || (statutFilter.value === 'actif' && d.statut === 'actif')
            || (statutFilter.value === 'inactif' && d.statut !== 'actif')
        return matchText && matchCp && matchStatut
    })
})

const showModal = ref(false)
const editingDevise = ref(null)

const form = useForm({
    code_devise: '',
    nom_devise: '',
    symbole: '',
    supporte_cinetpay: true,
})

function openCreate() {
    editingDevise.value = null
    form.reset()
    form.supporte_cinetpay = true
    showModal.value = true
}

function openEdit(d) {
    editingDevise.value = d
    form.code_devise = d.code_devise
    form.nom_devise = d.nom_devise
    form.symbole = d.symbole || d.code_devise
    form.supporte_cinetpay = !!d.supporte_cinetpay
    showModal.value = true
}

function submit() {
    const url = editingDevise.value
        ? `/super-admin/devises/${editingDevise.value.id}`
        : '/super-admin/devises'

    form.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false
            editingDevise.value = null
            form.reset()
        },
    })
}

function toggle(d) {
    router.post(`/super-admin/devises/${d.id}/toggle`, {}, { preserveScroll: true })
}
</script>
