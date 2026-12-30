<template>
  <SuperAdminLayout>
    <div class="max-w-3xl mx-auto space-y-6">
      <div>
        <h1 class="text-2xl font-black text-gray-900">Configuration de l'application</h1>
        <p class="text-sm text-gray-500 mt-1">Modifiez le nom et le logo affichés par l'application (titre navigateur, pages de connexion/espaces). Aucun changement de code nécessaire.</p>
      </div>

      <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
        <form @submit.prevent="submit" class="space-y-6">
          <div>
            <label class="block text-xs font-bold text-gray-700 mb-1.5">Nom / titre de l'application</label>
            <input
              v-model="form.app_nom"
              type="text"
              maxlength="80"
              class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-[#1B6B4A]/20 focus:border-[#1B6B4A] outline-none"
              placeholder="Ex. : Gestion de Tontine"
              required
            />
            <p v-if="form.errors.app_nom" class="text-xs text-red-600 mt-1">{{ form.errors.app_nom }}</p>
            <p class="text-[11px] text-gray-400 mt-2">Ce nom est utilisé comme titre du navigateur sur l'application.</p>
          </div>

          <div>
            <label class="block text-xs font-bold text-gray-700 mb-1.5">Logo de l'application</label>
            <div class="flex items-start gap-4">
              <div class="w-20 h-20 rounded-2xl border border-gray-200 bg-[#F5F5F0] flex items-center justify-center overflow-hidden shrink-0">
                <img v-if="previewUrl || (props.appLogo && !form.remove_logo)" :src="previewUrl || props.appLogo" alt="Logo" class="w-full h-full object-contain" />
                <span v-else class="text-xs text-gray-400 font-semibold">Aucun</span>
              </div>
              <div class="flex-1 space-y-2">
                <input
                  ref="fileInput"
                  type="file"
                  accept="image/png,image/jpeg,image/webp,image/svg+xml"
                  @change="onFileChange"
                  class="block w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#E8F5F1] file:text-[#1B6B4A] hover:file:bg-[#d7efe7]"
                />
                <p class="text-[11px] text-gray-400">PNG, JPG, WEBP ou SVG. Max 2 Mo.</p>
                <p v-if="form.errors.logo" class="text-xs text-red-600">{{ form.errors.logo }}</p>
                <button
                  v-if="props.appLogo && !form.remove_logo && !previewUrl"
                  type="button"
                  @click="removeLogo"
                  class="text-xs font-semibold text-red-600 hover:underline"
                >
                  Supprimer le logo actuel
                </button>
                <button
                  v-if="form.remove_logo || previewUrl"
                  type="button"
                  @click="resetLogo"
                  class="text-xs font-semibold text-gray-600 hover:underline"
                >
                  Annuler le changement de logo
                </button>
              </div>
            </div>
          </div>

          <!-- Moyens de paiement de l'entreprise (abonnements & renouvellements) -->
          <div class="pt-4 border-t border-gray-100">
            <label class="block text-xs font-bold text-gray-700 mb-1">
              Moyens de paiement acceptés par l'entreprise (abonnements & renouvellements)
            </label>
            <p class="text-[11px] text-gray-500 mb-3">
              Sélectionnez parmi les moyens de paiement globaux ceux qui seront proposés lors d'une souscription ou d'un renouvellement d'abonnement.
            </p>
            <div v-if="moyensPaiementGlobaux.length > 0" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
              <label
                v-for="mp in moyensPaiementGlobaux"
                :key="mp.id"
                :class="[
                  'flex items-center justify-between gap-2 p-3 rounded-xl border cursor-pointer transition-all text-xs',
                  form.abonnement_moyens_paiement_ids.includes(mp.id)
                    ? 'border-[#1B6B4A] bg-[#1B6B4A]/5 text-gray-900'
                    : 'border-gray-200 hover:bg-gray-50 text-gray-700'
                ]"
              >
                <div class="flex items-center gap-2.5">
                  <input
                    type="checkbox"
                    :value="mp.id"
                    v-model="form.abonnement_moyens_paiement_ids"
                    class="rounded text-[#1B6B4A] focus:ring-[#1B6B4A]"
                  />
                  <span class="font-bold">{{ mp.nom_paiement }}</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <span v-if="mp.plateforme_seulement" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-100 text-purple-800">
                    Plateforme
                  </span>
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-white border border-gray-200 text-gray-500">
                    {{ mp.type_paiement === 'en_ligne' ? 'En ligne' : 'Manuel' }}
                  </span>
                </div>
              </label>
            </div>
            <p v-else class="text-xs text-gray-400">Aucun moyen de paiement global actif.</p>
            <p v-if="form.errors.abonnement_moyens_paiement_ids" class="text-xs text-red-600 mt-1">{{ form.errors.abonnement_moyens_paiement_ids }}</p>
          </div>

          <div class="flex justify-end">
            <button type="submit" :disabled="form.processing" class="px-5 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-sm font-bold disabled:opacity-60">
              Enregistrer
            </button>
          </div>
        </form>
      </div>
    </div>
  </SuperAdminLayout>
</template>

<script setup>
import { ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'

const props = defineProps({
  appNom: { type: String, default: 'Tontine' },
  appLogo: { type: String, default: null },
  moyensPaiementGlobaux: { type: Array, default: () => [] },
  abonnementMoyensPaiementIds: { type: Array, default: () => [] },
})

const fileInput = ref(null)
const previewUrl = ref(null)

const form = useForm({
  app_nom: props.appNom || 'Tontine',
  logo: null,
  remove_logo: false,
  abonnement_moyens_paiement_ids: [...(props.abonnementMoyensPaiementIds || [])],
})

function onFileChange(e) {
  const file = e.target.files?.[0] || null
  form.logo = file
  form.remove_logo = false
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = file ? URL.createObjectURL(file) : null
}

function removeLogo() {
  form.remove_logo = true
  form.logo = null
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = null
  if (fileInput.value) fileInput.value.value = ''
}

function resetLogo() {
  form.remove_logo = false
  form.logo = null
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = null
  if (fileInput.value) fileInput.value.value = ''
}

function submit() {
  form.post('/super-admin/configuration-app', {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => {
      form.remove_logo = false
      form.logo = null
      if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
      previewUrl.value = null
      if (fileInput.value) fileInput.value.value = ''
    },
  })
}
</script>
