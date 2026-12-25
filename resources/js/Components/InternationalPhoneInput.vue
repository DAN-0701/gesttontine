<template>
  <div class="space-y-1.5">
    <label v-if="label" :for="inputId" class="block text-xs font-semibold text-gray-900">
      {{ label }} <span v-if="required" class="text-red-500 font-bold">*</span>
    </label>
    <div :class="['iti-wrap', error ? 'iti-error' : '']" @input.capture="onNativeInput">
      <IntlTelInput
        ref="itiRef"
        :key="mountKey"
        :input-props="{
          id: inputId,
          name: name || inputId,
          placeholder: placeholder,
          autocomplete: 'tel',
          class: inputClass,
          disabled: disabled,
        }"
        :initial-value="initialValue"
        :model-value="undefined"
        :initial-country="initialCountryProp"
        :ui-translations="fr"
        country-name-locale="fr"
        :separate-dial-code="true"
        :format-as-you-type="true"
        :strict-mode="false"
        :country-search="true"
        :load-utils="loadUtils"
        @change-number="onChangeNumber"
        @change-country="onChangeCountry"
        @change-validity="onChangeValidity"
        @change-error-code="onChangeErrorCode"
      />
    </div>
    <p v-if="hint && !displayError" class="text-[11px] text-gray-400">{{ hint }}</p>
    <p v-if="displayError" class="text-xs text-red-600">{{ displayError }}</p>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import IntlTelInput from '@intl-tel-input/vue'
import { isIso2 } from 'intl-tel-input/data'
import fr from 'intl-tel-input/locale/fr'
import 'intl-tel-input/styles'

const props = defineProps({
  modelValue: { type: String, default: '' },
  defaultCountry: { type: String, default: '' }, // ISO2 ; proposé par défaut, librement modifiable
  label: { type: String, default: '' },
  placeholder: { type: String, default: 'Numéro de téléphone' },
  required: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  error: { type: String, default: '' },
  hint: { type: String, default: '' },
  inputId: { type: String, default: 'telephone' },
  name: { type: String, default: '' },
})
const emit = defineEmits(['update:modelValue', 'update:country', 'update:valid', 'user-change'])

const itiRef = ref(null)
const localNumber = ref(props.modelValue || '')
const localCountry = ref('')
const isValid = ref(null)
const errorCode = ref(null)
const touched = ref(false)
const dirty = ref(false)
const lastEmitted = ref(props.modelValue || '')
const mountKey = ref(0)
const initialValue = ref(props.modelValue || '')
const initialCountrySeen = ref('')

const initialCountryProp = computed(() => {
  const iso = String(props.defaultCountry || '').toLowerCase()
  return isIso2(iso) ? iso : undefined
})

// Chargement différé des utilitaires libphonenumber fournis par intl-tel-input.
const loadUtils = () => import('intl-tel-input/utils')

const inputClass = computed(() => {
  const border = props.error || (touched.value && isValid.value === false && dirty.value)
    ? 'border-red-500'
    : 'border-gray-300'
  return 'w-full px-4 py-2.5 rounded-lg border text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] placeholder-gray-300 disabled:opacity-60 disabled:cursor-not-allowed ' + border
})

const errorMessages = {
  0: 'Numéro de téléphone invalide.',
  1: 'Indicatif de pays invalide.',
  2: 'Numéro trop court.',
  3: 'Numéro trop long.',
  4: 'Numéro de téléphone invalide.',
  5: 'Longueur du numéro invalide.',
}

const displayError = computed(() => {
  if (props.error) return props.error
  if (!touched.value || !dirty.value || !localNumber.value) return ''
  if (isValid.value === false) return errorMessages[errorCode.value] || 'Numéro de téléphone invalide.'
  return ''
})

// Seules les saisies utilisateur marquent le champ comme modifié : le formatage
// initial d'un ancien numéro local ne doit pas écraser la valeur d'origine.
function onNativeInput(event) {
  if (event.isTrusted) {
    dirty.value = true
    touched.value = true
  }
}

function onChangeNumber(number) {
  localNumber.value = number || ''
  if (dirty.value) {
    lastEmitted.value = localNumber.value
    emit('update:modelValue', localNumber.value)
    emit('user-change', localNumber.value)
  } else {
    touched.value = true
  }
}

function onChangeCountry(country) {
  const iso = (country || '').toUpperCase()
  if (initialCountrySeen.value === '') {
    initialCountrySeen.value = iso
  } else if (iso !== initialCountrySeen.value) {
    // Changement manuel du pays du numéro (indicatif distinct du pays de résidence).
    dirty.value = true
    touched.value = true
  }
  localCountry.value = iso
  emit('update:country', iso)
}

function onChangeValidity(valid) {
  isValid.value = valid
  emit('update:valid', valid)
}

function onChangeErrorCode(code) {
  errorCode.value = code
}

// Le wrapper @intl-tel-input/vue expose `instance` comme une fonction d'accès.
function itiInstance() {
  const exposed = itiRef.value?.instance
  return typeof exposed === 'function' ? exposed() : exposed
}

// Synchronisation programmatique uniquement (réinitialisation de formulaire).
watch(() => props.modelValue, (val) => {
  const v = val || ''
  if (dirty.value && (v === localNumber.value || v === lastEmitted.value)) return
  localNumber.value = v
  const inst = itiInstance()
  if (inst && typeof inst.setNumber === 'function') {
    inst.setNumber(v)
  } else {
    initialValue.value = v
    mountKey.value++
  }
})

// Le changement du pays de résidence ne touche jamais un numéro déjà saisi.
watch(() => props.defaultCountry, (newCountry) => {
  if (localNumber.value) return
  const inst = itiInstance()
  const iso = String(newCountry || '').toLowerCase()
  if (inst && isIso2(iso) && typeof inst.setCountry === 'function') {
    try {
      inst.setCountry(iso)
    } catch (e) {
      // Pays non compatible avec la sélection courante : on conserve l'état existant.
    }
  } else if (!localNumber.value) {
    initialValue.value = props.modelValue || ''
    mountKey.value++
  }
})

defineExpose({
  getInstance: itiInstance,
  getCountry: () => localCountry.value,
  isValid: () => isValid.value,
  isDirty: () => dirty.value,
})
</script>

<style scoped>
.iti-wrap :deep(.iti) {
  width: 100%;
  display: block;
}
.iti-wrap :deep(.iti__tel-input) {
  width: 100%;
  padding-top: 0.625rem;
  padding-bottom: 0.625rem;
  padding-right: 1rem;
  border-radius: 0.5rem;
  border: 1px solid #d1d5db;
  font-size: 0.875rem;
  color: #111827;
  outline: none;
}
.iti-wrap :deep(.iti__tel-input:focus) {
  box-shadow: 0 0 0 2px rgba(27, 107, 74, 0.35);
  border-color: #1B6B4A;
}
.iti-wrap.iti-error :deep(.iti__tel-input) {
  border-color: #ef4444;
}
.iti-wrap :deep(.iti__country-container) {
  padding: 0;
}
.iti-wrap :deep(.iti__selected-country) {
  border-top-left-radius: 0.5rem;
  border-bottom-left-radius: 0.5rem;
  padding-left: 0.75rem;
  padding-right: 0.5rem;
}
.iti-wrap :deep(.iti__dropdown-content) {
  z-index: 60;
}
.iti-wrap :deep(.iti__search-input) {
  padding: 0.5rem 0.75rem;
  font-size: 0.875rem;
  border-radius: 0.375rem;
}
</style>
