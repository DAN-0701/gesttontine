<template>
    <AppLayout>
        <div class="max-w-5xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Charte et Organisation</h1>
                <p class="text-xs text-gray-500 mt-1">
                    Consultez les informations de votre association. Chaque bloc se modifie et s'enregistre séparément.
                </p>
            </div>

            <!-- ===================== CONSULTATION ===================== -->
            <section class="space-y-3">
                <h2 class="text-[11px] font-bold uppercase tracking-wide text-gray-400 px-1">Consultation</h2>

                <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs divide-y divide-gray-100">
                    <!-- Identité + logo -->
                    <div class="p-5 flex flex-wrap items-start gap-5">
                        <div class="w-20 h-20 rounded-2xl border border-gray-200 bg-[#F5F5F0] flex items-center justify-center overflow-hidden shrink-0">
                            <img v-if="association?.logo_url" :src="association.logo_url" alt="Logo" class="w-full h-full object-contain" />
                            <span v-else class="text-2xl font-black text-[#1B6B4A]">
                                {{ initiales }}
                            </span>
                        </div>

                        <div class="flex-1 min-w-[220px] space-y-2">
                            <div>
                                <p class="text-[11px] uppercase text-gray-400 font-bold">Identité</p>
                                <p class="text-lg font-black text-gray-900">{{ association?.nom || '—' }}</p>
                                <p class="text-xs text-gray-500">N° de dépôt : {{ association?.numero_depot || '—' }}</p>
                            </div>
                            <div class="text-xs text-gray-600 grid sm:grid-cols-2 gap-x-6 gap-y-1">
                                <p><span class="text-gray-400">Téléphone :</span> {{ association?.telephone || '—' }}</p>
                                <p><span class="text-gray-400">Email :</span> {{ association?.email || '—' }}</p>
                                <p class="sm:col-span-2"><span class="text-gray-400">Adresse :</span> {{ association?.adresse || '—' }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Charte -->
                    <div class="p-5 space-y-2">
                        <div>
                            <p class="text-[11px] uppercase text-gray-400 font-bold">Charte de l'association</p>
                        </div>
                        <div
                            v-if="charte?.doc_charte"
                            class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 rounded-xl border border-emerald-200 bg-emerald-50/70 p-4"
                        >
                            <div class="flex items-center gap-3">
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white text-[#1B6B4A] shadow-sm">
                                    <FileText class="h-5 w-5" />
                                </span>
                                <div>
                                    <p class="text-sm font-bold text-gray-900">Document de la charte enregistré</p>
                                    <p class="mt-0.5 text-xs text-gray-600">Le fichier PDF de l'association est disponible.</p>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <a
                                    :href="urlDocument(charte.doc_charte_url, charte.doc_charte)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-[#1B6B4A] px-4 py-2.5 text-xs font-bold text-white transition-colors hover:bg-[#145338]"
                                >
                                    <span>Consulter le document</span>
                                    <ExternalLink class="h-3.5 w-3.5" />
                                </a>
                                <a
                                    v-if="canDownloadDocuments"
                                    href="/administration/charte/documents/charte/telecharger"
                                    class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg border border-emerald-200 bg-white px-4 py-2.5 text-xs font-bold text-[#1B6B4A] transition-colors hover:bg-emerald-50"
                                >
                                    <Download class="h-3.5 w-3.5" />
                                    <span>Télécharger</span>
                                </a>
                            </div>
                        </div>
                        <div v-else class="flex items-center gap-3 rounded-xl border border-dashed border-gray-300 bg-gray-50 px-4 py-3.5">
                            <FileText class="h-5 w-5 shrink-0 text-gray-400" />
                            <p class="text-xs text-gray-500">Aucun document PDF de charte n'a été importé.</p>
                        </div>
                        <p v-if="charte?.contenu" class="text-xs text-gray-700 whitespace-pre-line leading-relaxed">{{ charte.contenu }}</p>
                        <p v-else class="text-xs text-gray-400 italic">Aucun texte de charte enregistré.</p>
                    </div>

                    <!-- Organigramme -->
                    <div class="p-5 space-y-2">
                        <div>
                            <p class="text-[11px] uppercase text-gray-400 font-bold">Organigramme de l'association</p>
                        </div>
                        <div
                            v-if="charte?.doc_organigramme"
                            class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 rounded-xl border border-blue-200 bg-blue-50/70 p-4"
                        >
                            <div class="flex items-center gap-3">
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white text-blue-700 shadow-sm">
                                    <FileText class="h-5 w-5" />
                                </span>
                                <div>
                                    <p class="text-sm font-bold text-gray-900">Document de l'organigramme enregistré</p>
                                    <p class="mt-0.5 text-xs text-gray-600">Le fichier PDF de l'organisation est disponible.</p>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <a
                                    :href="urlDocument(charte.doc_organigramme_url, charte.doc_organigramme)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-blue-700 px-4 py-2.5 text-xs font-bold text-white transition-colors hover:bg-blue-800"
                                >
                                    <span>Consulter le document</span>
                                    <ExternalLink class="h-3.5 w-3.5" />
                                </a>
                                <a
                                    v-if="canDownloadDocuments"
                                    href="/administration/charte/documents/organigramme/telecharger"
                                    class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg border border-blue-200 bg-white px-4 py-2.5 text-xs font-bold text-blue-700 transition-colors hover:bg-blue-50"
                                >
                                    <Download class="h-3.5 w-3.5" />
                                    <span>Télécharger</span>
                                </a>
                            </div>
                        </div>
                        <div v-else class="flex items-center gap-3 rounded-xl border border-dashed border-gray-300 bg-gray-50 px-4 py-3.5">
                            <FileText class="h-5 w-5 shrink-0 text-gray-400" />
                            <p class="text-xs text-gray-500">Aucun document PDF d'organigramme n'a été importé.</p>
                        </div>
                        <p v-if="charte?.contenu_organigramme" class="text-xs text-gray-700 whitespace-pre-line leading-relaxed">{{ charte.contenu_organigramme }}</p>
                        <p v-else class="text-xs text-gray-400 italic">Aucune description de l'organigramme enregistrée.</p>
                    </div>

                    <!-- Informations administratives -->
                    <div class="p-5 space-y-2">
                        <p class="text-[11px] uppercase text-gray-400 font-bold">Informations administratives</p>
                        <p v-if="association?.informations_admin" class="text-xs text-gray-700 whitespace-pre-line leading-relaxed">{{ association.informations_admin }}</p>
                        <p v-else class="text-xs text-gray-400 italic">Aucune information administrative enregistrée.</p>
                    </div>
                </div>
            </section>

            <!-- ===================== MODIFICATIONS ===================== -->
            <section v-if="canEdit" class="space-y-4">
                <h2 class="text-[11px] font-bold uppercase tracking-wide text-gray-400 px-1">Modifications</h2>

                <!-- Bloc 1 : Identité / coordonnées -->
                <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-5 space-y-4">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">Identité & coordonnées</h3>
                        <p class="text-[11px] text-gray-500">Nom, numéro de dépôt, téléphone, email et adresse.</p>
                    </div>
                    <form @submit.prevent="saveIdentite" class="grid sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nom de l'association <span class="text-red-500">*</span></label>
                            <input v-model="identite.nom" type="text" required class="w-full px-3 py-2 border rounded-lg text-xs bg-white" />
                            <p v-if="identite.errors.nom" class="text-xs text-red-600 mt-1">{{ identite.errors.nom }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Numéro de dépôt</label>
                            <input v-model="identite.numero_depot" type="text" class="w-full px-3 py-2 border rounded-lg text-xs bg-white" />
                            <p v-if="identite.errors.numero_depot" class="text-xs text-red-600 mt-1">{{ identite.errors.numero_depot }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Téléphone</label>
                            <input v-model="identite.telephone" type="text" class="w-full px-3 py-2 border rounded-lg text-xs bg-white" />
                            <p v-if="identite.errors.telephone" class="text-xs text-red-600 mt-1">{{ identite.errors.telephone }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Email</label>
                            <input v-model="identite.email" type="email" class="w-full px-3 py-2 border rounded-lg text-xs bg-white" />
                            <p v-if="identite.errors.email" class="text-xs text-red-600 mt-1">{{ identite.errors.email }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Adresse</label>
                            <input v-model="identite.adresse" type="text" class="w-full px-3 py-2 border rounded-lg text-xs bg-white" />
                            <p v-if="identite.errors.adresse" class="text-xs text-red-600 mt-1">{{ identite.errors.adresse }}</p>
                        </div>
                        <div class="sm:col-span-2 flex justify-end">
                            <button type="submit" :disabled="identite.processing" class="px-6 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold transition-all disabled:opacity-50 cursor-pointer">
                                {{ identite.processing ? 'Enregistrement...' : 'Enregistrer l\'identité' }}
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Bloc 2 : Logo -->
                <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-5 space-y-4">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">Logo</h3>
                        <p class="text-[11px] text-gray-500">PNG, JPG ou WEBP — 2 Mo maximum. Affiché sur les reçus.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-4">
                        <div class="w-20 h-20 rounded-2xl border border-gray-200 bg-[#F5F5F0] flex items-center justify-center overflow-hidden shrink-0">
                            <img v-if="logoPreview" :src="logoPreview" alt="Logo" class="w-full h-full object-contain" />
                            <span v-else class="text-2xl font-black text-[#1B6B4A]">{{ initiales }}</span>
                        </div>
                        <div class="flex-1 min-w-[220px] space-y-2">
                            <input
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                @change="onLogoChange"
                                class="w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#1B6B4A]/10 file:text-[#1B6B4A] hover:file:bg-[#1B6B4A]/20 cursor-pointer"
                            />
                            <p v-if="logo.errors.logo" class="text-xs text-red-600">{{ logo.errors.logo }}</p>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    @click="saveLogo"
                                    :disabled="logo.processing || !logo.logo"
                                    class="px-5 py-2 rounded-lg bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold disabled:opacity-50 cursor-pointer"
                                >
                                    {{ logo.processing ? 'Enregistrement...' : 'Enregistrer le logo' }}
                                </button>
                                <button
                                    v-if="association?.logo_url"
                                    type="button"
                                    @click="removeLogo"
                                    :disabled="logoProcessing"
                                    class="px-5 py-2 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 text-xs font-bold disabled:opacity-50 cursor-pointer"
                                >
                                    Supprimer le logo
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bloc 3 : Charte -->
                <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-5 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-bold text-gray-900">Charte (fichier + texte)</h3>
                            <p class="text-[11px] text-gray-500">Téléversez un PDF et/ou saisissez le texte de la charte.</p>
                        </div>
                        <a v-if="charte?.doc_charte" :href="`/storage/${charte.doc_charte}`" target="_blank" class="text-xs font-bold text-[#1B6B4A] hover:underline">
                            Voir le PDF actuel →
                        </a>
                    </div>
                    <form @submit.prevent="saveCharte" class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Fichier PDF de la charte</label>
                            <input
                                type="file"
                                accept=".pdf"
                                @change="charteForm.doc_charte = $event.target.files[0] || null"
                                class="w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#1B6B4A]/10 file:text-[#1B6B4A] hover:file:bg-[#1B6B4A]/20 cursor-pointer"
                            />
                            <p v-if="charteForm.errors.doc_charte" class="text-xs text-red-600 mt-1">{{ charteForm.errors.doc_charte }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Texte intégral de la charte</label>
                            <textarea v-model="charteForm.contenu" rows="5" placeholder="Règles et statuts..." class="w-full px-3 py-2 border rounded-lg text-xs bg-white"></textarea>
                            <p v-if="charteForm.errors.contenu" class="text-xs text-red-600 mt-1">{{ charteForm.errors.contenu }}</p>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" :disabled="charteForm.processing" class="px-6 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold transition-all disabled:opacity-50 cursor-pointer">
                                {{ charteForm.processing ? 'Enregistrement...' : 'Enregistrer la charte' }}
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Bloc 4 : Organigramme -->
                <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-5 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-bold text-gray-900">Organigramme (fichier + texte)</h3>
                            <p class="text-[11px] text-gray-500">Téléversez un PDF et/ou décrivez l'organisation.</p>
                        </div>
                        <a v-if="charte?.doc_organigramme" :href="`/storage/${charte.doc_organigramme}`" target="_blank" class="text-xs font-bold text-[#1B6B4A] hover:underline">
                            Voir le PDF actuel →
                        </a>
                    </div>
                    <form @submit.prevent="saveOrganigramme" class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Fichier PDF de l'organigramme</label>
                            <input
                                type="file"
                                accept=".pdf"
                                @change="organigrammeForm.doc_organigramme = $event.target.files[0] || null"
                                class="w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#1B6B4A]/10 file:text-[#1B6B4A] hover:file:bg-[#1B6B4A]/20 cursor-pointer"
                            />
                            <p v-if="organigrammeForm.errors.doc_organigramme" class="text-xs text-red-600 mt-1">{{ organigrammeForm.errors.doc_organigramme }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Description textuelle de l'organigramme</label>
                            <textarea v-model="organigrammeForm.contenu_organigramme" rows="4" placeholder="Président : ..., Trésorier : ..., Secrétaire : ..." class="w-full px-3 py-2 border rounded-lg text-xs bg-white"></textarea>
                            <p v-if="organigrammeForm.errors.contenu_organigramme" class="text-xs text-red-600 mt-1">{{ organigrammeForm.errors.contenu_organigramme }}</p>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" :disabled="organigrammeForm.processing" class="px-6 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold transition-all disabled:opacity-50 cursor-pointer">
                                {{ organigrammeForm.processing ? 'Enregistrement...' : 'Enregistrer l\'organigramme' }}
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Bloc 5 : Informations administratives -->
                <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-5 space-y-4">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">Informations administratives</h3>
                        <p class="text-[11px] text-gray-500">Numéro d'agrément, IFU, RCCM, coordonnées bancaires, etc.</p>
                    </div>
                    <form @submit.prevent="saveInformations" class="space-y-3">
                        <textarea v-model="informations.informations_admin" rows="4" placeholder="Numéro d'agrément, IFU, RCCM, coordonnées bancaires, etc." class="w-full px-3 py-2 border rounded-lg text-xs bg-white"></textarea>
                        <p v-if="informations.errors.informations_admin" class="text-xs text-red-600 mt-1">{{ informations.errors.informations_admin }}</p>
                        <div class="flex justify-end">
                            <button type="submit" :disabled="informations.processing" class="px-6 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold transition-all disabled:opacity-50 cursor-pointer">
                                {{ informations.processing ? 'Enregistrement...' : 'Enregistrer les informations' }}
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Bloc 6 : Règle d'utilisation de la caution -->
                <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-5 space-y-4">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">Utilisation automatique de la caution</h3>
                        <p class="text-[11px] text-gray-500">
                            Choisissez si la caution d'un membre peut être utilisée automatiquement pour couvrir une cotisation impayée lorsque le délai de tolérance est dépassé.
                            Si l'option est désactivée, un utilisateur autorisé devra déclencher manuellement le paiement par caution.
                        </p>
                    </div>
                    <form @submit.prevent="saveCautionAutomatique" class="space-y-3">
                        <label class="flex items-start gap-3 p-3 rounded-xl border border-gray-200 bg-gray-50 cursor-pointer">
                            <input type="checkbox" v-model="cautionAuto.utilisation_automatique_caution" class="mt-0.5 rounded text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                            <div>
                                <p class="text-xs font-semibold text-gray-900">Autoriser le prélèvement automatique sur la caution en cas d'impayé</p>
                                <p class="text-[11px] text-gray-500 mt-0.5">Le montant est plafonné au solde disponible. Aucune reconstitution n'est imposée.</p>
                            </div>
                        </label>
                        <p v-if="cautionAuto.errors.utilisation_automatique_caution" class="text-xs text-red-600 mt-1">{{ cautionAuto.errors.utilisation_automatique_caution }}</p>
                        <div class="flex justify-end">
                            <button type="submit" :disabled="cautionAuto.processing" class="px-6 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold transition-all disabled:opacity-50 cursor-pointer">
                                {{ cautionAuto.processing ? 'Enregistrement...' : 'Enregistrer le paramètre' }}
                            </button>
                        </div>
                    </form>
                </div>            </section>
            <ConfirmModal
                :show="confirmState.show"
                :title="confirmState.title"
                :message="confirmState.message"
                :confirm-text="confirmState.confirmText"
                :is-danger="confirmState.isDanger"
                @confirm="confirmAction"
                @cancel="confirmState.show = false"
            />
        </div>
    </AppLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useForm, router } from '@inertiajs/vue3'
import { Download, ExternalLink, FileText } from 'lucide-vue-next'
import AppLayout from '@/Layouts/AppLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'

const props = defineProps({
    charte: Object,
    association: Object,
    canEdit: { type: Boolean, default: false },
    canDownloadDocuments: { type: Boolean, default: false },
    utilisationAutomatiqueCaution: { type: Boolean, default: false },
})

const initiales = computed(() =>
    (props.association?.nom || 'A').slice(0, 2).toUpperCase(),
)

/* --------------------------- Consultation --------------------------- */

const logoPreview = ref(props.association?.logo_url || null)

function urlDocument(url, path) {
    if (url) return url
    if (!path) return null
    return path.startsWith('/storage/') ? path : `/storage/${path}`
}

/* --------------------------- Bloc identité --------------------------- */

const identite = useForm({
    nom: props.association?.nom || '',
    numero_depot: props.association?.numero_depot || '',
    adresse: props.association?.adresse || '',
    telephone: props.association?.telephone || '',
    email: props.association?.email || '',
})

function saveIdentite() {
    identite.post('/administration/charte/identite', { preserveScroll: true })
}

/* ----------------------------- Bloc logo ----------------------------- */

const logo = useForm({ logo: null })

function onLogoChange(event) {
    const file = event.target.files?.[0] || null
    logo.logo = file
    logoPreview.value = file ? URL.createObjectURL(file) : (props.association?.logo_url || null)
}

function saveLogo() {
    logo.post('/administration/charte/logo', {
        forceFormData: true,
        preserveScroll: true,
    })
}

const logoProcessing = ref(false)
const confirmState = ref({ show: false, title: '', message: '', confirmText: 'Confirmer', isDanger: false, action: null })
function askConfirm({ title, message, confirmText = 'Confirmer', isDanger = false, action }) { confirmState.value = { show: true, title, message, confirmText, isDanger, action } }
function confirmAction() { const action = confirmState.value.action; confirmState.value.show = false; if (action) action() }

function removeLogo() {
    askConfirm({
        title: "Supprimer le logo",
        message: "Supprimer définitivement le logo de l'association ?",
        confirmText: 'Supprimer',
        isDanger: true,
        action: () => router.delete('/administration/charte/logo', {
            preserveScroll: true,
            onStart: () => { logoProcessing.value = true },
            onFinish: () => { logoProcessing.value = false },
            onSuccess: () => {
                logoPreview.value = null
                logo.reset()
            },
        }),
    })
}

/* ----------------------------- Bloc charte ---------------------------- */

const charteForm = useForm({
    doc_charte: null,
    contenu: props.charte?.contenu || '',
})

function saveCharte() {
    charteForm.post('/administration/charte/document', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => charteForm.reset('doc_charte'),
    })
}

/* -------------------------- Bloc organigramme ------------------------- */

const organigrammeForm = useForm({
    doc_organigramme: null,
    contenu_organigramme: props.charte?.contenu_organigramme || '',
})

function saveOrganigramme() {
    organigrammeForm.post('/administration/charte/organigramme', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => organigrammeForm.reset('doc_organigramme'),
    })
}

/* --------------------- Bloc informations admin ------------------------ */

const informations = useForm({
    informations_admin: props.association?.informations_admin || '',
})

function saveInformations() {
    informations.post('/administration/charte/informations', { preserveScroll: true })
}

/* ------------------------ Bloc caution auto ------------------------ */

const cautionAuto = useForm({
    utilisation_automatique_caution: !!props.utilisationAutomatiqueCaution,
})

function saveCautionAutomatique() {
    cautionAuto.post('/administration/charte/caution-automatique', { preserveScroll: true })
}
</script>
