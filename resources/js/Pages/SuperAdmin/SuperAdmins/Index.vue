<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Super Administrateurs</h1>
                    <p class="text-xs text-gray-500 mt-1">Créez, modifiez, activez, désactivez ou supprimez les comptes administrateurs de la plateforme.</p>
                </div>

                <button
                    type="button"
                    @click="openCreate"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm transition-all cursor-pointer"
                >
                    <span class="text-base leading-none">+</span>
                    <span>Nouveau Super Admin</span>
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Nom</th>
                                <th class="p-3.5">Email</th>
                                <th class="p-3.5">Statut</th>
                                <th class="p-3.5">Dernière connexion</th>
                                <th class="p-3.5">Créé le</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="u in superAdmins" :key="u.id" :class="['hover:bg-gray-50', u.supprime ? 'opacity-60' : '']">
                                <td class="p-3.5 font-bold text-gray-900">{{ u.name }}</td>
                                <td class="p-3.5">{{ u.email }}</td>
                                <td class="p-3.5">
                                    <span v-if="u.supprime" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-gray-200 text-gray-700">
                                        Supprimé
                                    </span>
                                    <span v-else :class="[
                                        'px-2.5 py-0.5 rounded-full text-[10px] font-bold',
                                        u.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ u.actif ? u.statut_nom : (u.statut_nom || 'Désactivé') }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-gray-500">{{ formatDateTimeFr(u.last_login_at, 'Jamais') }}</td>
                                <td class="p-3.5 text-gray-500">{{ formatDateFr(u.created_at, '—') }}</td>
                                <td class="p-3.5 text-right space-x-1.5 whitespace-nowrap">
                                    <button
                                        v-if="!u.supprime"
                                        type="button"
                                        @click="openEdit(u)"
                                        class="px-2.5 py-1 rounded-lg border border-gray-200 hover:bg-gray-50 font-semibold cursor-pointer"
                                    >
                                        Modifier
                                    </button>
                                    <button
                                        v-if="!u.supprime"
                                        type="button"
                                        @click="toggleStatut(u)"
                                        class="px-2.5 py-1 rounded-lg border border-gray-200 hover:bg-gray-50 font-semibold cursor-pointer"
                                    >
                                        {{ u.actif ? 'Désactiver' : 'Activer' }}
                                    </button>
                                    <button
                                        v-if="!u.supprime"
                                        type="button"
                                        @click="supprimer(u)"
                                        class="px-2.5 py-1 rounded-lg border border-red-200 text-red-700 hover:bg-red-50 font-semibold cursor-pointer"
                                    >
                                        Supprimer
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        @click="restaurer(u)"
                                        class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer"
                                    >
                                        Restaurer
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!superAdmins || superAdmins.length === 0">
                                <td colspan="6" class="p-12 text-center text-gray-400 text-sm">
                                    Aucun Super Administrateur enregistré.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modal création / modification -->
            <div
                v-if="showModal"
                class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50 backdrop-blur-xs"
                @click.self="closeModal"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <h2 class="text-base font-bold text-gray-900">
                            {{ edite ? 'Modifier le Super Administrateur' : 'Nouveau Super Administrateur' }}
                        </h2>
                        <button type="button" @click="closeModal" class="text-gray-400 hover:text-gray-600 cursor-pointer">✕</button>
                    </div>

                    <form @submit.prevent="submit" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Nom complet *</label>
                            <input v-model="form.name" type="text" required class="w-full px-3 py-2 border border-gray-300 rounded-xl text-xs" />
                            <p v-if="form.errors.name" class="text-xs text-red-600 mt-1">{{ form.errors.name }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Email *</label>
                            <input v-model="form.email" type="email" required class="w-full px-3 py-2 border border-gray-300 rounded-xl text-xs" />
                            <p v-if="form.errors.email" class="text-xs text-red-600 mt-1">{{ form.errors.email }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">
                                Mot de passe {{ edite ? '(laisser vide pour conserver)' : '*' }}
                            </label>
                            <input v-model="form.password" type="password" :required="!edite" class="w-full px-3 py-2 border border-gray-300 rounded-xl text-xs" />
                            <p v-if="form.errors.password" class="text-xs text-red-600 mt-1">{{ form.errors.password }}</p>
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="closeModal" class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-bold hover:bg-gray-50 cursor-pointer">
                                Annuler
                            </button>
                            <button type="submit" :disabled="form.processing" class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold disabled:opacity-50 cursor-pointer">
                                {{ form.processing ? 'Enregistrement...' : 'Enregistrer' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <ConfirmModal :show="confirmState.show" :title="confirmState.title" :message="confirmState.message" :confirm-text="confirmState.confirmText" :is-danger="confirmState.isDanger" @confirm="confirmAction" @cancel="confirmState.show = false" />

    </SuperAdminLayout>
</template>

<script setup>
import { ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'
import { formatDateFr, formatDateTimeFr } from '@/utils/date'

defineProps({
    superAdmins: Array,
    statuts: Array,
})

const showModal = ref(false)
const confirmState = ref({ show:false,title:'',message:'',confirmText:'Confirmer',isDanger:false,action:null })
function askConfirm({title,message,confirmText='Confirmer',isDanger=false,action}){ confirmState.value={show:true,title,message,confirmText,isDanger,action} }
function confirmAction(){ const action=confirmState.value.action; confirmState.value.show=false; if(action) action() }
const edite = ref(null)

const form = useForm({
    name: '',
    email: '',
    password: '',
})

function openCreate() {
    edite.value = null
    form.reset()
    form.clearErrors()
    showModal.value = true
}

function openEdit(u) {
    edite.value = u
    form.name = u.name
    form.email = u.email
    form.password = ''
    form.clearErrors()
    showModal.value = true
}

function closeModal() {
    showModal.value = false
    edite.value = null
}

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => closeModal(),
    }

    if (edite.value) {
        form.post(`/super-admin/super-admins/${edite.value.id}`, options)
    } else {
        form.post('/super-admin/super-admins', options)
    }
}

function toggleStatut(u) {
    askConfirm({
        title: 'Changer le statut',
        message: `Changer le statut de ${u.name} ?`,
        confirmText: 'Confirmer',
        isDanger: false,
        action: () => router.post(`/super-admin/super-admins/${u.id}/toggle`, {}, { preserveScroll: true }),
    })
}

function supprimer(u) {
    askConfirm({
        title: 'Supprimer le compte',
        message: `Supprimer définitivement le compte de ${u.name} ? (suppression logique)`,
        confirmText: 'Supprimer',
        isDanger: true,
        action: () => router.post(`/super-admin/super-admins/${u.id}/supprimer`, {}, { preserveScroll: true }),
    })
}

function restaurer(u) {
    askConfirm({
        title: 'Restaurer le compte',
        message: `Restaurer le compte de ${u.name} ?`,
        confirmText: 'Restaurer',
        isDanger: false,
        action: () => router.post(`/super-admin/super-admins/${u.id}/restaurer`, {}, { preserveScroll: true }),
    })
}
</script>
