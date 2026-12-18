<template>
    <div>
        <div v-if="total > 0" class="flex flex-col sm:flex-row items-center gap-6">
            <svg viewBox="0 0 140 140" class="w-36 h-36 shrink-0" role="img" :aria-label="ariaLabel">
                <title>{{ ariaLabel }}</title>
                <circle cx="70" cy="70" r="54" fill="none" stroke="#F3F4F6" stroke-width="18" />
                <circle
                    v-for="segment in segments"
                    :key="segment.label"
                    cx="70"
                    cy="70"
                    r="54"
                    fill="none"
                    :stroke="segment.color"
                    stroke-width="18"
                    :stroke-dasharray="`${segment.length} ${circumference}`"
                    :stroke-dashoffset="segment.offset"
                    transform="rotate(-90 70 70)"
                >
                    <title>{{ segment.tooltip }}</title>
                </circle>
                <text x="70" y="66" text-anchor="middle" font-size="11" fill="#6B7280">{{ centerLabel }}</text>
                <text x="70" y="82" text-anchor="middle" font-size="15" font-weight="700" fill="#111827">
                    {{ formatCompact(total) }}
                </text>
            </svg>

            <div class="w-full space-y-2">
                <div v-for="segment in segments" :key="segment.label" class="flex items-center justify-between gap-3 text-xs">
                    <span class="inline-flex min-w-0 items-center gap-2 text-gray-600">
                        <span class="w-2.5 h-2.5 shrink-0 rounded-full" :style="{ backgroundColor: segment.color }"></span>
                        <span class="truncate">{{ segment.label }}</span>
                    </span>
                    <span class="shrink-0 font-semibold text-gray-900">
                        {{ formatValue(segment.value) }} · {{ formatPercent(segment.value) }}
                    </span>
                </div>
            </div>
        </div>

        <div v-else class="rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-10 text-center text-sm text-gray-500">
            {{ emptyMessage }}
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    items: { type: Array, default: () => [] },
    unit: { type: String, default: '' },
    centerLabel: { type: String, default: 'Total' },
    ariaLabel: { type: String, default: 'Répartition' },
    emptyMessage: { type: String, default: 'Aucune donnée sur la période sélectionnée.' },
})

const radius = 54
const circumference = 2 * Math.PI * radius

const safeItems = computed(() =>
    Array.isArray(props.items)
        ? props.items.filter((item) => item && Number(item.value || 0) > 0)
        : [],
)

const total = computed(() =>
    safeItems.value.reduce((sum, item) => sum + Number(item.value || 0), 0),
)

const segments = computed(() => {
    let cumulative = 0

    return safeItems.value.map((item) => {
        const value = Number(item.value || 0)
        const length = (value / total.value) * circumference
        const offset = -cumulative * circumference
        cumulative += value / total.value

        return {
            label: item.label,
            value,
            color: item.color,
            length,
            offset,
            tooltip: `${item.label} : ${formatValue(value)} · ${formatPercent(value)}`,
        }
    })
})

function formatValue(value) {
    const number = Number(value || 0)
    const formatted = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(number)
    return props.unit ? `${formatted} ${props.unit}` : formatted
}

function formatCompact(value) {
    const number = Number(value || 0)
    if (number >= 1000000) {
        return `${new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 }).format(number / 1000000)} M`
    }
    if (number >= 1000) {
        return `${new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 }).format(number / 1000)} k`
    }
    return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(number)
}

function formatPercent(value) {
    const percent = total.value > 0 ? (Number(value || 0) / total.value) * 100 : 0
    return `${new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 }).format(percent)} %`
}
</script>
