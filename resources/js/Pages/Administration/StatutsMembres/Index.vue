<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Statuts des Membres</h1>
                    <p class="text-xs text-gray-500 mt-1">Gérez dynamiquement les états applicables aux membres de votre association.</p>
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
                            <tr v-for="s in statuts" :key="s.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-bold text-gray-900 capitalize">{{ s.code_statut }}</td>
                                <td class="p-3.5">{{ s.description_statut }}</td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        s.association_id ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-700'
                                    ]">
                                        {{ s.association_id ? 'Personnalisé' : 'Standard' }}
                                    </span>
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
                                    <div v-if="s.peut_modifier && can('modifier_statut_membre')" class="inline-flex items-center gap-2">
                                        <button
                                            type="button"
                                            @click="openModifier(s)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                        >
                                            Modifier
                                        </button>
                                        <button
                                            type="button"
                                            @click="toggleStatut(s)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                        >
                                            {{ s.actif ? 'Désactiver' : 'Activer' }}
                                        </button>
                                    </div>
                                    <span v-else class="text-[10px] text-gray-400">
                                        {{ s.peut_modifier ? 'Action non autorisée' : 'Géré par la plateforme' }}
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="!statuts || statuts.length === 0">
                                <td colspan="5" class="p-8 text-center text-gray-400">Aucun statut disponible.</td>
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
import { ref } from 'vue'
import { useForm, router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

defineProps({
    statuts: Array,
})

const page = usePage()

const showModal = ref(false)
const statutEnEdition = ref(null)

const form = useForm({
    code_statut: '',
    description_statut: '',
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
</script>
