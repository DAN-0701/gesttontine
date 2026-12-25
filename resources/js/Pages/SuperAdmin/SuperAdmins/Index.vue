<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Super Administrateurs & Administrateurs Plateforme</h1>
                    <p class="text-xs text-gray-500 mt-1">Créez et supervisez les comptes entreprise. Les Administrateurs plateforme n’agissent que dans la limite des permissions accordées.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="openCreatePlatformAdmin"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-[#1B6B4A] text-[#1B6B4A] hover:bg-emerald-50 text-xs font-bold shadow-xs transition-all cursor-pointer"
                    >
                        <span class="text-base leading-none">+</span>
                        <span>Nouvel Admin Plateforme</span>
                    </button>
                    <button
                        type="button"
                        @click="openCreate"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm transition-all cursor-pointer"
                    >
                        <span class="text-base leading-none">+</span>
                        <span>Nouveau Super Admin</span>
                    </button>
                </div>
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

            <!-- Section Administrateurs Plateforme supervisés -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-gray-900">Administrateurs Plateforme ({{ platformAdmins.length }})</h2>
                        <p class="text-[11px] text-gray-500 mt-0.5">Comptes entreprise subordonnés au Super Administrateur, avec permissions globales verrouillées.</p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Nom</th>
                                <th class="p-3.5">Email</th>
                                <th class="p-3.5">Statut</th>
                                <th class="p-3.5">Dernière connexion</th>
                                <th class="p-3.5 text-right">Supervision</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="u in platformAdmins" :key="u.id" :class="['hover:bg-gray-50', u.supprime ? 'opacity-60' : '']">
                                <td class="p-3.5 font-bold text-gray-900">{{ u.name }}</td>
                                <td class="p-3.5">{{ u.email }}</td>
                                <td class="p-3.5">
                                    <span v-if="u.supprime" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-gray-200 text-gray-700">Supprimé</span>
                                    <span v-else :class="['px-2.5 py-0.5 rounded-full text-[10px] font-bold', u.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800']">
                                        {{ u.actif ? u.statut_nom : (u.statut_nom || 'Désactivé') }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-gray-500">{{ formatDateTimeFr(u.last_login_at, 'Jamais') }}</td>
                                <td class="p-3.5 text-right space-x-1.5 whitespace-nowrap">
                                    <button
                                        v-if="!u.supprime"
                                        type="button"
                                        @click="openPermissionsModal(u)"
                                        class="px-2.5 py-1 rounded-lg bg-emerald-50 text-[#1B6B4A] hover:bg-emerald-100 font-bold cursor-pointer"
                                    >
                                        Permissions
                                    </button>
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
                            <tr v-if="!platformAdmins || platformAdmins.length === 0">
                                <td colspan="5" class="p-8 text-center text-gray-400 text-xs">
                                    Aucun Administrateur Plateforme enregistré.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modal création Administrateur Plateforme -->
            <div
                v-if="showPlatformModal"
                class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50 backdrop-blur-xs"
                @click.self="showPlatformModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <h2 class="text-base font-bold text-gray-900">Nouvel Administrateur Plateforme</h2>
                        <button type="button" @click="showPlatformModal = false" class="text-gray-400 hover:text-gray-600 cursor-pointer">✕</button>
                    </div>
                    <form @submit.prevent="submitPlatformAdmin" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Nom complet *</label>
                            <input v-model="platformForm.name" type="text" required class="w-full px-3 py-2 border border-gray-300 rounded-xl text-xs" />
                            <p v-if="platformForm.errors.name" class="text-xs text-red-600 mt-1">{{ platformForm.errors.name }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Email *</label>
                            <input v-model="platformForm.email" type="email" required class="w-full px-3 py-2 border border-gray-300 rounded-xl text-xs" />
                            <p v-if="platformForm.errors.email" class="text-xs text-red-600 mt-1">{{ platformForm.errors.email }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Permissions initiales accordées</label>
                            <div class="max-h-48 overflow-y-auto border border-gray-200 rounded-xl p-3 space-y-1.5">
                                <label v-for="perm in platformPermissions" :key="perm.id" class="flex items-center gap-2 text-xs text-gray-700 cursor-pointer">
                                    <input type="checkbox" :value="perm.id" v-model="platformForm.permission_ids" class="rounded border-gray-300 text-[#1B6B4A]" />
                                    <span class="font-semibold">{{ perm.description || perm.nom }}</span>
                                    <span class="text-[10px] text-gray-400 font-mono">({{ perm.nom }})</span>
                                </label>
                            </div>
                        </div>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="showPlatformModal = false" class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-bold hover:bg-gray-50 cursor-pointer">Annuler</button>
                            <button type="submit" :disabled="platformForm.processing" class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold disabled:opacity-50 cursor-pointer">
                                {{ platformForm.processing ? 'Création...' : 'Créer' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Modal permissions Administrateur Plateforme -->
            <div
                v-if="showPermsModal && selectedPlatformAdmin"
                class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50 backdrop-blur-xs"
                @click.self="showPermsModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <div>
                            <h2 class="text-base font-bold text-gray-900">Permissions de {{ selectedPlatformAdmin.name }}</h2>
                            <p class="text-xs text-gray-500">{{ selectedPlatformAdmin.email }} · Délégation contrôlée par le Super Administrateur</p>
                        </div>
                        <button type="button" @click="showPermsModal = false" class="text-gray-400 hover:text-gray-600 cursor-pointer">✕</button>
                    </div>
                    <div class="max-h-96 overflow-y-auto divide-y divide-gray-100">
                        <div v-for="perm in platformPermissions" :key="perm.id" class="py-2.5 flex items-center justify-between gap-3">
                            <div>
                                <p class="text-xs font-bold text-gray-900">{{ perm.description || perm.nom }}</p>
                                <p class="text-[10px] text-gray-400 font-mono">{{ perm.nom }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    @click="togglePlatformPerm(perm.id, true)"
                                    :class="[
                                        'px-2.5 py-1 rounded-lg border text-[10px] font-bold cursor-pointer',
                                        selectedPlatformAdmin.user_perms?.[perm.id]?.autorise === true
                                            ? 'bg-emerald-600 text-white border-emerald-600'
                                            : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50'
                                    ]"
                                >
                                    Autoriser
                                </button>
                                <button
                                    type="button"
                                    @click="togglePlatformPerm(perm.id, false)"
                                    :class="[
                                        'px-2.5 py-1 rounded-lg border text-[10px] font-bold cursor-pointer',
                                        selectedPlatformAdmin.user_perms?.[perm.id]?.autorise === false
                                            ? 'bg-red-600 text-white border-red-600'
                                            : 'border-red-200 text-red-600 hover:bg-red-50'
                                    ]"
                                >
                                    Retirer
                                </button>
                            </div>
                        </div>
                    </div>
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
                        <p v-if="!edite" class="rounded-lg bg-emerald-50 border border-emerald-100 p-3 text-xs text-emerald-800">
                            Un mot de passe temporaire sera envoyé par e-mail. Le nouvel administrateur devra le changer puis confirmer sa connexion.
                        </p>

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
import { computed, ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'
import { formatDateFr, formatDateTimeFr } from '@/utils/date'

const props = defineProps({
    superAdmins: Array,
    platformAdmins: { type: Array, default: () => [] },
    platformPermissions: { type: Array, default: () => [] },
    statuts: Array,
})

const showModal = ref(false)
const showPlatformModal = ref(false)
const showPermsModal = ref(false)
const selectedPlatformAdminId = ref(null)
const selectedPlatformAdmin = computed(() =>
    (props.platformAdmins || []).find((u) => u.id === selectedPlatformAdminId.value) || null
)
const confirmState = ref({ show:false,title:'',message:'',confirmText:'Confirmer',isDanger:false,action:null })
function askConfirm({title,message,confirmText='Confirmer',isDanger=false,action}){ confirmState.value={show:true,title,message,confirmText,isDanger,action} }
function confirmAction(){ const action=confirmState.value.action; confirmState.value.show=false; if(action) action() }
const edite = ref(null)

const form = useForm({
    name: '',
    email: '',
})

const platformForm = useForm({
    name: '',
    email: '',
    permission_ids: [],
})

function openCreatePlatformAdmin() {
    platformForm.reset()
    platformForm.clearErrors()
    showPlatformModal.value = true
}

function submitPlatformAdmin() {
    platformForm.post('/super-admin/platform-admins', {
        preserveScroll: true,
        onSuccess: () => {
            showPlatformModal.value = false
            platformForm.reset()
        },
    })
}

function openPermissionsModal(u) {
    selectedPlatformAdminId.value = u.id
    showPermsModal.value = true
}

function togglePlatformPerm(permissionId, autorise) {
    if (!selectedPlatformAdmin.value) return
    router.post(`/super-admin/platform-admins/${selectedPlatformAdmin.value.id}/permissions`, {
        permission_id: permissionId,
        autorise,
    }, { preserveScroll: true })
}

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
