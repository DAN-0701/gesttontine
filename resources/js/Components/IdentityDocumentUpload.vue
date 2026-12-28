<template>
    <div class="rounded-2xl border border-gray-200 bg-[#F8F9FA] p-4 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h3 class="text-xs font-bold text-gray-900">Pièce d'identité & Vérification OCR</h3>
                <p class="text-[11px] text-gray-500 mt-0.5">
                    Formats acceptés : JPG, JPEG, PNG, PDF (max 5 Mo). Les documents sont stockés dans un espace privé sécurisé.
                </p>
            </div>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-[#1B6B4A] border border-emerald-200">
                Correspondance documentaire
            </span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <!-- Recto -->
            <div class="space-y-1.5">
                <label class="block text-xs font-semibold text-gray-800">
                    {{ isPassport ? 'Page d’identité (Passeport)' : 'Recto du document' }}
                    <span v-if="required" class="text-red-500 font-bold">*</span>
                </label>
                <input
                    type="file"
                    accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                    @change="onFileChange('recto', $event)"
                    class="block w-full text-xs text-gray-700 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#1B6B4A] file:text-white hover:file:bg-[#145338] cursor-pointer bg-white border border-gray-300 rounded-lg p-1.5"
                />
                <div v-if="rectoPreview" class="mt-2 rounded-lg border border-gray-200 bg-white p-2 flex items-center gap-2">
                    <img v-if="rectoPreview.isImage" :src="rectoPreview.url" alt="Aperçu recto" class="w-16 h-12 object-cover rounded border border-gray-100" />
                    <div v-else class="w-16 h-12 rounded bg-gray-100 flex items-center justify-center text-[10px] font-bold text-gray-600">PDF</div>
                    <span class="text-[11px] text-gray-700 truncate flex-1">{{ rectoPreview.name }}</span>
                    <button type="button" @click="clearFile('recto')" class="text-[10px] font-bold text-red-600 hover:underline cursor-pointer">Retirer</button>
                </div>
                <p v-if="rectoError" class="text-[11px] text-red-600 font-medium">{{ rectoError }}</p>
            </div>

            <!-- Verso -->
            <div v-if="needsVerso" class="space-y-1.5">
                <label class="block text-xs font-semibold text-gray-800">
                    Verso du document
                    <span v-if="required" class="text-red-500 font-bold">*</span>
                </label>
                <input
                    type="file"
                    accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                    @change="onFileChange('verso', $event)"
                    class="block w-full text-xs text-gray-700 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#1B6B4A] file:text-white hover:file:bg-[#145338] cursor-pointer bg-white border border-gray-300 rounded-lg p-1.5"
                />
                <div v-if="versoPreview" class="mt-2 rounded-lg border border-gray-200 bg-white p-2 flex items-center gap-2">
                    <img v-if="versoPreview.isImage" :src="versoPreview.url" alt="Aperçu verso" class="w-16 h-12 object-cover rounded border border-gray-100" />
                    <div v-else class="w-16 h-12 rounded bg-gray-100 flex items-center justify-center text-[10px] font-bold text-gray-600">PDF</div>
                    <span class="text-[11px] text-gray-700 truncate flex-1">{{ versoPreview.name }}</span>
                    <button type="button" @click="clearFile('verso')" class="text-[10px] font-bold text-red-600 hover:underline cursor-pointer">Retirer</button>
                </div>
                <p v-if="versoError" class="text-[11px] text-red-600 font-medium">{{ versoError }}</p>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, ref, onBeforeUnmount } from 'vue'

const props = defineProps({
    typePiece: { type: String, default: '' },
    recto: { type: [Object, File, null], default: null },
    verso: { type: [Object, File, null], default: null },
    rectoError: { type: String, default: '' },
    versoError: { type: String, default: '' },
    required: { type: Boolean, default: false },
})

const emit = defineEmits(['update:recto', 'update:verso'])

const isPassport = computed(() => ['PASSEPORT', 'PASSPORT'].includes((props.typePiece || '').toUpperCase()))
const needsVerso = computed(() => !isPassport.value && (props.typePiece || '').trim() !== '')

const rectoPreview = ref(null)
const versoPreview = ref(null)

function buildPreview(file) {
    if (!file) return null
    const isImage = /^image\//.test(file.type || '')
    return {
        name: file.name,
        isImage,
        url: isImage ? URL.createObjectURL(file) : null,
    }
}

function revokePreview(preview) {
    if (preview?.url) {
        URL.revokeObjectURL(preview.url)
    }
}

function onFileChange(side, event) {
    const file = event.target?.files?.[0] || null
    if (side === 'recto') {
        revokePreview(rectoPreview.value)
        rectoPreview.value = buildPreview(file)
        emit('update:recto', file)
    } else {
        revokePreview(versoPreview.value)
        versoPreview.value = buildPreview(file)
        emit('update:verso', file)
    }
}

function clearFile(side) {
    if (side === 'recto') {
        revokePreview(rectoPreview.value)
        rectoPreview.value = null
        emit('update:recto', null)
    } else {
        revokePreview(versoPreview.value)
        versoPreview.value = null
        emit('update:verso', null)
    }
}

onBeforeUnmount(() => {
    revokePreview(rectoPreview.value)
    revokePreview(versoPreview.value)
})
</script>
