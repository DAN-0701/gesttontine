<template>
    <component :is="layoutComponent">
        <div class="max-w-5xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Mes associations</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Compte connecté : <strong class="text-gray-800">{{ loginEmail }}</strong> · Changez d’association ou d’espace sans vous déconnecter.
                    </p>
                </div>
            </div>

            <!-- 0. Modal de choix d'association après connexion (plusieurs associations) -->
            <div
                v-if="showSelectModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
                @click.self="showSelectModal = false"
            >
                <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl border border-gray-100 space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-black text-gray-900">Choisissez votre association</h2>
                            <p class="text-xs text-gray-500 mt-1">
                                Votre compte (<strong class="text-gray-800">{{ loginEmail }}</strong>) est rattaché à plusieurs associations.
                                Sélectionnez celle à laquelle vous souhaitez accéder.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="showSelectModal = false"
                            class="text-gray-400 hover:text-gray-600 text-lg font-bold leading-none cursor-pointer p-1"
                            aria-label="Fermer"
                        >
                            &times;
                        </button>
                    </div>

                    <div class="space-y-2.5 max-h-80 overflow-y-auto pr-1">
                        <button
                            v-for="s in spaces"
                            :key="`modal:${s.association_id}:${s.space}`"
                            type="button"
                            @click="selectSpace(s)"
                            class="w-full text-left p-4 rounded-xl border border-gray-200 hover:border-[#1B6B4A] hover:bg-emerald-50/40 transition-colors flex items-center justify-between gap-3 cursor-pointer"
                        >
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-gray-900 truncate">{{ s.association_nom }}</p>
                                <p class="text-xs text-gray-500 mt-0.5">
                                    {{ s.space === 'gestion' ? 'Espace de gestion' : 'Espace membre' }}
                                    · {{ s.role_label || (s.space === 'membre' ? 'Membre participant' : 'Gestion') }}
                                </p>
                            </div>
                            <span class="px-3 py-1.5 rounded-lg bg-[#1B6B4A] text-white text-xs font-bold shrink-0">
                                Accéder
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- 1. Espaces & Associations accessibles -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-gray-900">Mes associations rattachées ({{ spaces.length }})</h2>
                </div>

                <div v-if="spaces.length === 0" class="p-6 text-center rounded-xl border border-dashed border-gray-200 text-xs text-gray-500">
                    Aucune association active rattachée à ce compte pour le moment.
                </div>

                <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div
                        v-for="s in spaces"
                        :key="`${s.association_id}:${s.space}`"
                        :class="[
                            'p-4 rounded-xl border flex flex-col justify-between gap-3 transition-colors',
                            isActive(s) ? 'border-[#1B6B4A] bg-emerald-50/40' : 'border-gray-200 bg-white'
                        ]"
                    >
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-sm font-bold text-gray-900">{{ s.association_nom }}</p>
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        s.space === 'gestion' ? 'bg-indigo-100 text-indigo-800' : 'bg-emerald-100 text-emerald-800'
                                    ]"
                                >
                                    {{ s.space === 'gestion' ? 'Espace de gestion' : 'Espace membre' }}
                                </span>
                            </div>
                            <p class="text-xs text-gray-500 mt-1 capitalize">
                                Rôle : <strong class="text-gray-700">{{ s.role_label || (s.space === 'membre' ? 'Membre participant' : 'Gestion') }}</strong>
                            </p>
                        </div>

                        <div class="flex items-center justify-between pt-2 border-t border-gray-100">
                            <span v-if="isActive(s)" class="text-[11px] font-bold text-[#1B6B4A]">
                                Espace actif
                            </span>
                            <span v-else class="text-[11px] text-gray-400">Disponible</span>

                            <button
                                type="button"
                                @click="selectSpace(s)"
                                class="px-3.5 py-1.5 rounded-lg bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer transition-colors"
                            >
                                {{ isActive(s) ? 'Ouvrir' : 'Basculer ici' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Code dynamique de rattachement -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-6 space-y-4">
                    <div>
                        <h2 class="text-sm font-bold text-gray-900">Code de rattachement</h2>
                        <p class="text-xs text-gray-500 mt-1">
                            Ce code temporaire sert uniquement à confirmer le rattachement volontaire d’une adhésion à votre compte.
                        </p>
                    </div>

                    <div v-if="generatedCode" class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 space-y-2">
                        <p class="text-[11px] font-semibold text-emerald-800">Votre code actif :</p>
                        <div class="flex items-center justify-between gap-2">
                            <code class="text-lg font-black tracking-wider text-[#1B6B4A]">{{ generatedCode }}</code>
                            <button
                                type="button"
                                @click="copyCode"
                                class="px-3 py-1.5 rounded-lg bg-white border border-emerald-300 text-xs font-bold text-[#1B6B4A] hover:bg-emerald-100 cursor-pointer"
                            >
                                {{ copied ? 'Copié' : 'Copier' }}
                            </button>
                        </div>
                    </div>

                    <div v-if="codeInfo" class="text-xs text-gray-600 flex items-center justify-between bg-gray-50 rounded-xl px-3.5 py-2.5">
                        <span v-if="remainingSeconds > 0">
                            Expire dans <strong class="text-gray-900">{{ formattedRemaining }}</strong>
                        </span>
                        <span v-else class="text-amber-700 font-semibold">
                            Le code précédent a expiré. Générez-en un nouveau.
                        </span>
                        <button
                            v-if="remainingSeconds > 0"
                            type="button"
                            @click="revokeCode"
                            class="text-red-600 hover:underline font-semibold cursor-pointer"
                        >
                            Révoquer
                        </button>
                    </div>

                    <button
                        type="button"
                        @click="issueCode"
                        class="w-full py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer transition-colors"
                    >
                        Générer un nouveau code
                    </button>
                </div>

                <!-- 3. Rattacher une association en attente -->
                <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-6 space-y-4">
                    <div>
                        <h2 class="text-sm font-bold text-gray-900">Rattacher une association</h2>
                        <p class="text-xs text-gray-500 mt-1">
                            Validez le rattachement d’une fiche membre en attente enregistrée avec votre adresse e-mail.
                        </p>
                    </div>

                    <div v-if="pendingMembers.length === 0" class="p-4 rounded-xl bg-gray-50 border border-gray-100 text-xs text-gray-500">
                        Aucune adhésion en attente de rattachement pour {{ loginEmail }}.
                    </div>

                    <form v-else @submit.prevent="submitRattachement" class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Adhésion à rattacher</label>
                            <select v-model="linkForm.member_id" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs bg-white">
                                <option v-for="m in pendingMembers" :key="m.id" :value="m.id">
                                    {{ m.association_nom || 'Association' }} — {{ m.nom }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Code de rattachement</label>
                            <input v-model="linkForm.code" type="text" required placeholder="Ex : XXXX-XXXX" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs" />
                            <p v-if="linkForm.errors.code" class="text-xs text-red-600 mt-1">{{ linkForm.errors.code }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Votre mot de passe actuel</label>
                            <input v-model="linkForm.current_password" type="password" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs" />
                            <p v-if="linkForm.errors.current_password" class="text-xs text-red-600 mt-1">{{ linkForm.errors.current_password }}</p>
                        </div>
                        <button type="submit" :disabled="linkForm.processing" class="w-full py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold disabled:opacity-50 cursor-pointer">
                            Rattacher cette association
                        </button>
                    </form>
                </div>
            </div>

            <!-- 4. Regrouper deux comptes & 5. E-mail de connexion -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-6 space-y-4">
                    <div>
                        <h2 class="text-sm font-bold text-gray-900">Fusionner mes comptes</h2>
                        <p class="text-xs text-gray-500 mt-1">
                            Regroupez deux comptes vous appartenant tout en conservant séparément les fiches et données financières de chaque association.
                        </p>
                    </div>

                    <form @submit.prevent="submitMerge" class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Email de l’autre compte</label>
                            <input v-model="mergeForm.other_email" type="email" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs" />
                            <p v-if="mergeForm.errors.other_email" class="text-xs text-red-600 mt-1">{{ mergeForm.errors.other_email }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Mot de passe de l’autre compte</label>
                            <input v-model="mergeForm.other_password" type="password" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs" />
                            <p v-if="mergeForm.errors.other_password" class="text-xs text-red-600 mt-1">{{ mergeForm.errors.other_password }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Mot de passe du compte actuel</label>
                            <input v-model="mergeForm.current_password" type="password" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs" />
                            <p v-if="mergeForm.errors.current_password" class="text-xs text-red-600 mt-1">{{ mergeForm.errors.current_password }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Compte principal à conserver</label>
                            <select v-model="mergeForm.keep" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs bg-white">
                                <option value="current">Conserver le compte actuel ({{ loginEmail }})</option>
                                <option value="other">Conserver l’autre compte</option>
                            </select>
                        </div>
                        <button type="submit" :disabled="mergeForm.processing" class="w-full py-2.5 rounded-xl border border-[#1B6B4A] text-[#1B6B4A] hover:bg-emerald-50 text-xs font-bold disabled:opacity-50 cursor-pointer">
                            Envoyer la confirmation de regroupement
                        </button>
                    </form>
                </div>

                <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-6 space-y-4">
                    <div>
                        <h2 class="text-sm font-bold text-gray-900">E-mail de connexion protégé</h2>
                        <p class="text-xs text-gray-500 mt-1">
                            Seul vous pouvez modifier l’adresse e-mail de votre compte commun après confirmation.
                        </p>
                    </div>

                    <form @submit.prevent="submitEmailChange" class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Nouvelle adresse e-mail</label>
                            <input v-model="emailForm.new_email" type="email" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs" />
                            <p v-if="emailForm.errors.new_email" class="text-xs text-red-600 mt-1">{{ emailForm.errors.new_email }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Mot de passe actuel</label>
                            <input v-model="emailForm.current_password" type="password" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs" />
                            <p v-if="emailForm.errors.current_password" class="text-xs text-red-600 mt-1">{{ emailForm.errors.current_password }}</p>
                        </div>
                        <button type="submit" :disabled="emailForm.processing" class="w-full py-2.5 rounded-xl bg-gray-900 hover:bg-gray-800 text-white text-xs font-bold disabled:opacity-50 cursor-pointer">
                            Demander le changement d’e-mail
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </component>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { router, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import MemberLayout from '@/Layouts/MemberLayout.vue'

const props = defineProps({
    spaces: { type: Array, default: () => [] },
    activeAssociationId: { type: [Number, String], default: null },
    activeSpace: { type: String, default: null },
    loginEmail: { type: String, default: '' },
    pendingMembers: { type: Array, default: () => [] },
    codeInfo: { type: Object, default: null },
    generatedCode: { type: String, default: null },
    promptSelectModal: { type: Boolean, default: false },
})

const page = usePage()
const layoutComponent = computed(() => (page.props.auth?.user ? AppLayout : MemberLayout))
const showSelectModal = ref(Boolean(props.promptSelectModal && props.spaces.length > 1))

const copied = ref(false)
const nowTick = ref(Date.now())
let timer = null

onMounted(() => {
    timer = window.setInterval(() => {
        nowTick.value = Date.now()
    }, 1000)
})

onUnmounted(() => {
    if (timer) window.clearInterval(timer)
})

const remainingSeconds = computed(() => {
    if (!props.codeInfo?.expires_at) return 0
    const diff = Math.floor((new Date(props.codeInfo.expires_at).getTime() - nowTick.value) / 1000)
    return Math.max(0, diff)
})

const formattedRemaining = computed(() => {
    const m = Math.floor(remainingSeconds.value / 60)
    const s = remainingSeconds.value % 60
    return `${m}:${String(s).padStart(2, '0')}`
})

function isActive(space) {
    return Number(props.activeAssociationId) === Number(space.association_id)
        && props.activeSpace === space.space
}

function selectSpace(space) {
    router.post('/mes-associations/selectionner', {
        association_id: space.association_id,
        space: space.space,
    })
}

function issueCode() {
    router.post('/mes-associations/code', {}, { preserveScroll: true })
}

function revokeCode() {
    router.post('/mes-associations/code/revoquer', {}, { preserveScroll: true })
}

async function copyCode() {
    if (!props.generatedCode) return
    try {
        await navigator.clipboard.writeText(props.generatedCode)
        copied.value = true
        setTimeout(() => { copied.value = false }, 2000)
    } catch {
    }
}

const linkForm = useForm({
    member_id: props.pendingMembers?.[0]?.id ?? null,
    code: '',
    current_password: '',
})

function submitRattachement() {
    linkForm.post('/mes-associations/rattacher', {
        preserveScroll: true,
        onSuccess: () => linkForm.reset('code', 'current_password'),
    })
}

const mergeForm = useForm({
    other_email: '',
    other_password: '',
    current_password: '',
    keep: 'current',
})

function submitMerge() {
    mergeForm.post('/mes-associations/fusion', {
        preserveScroll: true,
        onSuccess: () => mergeForm.reset('other_password', 'current_password'),
    })
}

const emailForm = useForm({
    new_email: '',
    current_password: '',
})

function submitEmailChange() {
    emailForm.post('/mes-associations/email', {
        preserveScroll: true,
        onSuccess: () => emailForm.reset('current_password'),
    })
}
</script>
