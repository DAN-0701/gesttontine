<template>
    <div v-if="total > 0" class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mt-4 pt-4 border-t border-gray-100">
        <div class="flex flex-wrap items-center gap-3">
            <p class="text-xs text-gray-500">
                Affichage de <span class="font-semibold text-gray-700">{{ from || 0 }}</span> à <span class="font-semibold text-gray-700">{{ to || 0 }}</span> sur <span class="font-semibold text-gray-700">{{ total || 0 }}</span> résultats
            </p>

            <label class="flex items-center gap-1.5 text-xs text-gray-500">
                <span>Par page</span>
                <select
                    :value="perPage"
                    @change="onPerPageChange"
                    class="px-2 py-1 rounded-lg border border-gray-300 bg-white text-xs font-semibold text-gray-700 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] cursor-pointer"
                >
                    <option v-for="option in perPageOptions" :key="option" :value="option">
                        {{ option }}
                    </option>
                </select>
            </label>
        </div>

        <div v-if="links && links.length > 3" class="flex flex-wrap items-center gap-1">
            <template v-for="(link, key) in links" :key="key">
                <div
                    v-if="link.url === null"
                    class="px-3 py-1 text-xs text-gray-400 bg-gray-50 rounded-lg border border-gray-200 cursor-not-allowed select-none"
                >{{ cleanLabel(link.label) }}</div>
                <Link
                    v-else
                    :href="link.url"
                    :class="[
                        'px-3 py-1 text-xs font-semibold rounded-lg border transition-colors',
                        link.active
                            ? 'bg-[#1B6B4A] text-white border-[#1B6B4A]'
                            : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'
                    ]"
                    preserve-scroll
                    preserve-state
                >{{ cleanLabel(link.label) }}</Link>
            </template>
        </div>
    </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3'

const props = defineProps({
    links: {
        type: Array,
        default: () => []
    },
    from: Number,
    to: Number,
    total: Number,
    perPage: {
        type: Number,
        default: 10,
    },
    perPageOptions: {
        type: Array,
        default: () => [10, 25, 50, 100],
    },
})

const emit = defineEmits(['update:perPage'])

function onPerPageChange(event) {
    emit('update:perPage', Number(event.target.value))
}

function cleanLabel(label) {
    if (!label) return ''
    const text = String(label)
    if (text.includes('Previous') || text.includes('Précédent')) return '« Précédent'
    if (text.includes('Next') || text.includes('Suivant')) return 'Suivant »'
    return text.replace(/&laquo;/g, '«').replace(/&raquo;/g, '»').replace(/&hellip;/g, '…')
}
</script>
