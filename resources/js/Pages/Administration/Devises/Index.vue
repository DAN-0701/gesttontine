<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Devises Monétaires</h1>
                    <p class="text-xs text-gray-500 mt-1">Configurez les monnaies utilisées pour vos cotisations et paiements.</p>
                </div>

                <form @submit.prevent="submit" class="flex items-center gap-2">
                    <input v-model="form.code_devise" type="text" required placeholder="Code (ex: CAD)" class="px-3 py-2 border rounded-xl text-xs uppercase w-24" />
                    <input v-model="form.nom_devise" type="text" required placeholder="Nom (ex: Dollar Canadien)" class="px-3 py-2 border rounded-xl text-xs" />
                    <button type="submit" :disabled="form.processing" class="px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs">
                        + Ajouter devise
                    </button>
                </form>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <table class="w-full text-left text-xs text-gray-700">
                    <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                        <tr>
                            <th class="p-3.5">Code Devise</th>
                            <th class="p-3.5">Nom de la Devise</th>
                            <th class="p-3.5">Origine</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 font-medium">
                        <tr v-for="d in devises" :key="d.id" class="hover:bg-gray-50">
                            <td class="p-3.5 font-bold font-mono text-gray-900">{{ d.code_devise }}</td>
                            <td class="p-3.5">{{ d.nom_devise }}</td>
                            <td class="p-3.5">
                                <span :class="[
                                    'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                    d.association_id ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-700'
                                ]">
                                    {{ d.association_id ? 'Personnalisée' : 'Standard' }}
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
    devises: Array,
})

const form = useForm({
    code_devise: '',
    nom_devise: '',
})

function submit() {
    form.post('/administration/devises', {
        onSuccess: () => form.reset()
    })
}
</script>
