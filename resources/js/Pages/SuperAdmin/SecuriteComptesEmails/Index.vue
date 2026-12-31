<template>
    <SuperAdminLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2">
                    <ShieldCheck class="w-6 h-6 text-[#1B6B4A]" />
                    Sécurité des comptes et e-mails
                </h1>
                <p class="text-xs text-gray-500 mt-1">
                    Durées de validité, modèles d'e-mails et paramètres d'envoi. Les limites sont vérifiées côté serveur et s'appliquent aux nouveaux codes et liens.
                </p>
            </div>

            <div class="flex flex-wrap gap-2 border-b border-gray-200">
                <button
                    v-for="onglet in onglets"
                    :key="onglet.cle"
                    type="button"
                    @click="actif = onglet.cle"
                    :class="[
                        'px-4 py-2.5 text-xs font-bold border-b-2 transition-colors cursor-pointer',
                        actif === onglet.cle
                            ? 'border-[#1B6B4A] text-[#1B6B4A]'
                            : 'border-transparent text-gray-500 hover:text-gray-800'
                    ]"
                >
                    {{ onglet.label }}
                </button>
            </div>

            <!-- Onglet 1 : Durées de validité -->
            <div v-if="actif === 'durees'" class="bg-white rounded-2xl border border-gray-200 p-5 shadow-2xs space-y-4">
                <div>
                    <h2 class="text-sm font-black text-gray-900">Durées de validité</h2>
                    <p class="text-[11px] text-gray-500 mt-0.5">
                        Toute valeur hors bornes est ramenée à la limite serveur. Le changement prend effet uniquement sur les nouveaux codes, mots de passe et liens émis.
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div
                        v-for="(regle, cle) in definitionsDurees"
                        :key="cle"
                        class="border border-gray-200 rounded-xl p-4 space-y-2"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-gray-900">{{ regle.label }}</span>
                            <span class="text-[10px] font-semibold text-gray-400">{{ regle.min }} – {{ regle.max }} {{ regle.unite }}</span>
                        </div>
                        <p class="text-[11px] text-gray-500 leading-snug">{{ regle.description }}</p>
                        <div class="flex items-center gap-2">
                            <input
                                type="number"
                                v-model.number="formDurees[cle]"
                                :min="regle.min"
                                :max="regle.max"
                                class="w-28 px-3 py-1.5 rounded-lg border border-gray-300 text-xs text-gray-900"
                            />
                            <span class="text-[11px] text-gray-500">{{ regle.unite }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button
                        type="button"
                        @click="enregistrerDurees"
                        :disabled="formDurees.processing"
                        class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                    >
                        Enregistrer les durées
                    </button>
                </div>
            </div>

            <!-- Onglet 1b : Limites de tentatives -->
            <div v-else-if="actif === 'limites'" class="bg-white rounded-2xl border border-gray-200 p-5 shadow-2xs space-y-4">
                <div>
                    <h2 class="text-sm font-black text-gray-900">Limites de tentatives</h2>
                    <p class="text-[11px] text-gray-500 mt-0.5">
                        Configurez les seuils de tentatives (connexion, mot de passe oublié, vérification et renvoi de code MFA). Les bornes sont imposées côté serveur.
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div
                        v-for="(regle, cle) in definitionsLimites"
                        :key="cle"
                        class="border border-gray-200 rounded-xl p-4 space-y-2"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-gray-900">{{ regle.label }}</span>
                            <span class="text-[10px] font-semibold text-gray-400">{{ regle.min }} – {{ regle.max }}</span>
                        </div>
                        <p class="text-[11px] text-gray-500 leading-snug">{{ regle.description }}</p>
                        <div class="flex items-center gap-2">
                            <input
                                type="number"
                                v-model.number="formLimites[cle]"
                                :min="regle.min"
                                :max="regle.max"
                                class="w-28 px-3 py-1.5 rounded-lg border border-gray-300 text-xs text-gray-900"
                            />
                            <span class="text-[11px] text-gray-500">{{ regle.unite }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button
                        type="button"
                        @click="enregistrerLimites"
                        :disabled="formLimites.processing"
                        class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                    >
                        Enregistrer les limites
                    </button>
                </div>
            </div>

            <!-- Onglet 2 : Modèles d'e-mails -->
            <div v-else-if="actif === 'modeles'" class="space-y-4">
                <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-2xs space-y-3">
                    <div>
                        <h2 class="text-sm font-black text-gray-900">Modèles d'e-mails</h2>
                        <p class="text-[11px] text-gray-500 mt-0.5">
                            Seules les variables listées sont autorisées (<span v-pre>{{variable}}</span>). Aucun balisage ni expression arbitraire n'est accepté.
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="(modele, cle) in modeles"
                            :key="cle"
                            type="button"
                            @click="selectionnerModele(cle)"
                            :class="[
                                'px-3 py-2 rounded-xl border text-xs font-bold cursor-pointer',
                                cleModele === cle
                                    ? 'bg-[#E8F0EC] border-[#1B6B4A] text-[#1B6B4A]'
                                    : 'border-gray-200 text-gray-600 hover:bg-gray-50'
                            ]"
                        >
                            {{ modele.label }}
                            <span v-if="modele.personnalise" class="ml-1 text-[10px] text-emerald-700">• personnalisé</span>
                        </button>
                    </div>
                </div>

                <div v-if="cleModele" class="bg-white rounded-2xl border border-gray-200 p-5 shadow-2xs space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-sm font-bold text-gray-900">{{ modeles[cleModele].label }}</h3>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                @click="apercuModele"
                                class="px-3 py-1.5 rounded-lg border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                Aperçu de test
                            </button>
                            <button
                                type="button"
                                @click="restaurerModele"
                                class="px-3 py-1.5 rounded-lg border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                Restaurer le défaut
                            </button>
                        </div>
                    </div>

                    <div class="text-[11px] text-gray-500">
                        Variables autorisées :
                        <code v-for="v in modeles[cleModele].variables" :key="v" class="ml-1 px-1.5 py-0.5 bg-gray-100 rounded text-[10px]">&#123;&#123;{{ v }}&#125;&#125;</code>
                    </div>

                    <label class="block space-y-1">
                        <span class="text-[11px] font-bold text-gray-600 uppercase">Objet</span>
                        <input
                            type="text"
                            v-model="formModele.sujet"
                            class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900"
                        />
                    </label>

                    <label class="block space-y-1">
                        <span class="text-[11px] font-bold text-gray-600 uppercase">Corps (texte brut)</span>
                        <textarea
                            v-model="formModele.corps"
                            rows="8"
                            class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 font-mono"
                        ></textarea>
                    </label>

                    <p v-if="erreurModele" class="text-xs font-semibold text-red-600">{{ erreurModele }}</p>

                    <div class="flex justify-end">
                        <button
                            type="button"
                            @click="enregistrerModele"
                            :disabled="formModele.processing"
                            class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                        >
                            Enregistrer le modèle
                        </button>
                    </div>

                    <div v-if="apercu" class="border-t border-gray-100 pt-4 space-y-2">
                        <p class="text-[11px] font-bold text-gray-600 uppercase">Aperçu (données d'exemple)</p>
                        <div class="bg-gray-50 rounded-xl p-3 text-xs text-gray-800 space-y-1">
                            <p class="font-bold">Objet : {{ apercu.sujet }}</p>
                            <pre class="whitespace-pre-wrap font-sans">{{ apercu.corps }}</pre>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Onglet 3 : Paramètres d'envoi -->
            <div v-else class="bg-white rounded-2xl border border-gray-200 p-5 shadow-2xs space-y-5">
                <div>
                    <h2 class="text-sm font-black text-gray-900">Paramètres d'envoi</h2>
                    <p class="text-[11px] text-gray-500 mt-0.5">
                        Les identifiants SMTP et clés API restent exclusivement dans l'environnement serveur : ils ne sont jamais affichés ni journalisés.
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                    <div class="p-3 rounded-xl bg-gray-50 border border-gray-200">
                        <p class="text-[10px] font-bold text-gray-400 uppercase">Transport</p>
                        <p class="font-bold text-gray-900 mt-1">{{ parametresEnvoi.mailer }}</p>
                    </div>
                    <div class="p-3 rounded-xl bg-gray-50 border border-gray-200">
                        <p class="text-[10px] font-bold text-gray-400 uppercase">Expéditeur</p>
                        <p class="font-bold text-gray-900 mt-1">{{ parametresEnvoi.from_name || '—' }}</p>
                        <p class="text-[11px] text-gray-500">{{ parametresEnvoi.from_address || '—' }}</p>
                    </div>
                    <div class="p-3 rounded-xl bg-gray-50 border border-gray-200">
                        <p class="text-[10px] font-bold text-gray-400 uppercase">Secrets</p>
                        <p class="font-bold text-emerald-700 mt-1">Jamais exposés</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4">
                    <div>
                        <p class="text-xs font-bold text-gray-900">Envoi des e-mails de sécurité</p>
                        <p class="text-[11px] text-gray-500">Désactiver bloque les envois non critiques tant que la configuration serveur n'est pas prête.</p>
                    </div>
                    <button
                        type="button"
                        @click="basculerEnvoi"
                        :class="[
                            'px-3.5 py-2 rounded-xl text-xs font-bold cursor-pointer',
                            parametresEnvoi.envoi_actif
                                ? 'bg-emerald-100 text-emerald-800'
                                : 'bg-red-100 text-red-800'
                        ]"
                    >
                        {{ parametresEnvoi.envoi_actif ? 'Activé — désactiver' : 'Désactivé — activer' }}
                    </button>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4">
                    <p class="text-[11px] text-gray-500">Un e-mail de test est adressé uniquement à votre propre compte Super Admin.</p>
                    <button
                        type="button"
                        @click="envoyerTest"
                        class="px-4 py-2 rounded-xl border border-[#1B6B4A] text-[#1B6B4A] hover:bg-emerald-50 text-xs font-bold cursor-pointer"
                    >
                        Envoyer un e-mail de test
                    </button>
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { ref, reactive } from 'vue'
import { router } from '@inertiajs/vue3'
import { ShieldCheck } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'

const props = defineProps({
    definitionsDurees: { type: Object, required: true },
    durees: { type: Object, required: true },
    definitionsLimites: { type: Object, default: () => ({}) },
    limites: { type: Object, default: () => ({}) },
    modeles: { type: Object, required: true },
    parametresEnvoi: { type: Object, required: true },
})

const onglets = [
    { cle: 'durees', label: 'Durées de validité' },
    { cle: 'limites', label: 'Limites de tentatives' },
    { cle: 'modeles', label: "Modèles d'e-mails" },
    { cle: 'envoi', label: "Paramètres d'envoi" },
]
const actif = ref('durees')

const formDurees = reactive({ ...props.durees })
formDurees.processing = false

function enregistrerDurees() {
    const payload = {}
    for (const cle of Object.keys(props.definitionsDurees)) {
        payload[cle] = Number(formDurees[cle])
    }
    router.post('/super-admin/securite-comptes-emails/durees', payload, { preserveScroll: true })
}

const formLimites = reactive({ ...props.limites })
formLimites.processing = false

function enregistrerLimites() {
    const payload = {}
    for (const cle of Object.keys(props.definitionsLimites)) {
        payload[cle] = Number(formLimites[cle])
    }
    router.post('/super-admin/securite-comptes-emails/limites', payload, { preserveScroll: true })
}

const cleModele = ref(Object.keys(props.modeles)[0] || null)
const formModele = reactive({ sujet: '', corps: '' })
const erreurModele = ref('')
const apercu = ref(null)
formModele.processing = false

function selectionnerModele(cle) {
    cleModele.value = cle
    formModele.sujet = props.modeles[cle].sujet
    formModele.corps = props.modeles[cle].corps
    erreurModele.value = ''
    apercu.value = null
}
selectionnerModele(cleModele.value)

function enregistrerModele() {
    erreurModele.value = ''
    router.post('/super-admin/securite-comptes-emails/modeles', {
        cle: cleModele.value,
        sujet: formModele.sujet,
        corps: formModele.corps,
    }, {
        preserveScroll: true,
        onError: (errors) => { erreurModele.value = errors.modele || '' },
        onSuccess: () => { apercu.value = null },
    })
}

function restaurerModele() {
    erreurModele.value = ''
    router.post('/super-admin/securite-comptes-emails/modeles/restaurer', { cle: cleModele.value }, { preserveScroll: true })
}

async function apercuModele() {
    erreurModele.value = ''
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || ''
    const res = await fetch('/super-admin/securite-comptes-emails/modeles/apercu', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ cle: cleModele.value, sujet: formModele.sujet, corps: formModele.corps }),
    })
    const data = await res.json()
    if (res.ok) {
        apercu.value = data
    } else {
        erreurModele.value = data.message || 'Aperçu indisponible.'
    }
}

function basculerEnvoi() {
    router.post('/super-admin/securite-comptes-emails/envoi-actif', {
        envoi_actif: !props.parametresEnvoi.envoi_actif,
    }, { preserveScroll: true })
}

function envoyerTest() {
    router.post('/super-admin/securite-comptes-emails/test-email', {}, { preserveScroll: true })
}
</script>
