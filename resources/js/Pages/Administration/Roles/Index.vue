<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Rôles de l'Association</h1>
                    <p class="text-xs text-gray-500 mt-1">Créez et configurez les rôles personnalisés avec leurs permissions par défaut.</p>
                </div>

                <button
                    type="button"
                    @click="showCreateModal = true"
                    class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm transition-all"
                >
                    + Nouveau Rôle
                </button>
            </div>

            <div class="grid md:grid-cols-2 gap-6">
                <div
                    v-for="role in roles"
                    :key="role.id"
                    class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4"
                >
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <div>
                            <h3 class="text-base font-bold text-gray-900 capitalize">{{ role.nom }}</h3>
                            <p class="text-xs text-gray-500">{{ role.description || 'Rôle association' }}</p>
                        </div>
                        <span :class="[
                            'px-2 py-0.5 rounded-full text-[10px] font-bold capitalize',
                            role.statut ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600'
                        ]">
                            {{ role.statut ? 'Actif' : 'Inactif' }}
                        </span>
                    </div>

                    <!-- Permissions accordées -->
                    <div>
                        <p class="text-xs font-bold text-gray-700 mb-2">Permissions attribuées :</p>
                        <div class="flex flex-wrap gap-1.5">
                            <span
                                v-for="p in role.permissions"
                                :key="p.id"
                                class="px-2 py-0.5 rounded-md bg-[#F5F5F0] text-gray-700 text-[10px] font-medium"
                            >
                                {{ p.nom }}
                            </span>
                            <span v-if="role.permissions.length === 0" class="text-xs text-gray-400 italic">
                                Aucune permission assignée.
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- MODAL CRÉATION RÔLE -->
            <div v-if="showCreateModal" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 space-y-5">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Créer un nouveau rôle</h3>
                        <button @click="showCreateModal = false" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                    </div>

                    <form @submit.prevent="submitRole" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nom du rôle</label>
                            <input v-model="roleForm.nom" type="text" required placeholder="Ex: auditeur" class="w-full px-3 py-2 border rounded-lg text-xs" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Description</label>
                            <input v-model="roleForm.description" type="text" placeholder="Description courte..." class="w-full px-3 py-2 border rounded-lg text-xs" />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Permissions par défaut :</label>
                            <div class="max-h-48 overflow-y-auto space-y-1.5 p-2 bg-gray-50 rounded-xl">
                                <label v-for="p in permissions" :key="p.id" class="flex items-center gap-2 text-xs">
                                    <input type="checkbox" :value="p.id" v-model="roleForm.permission_ids" class="rounded text-[#1B6B4A]" />
                                    <span>{{ p.description || p.nom }}</span>
                                </label>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                            <button type="button" @click="showCreateModal = false" class="px-4 py-2 border rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                Annuler
                            </button>
                            <button type="submit" :disabled="roleForm.processing" class="px-5 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-lg">
                                Enregistrer le rôle
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

defineProps({
    roles: Array,
    permissions: Array,
})

const showCreateModal = ref(false)

const roleForm = useForm({
    nom: '',
    description: '',
    permission_ids: [],
})

function submitRole() {
    roleForm.post('/administration/roles', {
        onSuccess: () => {
            showCreateModal.value = false
            roleForm.reset()
        }
    })
}
</script>
