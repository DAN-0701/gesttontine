<template>
  <div class="space-y-1.5">
    <label v-if="label" :for="inputId" class="block text-xs font-semibold text-gray-900">
      {{ label }} <span v-if="required" class="text-red-500 font-bold">*</span>
    </label>
    <div class="relative" ref="root">
      <button
        :id="inputId"
        type="button"
        :disabled="disabled"
        @click="toggle"
        class="w-full px-4 py-2.5 rounded-lg border bg-white text-sm text-left flex items-center gap-2 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] disabled:opacity-60 disabled:cursor-not-allowed"
        :class="error ? 'border-red-500' : 'border-gray-300'"
      >
        <span v-if="selected" class="inline-flex items-center gap-2 min-w-0">
          <span class="iti__flag" :class="`iti__${selected.iso2.toLowerCase()}`" aria-hidden="true"></span>
          <span class="truncate text-gray-900">{{ selected.name }}</span>
          <span class="text-gray-400 text-xs">({{ selected.iso2 }})</span>
        </span>
        <span v-else class="text-gray-400">{{ placeholder }}</span>
        <svg class="w-4 h-4 ml-auto text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
        </svg>
      </button>

      <div v-if="open" class="absolute z-50 mt-1 w-full bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden">
        <div class="p-2 border-b border-gray-100">
          <input
            ref="searchInput"
            v-model="query"
            type="text"
            placeholder="Rechercher un pays ou un indicatif..."
            class="w-full px-3 py-2 rounded-lg border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
            @keydown.stop
          />
        </div>
        <ul class="max-h-60 overflow-y-auto py-1">
          <li v-if="!filtered.length" class="px-3 py-2 text-sm text-gray-400">Aucun pays trouvé</li>
          <li v-for="c in filtered" :key="c.iso2">
            <button
              type="button"
              class="w-full px-3 py-2 flex items-center gap-2 text-left hover:bg-emerald-50 text-sm"
              :class="modelValue?.toUpperCase() === c.iso2 ? 'bg-emerald-50 text-[#1B6B4A] font-semibold' : 'text-gray-800'"
              @click="select(c)"
            >
              <span class="iti__flag" :class="`iti__${c.iso2.toLowerCase()}`" aria-hidden="true"></span>
              <span class="flex-1 truncate">{{ c.name }}</span>
              <span class="text-xs text-gray-400">{{ c.dial }}</span>
            </button>
          </li>
        </ul>
      </div>
    </div>
    <p v-if="hint && !error" class="text-[11px] text-gray-400">{{ hint }}</p>
    <p v-if="error" class="text-xs text-red-600">{{ error }}</p>
  </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import countriesData, { isIso2 } from 'intl-tel-input/data'
import 'intl-tel-input/styles'

const props = defineProps({
  modelValue: { type: String, default: '' },
  label: { type: String, default: '' },
  placeholder: { type: String, default: 'Sélectionner un pays' },
  required: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  error: { type: String, default: '' },
  hint: { type: String, default: '' },
  inputId: { type: String, default: 'pays_residence' },
})
const emit = defineEmits(['update:modelValue', 'change'])

const open = ref(false)
const query = ref('')
const root = ref(null)
const searchInput = ref(null)

const regionNames = typeof Intl !== 'undefined' && Intl.DisplayNames
  ? new Intl.DisplayNames(['fr'], { type: 'region' })
  : null

const countries = computed(() => {
  return countriesData
    .map((c) => {
      const iso2 = String(c.iso2 || '').toUpperCase()
      let name = iso2
      try {
        name = regionNames ? (regionNames.of(iso2) || iso2) : iso2
      } catch {
        name = iso2
      }
      return {
        iso2,
        name,
        dial: `+${c.dialCode}`,
      }
    })
    .sort((a, b) => a.name.localeCompare(b.name, 'fr'))
})

const selected = computed(() => {
  const val = String(props.modelValue || '').toUpperCase()
  if (!val || !isIso2(val.toLowerCase())) {
    return null
  }
  return countries.value.find((c) => c.iso2 === val) || null
})

const filtered = computed(() => {
  const q = query.value.trim().toLowerCase()
  if (!q) {
    return countries.value
  }
  return countries.value.filter((c) =>
    c.name.toLowerCase().includes(q)
    || c.iso2.toLowerCase().includes(q)
    || c.dial.includes(q)
    || c.dial.replace('+', '').includes(q)
  )
})

function toggle() {
  if (props.disabled) {
    return
  }
  open.value = !open.value
  if (open.value) {
    query.value = ''
    nextTick(() => searchInput.value?.focus())
  }
}

function select(c) {
  emit('update:modelValue', c.iso2)
  emit('change', c)
  open.value = false
  query.value = ''
}

function onClickOutside(e) {
  if (root.value && !root.value.contains(e.target)) {
    open.value = false
  }
}

onMounted(() => document.addEventListener('mousedown', onClickOutside))
onBeforeUnmount(() => document.removeEventListener('mousedown', onClickOutside))
</script>

<style scoped>
.iti__flag {
  display: inline-block;
  flex-shrink: 0;
  width: 20px;
  height: 15px;
  border-radius: 2px;
  box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.08);
}
</style>
