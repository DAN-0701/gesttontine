<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Statuts des Membres</h1>
                    <p class="text-xs text-gray-500 mt-1">Gérez dynamiquement les états applicables aux membres de votre association.</p>
                </div>

                <form @submit.prevent="submit" class="flex items-center gap-2">
                    <input v-model="form.code_statut" type="text" required placeholder="Code (ex: suspendu)" class="px-3 py-2 border rounded-xl text-xs" />
                    <input v-model="form.description_statut" type="text" required placeholder="Description" class="px-3 py-2 border rounded-xl text-xs" />
                    <button type="submit" :disabled="form.processing" class="px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs">
                        + Ajouter statut
                    </button>
                </form>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <table class="w-full text-left text-xs text-gray-700">
                    <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                        <tr>
                            <th class="p-3.5">Code Statut</th>
                            <th class="p-3.5">Description</th>
                            <th class="p-3.5">Origine</th>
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
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

defineProps({
    statuts: Array,
})

const form = useForm({
    code_statut: '',
    description_statut: '',
})

function submit() {
    form.post('/administration/statuts-membres', {
        onSuccess: () => form.reset()
    })
}
</script>
