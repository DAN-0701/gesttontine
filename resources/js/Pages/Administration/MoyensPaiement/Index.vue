<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Moyens de Paiement</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Consultez et activez les moyens de paiement globaux, ou créez des moyens de paiement spécifiques à votre association.
                    </p>
                </div>
                <button
                    v-if="canCreate"
                    type="button"
                    @click="openCreateModal"
                    class="px-4 py-2.5 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs cursor-pointer"
                >
                    + Créer un moyen de paiement
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Code</th>
                                <th class="p-3.5">Nom</th>
                                <th class="p-3.5">Description</th>
                                <th class="p-3.5">Type</th>
                                <th class="p-3.5">Origine</th>
                                <th class="p-3.5 text-center">Statut Association</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="m in moyens" :key="m.id" class="hover:bg-gray-50/50">
                                <td class="p-3.5 font-mono font-bold text-gray-900">{{ m.code_paiement }}</td>
                                <td class="p-3.5 font-bold text-gray-900">{{ m.nom_paiement }}</td>
                                <td class="p-3.5 text-gray-500 max-w-xs truncate">{{ m.description || '—' }}</td>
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
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        m.est_global ? 'bg-gray-100 text-gray-700' : 'bg-purple-100 text-purple-800'
                                    ]">
                                        {{ m.est_global ? 'Global (Plateforme)' : 'Personnalisé' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        m.statut_effectif === 'actif' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ m.statut_effectif === 'actif' ? 'Actif' : 'Inactif' }}
                                    </span>
                                    <span v-if="m.est_global && m.statut_global !== 'actif'" class="block text-[9px] text-red-500 mt-0.5">
                                        Désactivé par la plateforme
                                    </span>
                                </td>
                                <td class="p-3.5 text-right space-x-2 whitespace-nowrap">
                                    <button
                                        v-if="m.modifiable && canEdit"
                                        type="button"
                                        @click="openEditModal(m)"
                                        class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                    >
                                        Modifier
                                    </button>
                                    <button
                                        v-if="(m.statut_effectif === 'actif' ? canDeactivate : canActivate) && !(m.est_global && m.statut_global !== 'actif')"
                                        type="button"
                                        @click="toggle(m)"
                                        class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                    >
                                        {{ m.statut_effectif === 'actif' ? 'Désactiver' : 'Activer' }}
                                    </button>
                                    <span v-if="m.est_global && !canActivate && !canDeactivate" class="text-[10px] text-gray-400">
                                        Lecture seule
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modal Création / Édition (uniquement pour moyens personnalisés) -->
            <div v-if="showModal" class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" @click.self="showModal = false">
                <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl space-y-4">
                    <h2 class="text-base font-bold text-gray-900">
                        {{ editingMoyen ? 'Modifier le moyen de paiement' : 'Nouveau moyen de paiement' }}
                    </h2>
                    <form @submit.prevent="submit" class="space-y-4">
                        <div v-if="!editingMoyen">
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Code unique *</label>
                            <input v-model="form.code_paiement" type="text" required placeholder="ex: CAISSE_INTERNE" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs uppercase" />
                            <p v-if="form.errors.code_paiement" class="text-xs text-red-600 mt-1">{{ form.errors.code_paiement }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Nom *</label>
                            <input v-model="form.nom_paiement" type="text" required placeholder="ex: Caisse siège" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Type de paiement *</label>
                            <select v-model="form.type_paiement" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs">
                                <option value="manuel">Manuel</option>
                                <option value="en_ligne">En ligne</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Description</label>
                            <textarea v-model="form.description" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs"></textarea>
                        </div>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="showModal = false" class="px-4 py-2 border border-gray-300 rounded-lg text-xs font-semibold">Annuler</button>
                            <button type="submit" :disabled="form.processing" class="px-4 py-2 bg-[#1B6B4A] text-white rounded-lg text-xs font-bold">
                                {{ editingMoyen ? 'Enregistrer' : 'Créer' }}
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
import { useForm, router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

defineProps({
    moyens: Array,
})

const page = usePage()
const perms = computed(() => page.props.auth?.user?.permissions || {})
const isAdmin = computed(() => page.props.auth?.user?.is_association_admin || page.props.auth?.user?.role === 'administrateur')

const canCreate = computed(() => isAdmin.value || !!perms.value.creer_moyen_paiement)
const canEdit = computed(() => isAdmin.value || !!perms.value.modifier_moyen_paiement)
const canActivate = computed(() => isAdmin.value || !!perms.value.activer_moyen_paiement)
const canDeactivate = computed(() => isAdmin.value || !!perms.value.desactiver_moyen_paiement)

const showModal = ref(false)
const editingMoyen = ref(null)

const form = useForm({
    code_paiement: '',
    nom_paiement: '',
    type_paiement: 'manuel',
    description: '',
})

function openCreateModal() {
    editingMoyen.value = null
    form.reset()
    showModal.value = true
}

function openEditModal(m) {
    editingMoyen.value = m
    form.code_paiement = m.code_paiement
    form.nom_paiement = m.nom_paiement
    form.type_paiement = m.type_paiement
    form.description = m.description || ''
    showModal.value = true
}

function submit() {
    if (editingMoyen.value) {
        form.post(`/administration/moyens-paiement/${editingMoyen.value.id}`, {
            onSuccess: () => { showModal.value = false }
        })
    } else {
        form.post('/administration/moyens-paiement', {
            onSuccess: () => { showModal.value = false; form.reset() }
        })
    }
}

function toggle(m) {
    router.post(`/administration/moyens-paiement/${m.id}/toggle`, {}, { preserveScroll: true })
}
</script>
