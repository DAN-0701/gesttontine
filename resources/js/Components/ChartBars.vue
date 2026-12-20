<template>
    <div>
        <svg
            :viewBox="`0 0 ${width} ${height}`"
            class="w-full h-auto"
            role="img"
            :aria-label="ariaLabel"
            preserveAspectRatio="xMidYMid meet"
        >
            <title>{{ ariaLabel }}</title>

            <g v-for="tick in ticks" :key="tick.value">
                <line
                    :x1="padding.left"
                    :x2="width - padding.right"
                    :y1="tick.y"
                    :y2="tick.y"
                    stroke="#E5E7EB"
                    stroke-width="1"
                />
                <text
                    :x="padding.left - 8"
                    :y="tick.y + 4"
                    text-anchor="end"
                    font-size="10"
                    fill="#6B7280"
                >
                    {{ formatCompact(tick.value) }}
                </text>
            </g>

            <g v-for="(item, index) in safeItems" :key="item.key ?? item.label ?? index">
                <title>{{ tooltipForGroup(item) }}</title>
                <template v-for="(serie, serieIndex) in safeSeries" :key="serie.key">
                    <rect
                        v-if="Number(item[serie.key] || 0) > 0"
                        :x="barX(index, serieIndex)"
                        :y="barY(item[serie.key])"
                        :width="barWidth"
                        :height="barHeight(item[serie.key])"
                        :fill="serie.color"
                        rx="3"
                    >
                        <title>{{ tooltipFor(item, serie) }}</title>
                    </rect>
                </template>

                <text
                    v-if="shouldShowLabel(index)"
                    :x="groupCenter(index)"
                    :y="height - padding.bottom + 16"
                    text-anchor="middle"
                    font-size="10"
                    fill="#4B5563"
                >
                    {{ item.label }}
                </text>
                <text
                    v-if="item.caption && shouldShowLabel(index)"
                    :x="groupCenter(index)"
                    :y="height - padding.bottom + 30"
                    text-anchor="middle"
                    font-size="9"
                    fill="#9CA3AF"
                >
                    {{ item.caption }}
                </text>
            </g>
        </svg>

        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 mt-2 text-[11px] text-gray-500">
            <span v-for="serie in safeSeries" :key="serie.key" class="inline-flex items-center gap-1.5">
                <span class="w-2.5 h-2.5 rounded-sm" :style="{ backgroundColor: serie.color }"></span>
                {{ serie.label }}
            </span>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    items: { type: Array, default: () => [] },
    series: {
        type: Array,
        default: () => [{ key: 'value', label: 'Valeur', color: '#1B6B4A' }],
    },
    unit: { type: String, default: '' },
    height: { type: Number, default: 230 },
    ariaLabel: { type: String, default: 'Graphique en barres' },
})

const width = 640
const padding = { top: 18, right: 16, bottom: 46, left: 56 }

const safeItems = computed(() =>
    Array.isArray(props.items)
        ? props.items.filter((item) => item && typeof item === 'object')
        : [],
)

const safeSeries = computed(() =>
    Array.isArray(props.series) && props.series.length
        ? props.series
        : [{ key: 'value', label: 'Valeur', color: '#1B6B4A' }],
)

const maxValue = computed(() => {
    const values = safeItems.value.flatMap((item) =>
        safeSeries.value.map((serie) => Number(item[serie.key] || 0)),
    )
    return Math.max(1, ...values)
})

const usableHeight = computed(() => props.height - padding.top - padding.bottom)
const usableWidth = computed(() => width - padding.left - padding.right)
const groupWidth = computed(() => usableWidth.value / Math.max(1, safeItems.value.length))
const barWidth = computed(() => {
    const largeur = (groupWidth.value * 0.72) / Math.max(1, safeSeries.value.length)
    return Number.isFinite(largeur) ? Math.min(28, Math.max(3, largeur)) : 6
})
const labelStep = computed(() => Math.ceil(safeItems.value.length / 12))

const ticks = computed(() => {
    const fractions = [0, 0.25, 0.5, 0.75, 1]
    return fractions.map((fraction) => ({
        value: maxValue.value * fraction,
        y: padding.top + usableHeight.value * (1 - fraction),
    }))
})

function groupCenter(index) {
    return padding.left + groupWidth.value * (index + 0.5)
}

function barX(index, serieIndex) {
    const totalWidth = barWidth.value * safeSeries.value.length
    const start = groupCenter(index) - totalWidth / 2
    return start + serieIndex * barWidth.value
}

function barHeight(value) {
    return Math.max(0, (Number(value || 0) / maxValue.value) * usableHeight.value)
}

function barY(value) {
    return padding.top + usableHeight.value - barHeight(value)
}

function shouldShowLabel(index) {
    if (safeItems.value.length <= 12) return true
    return index % labelStep.value === 0 || index === safeItems.value.length - 1
}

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

function tooltipFor(item, serie) {
    const details = [item.tooltip, item.caption].filter(Boolean).join(' · ')
    const label = `${item.label || ''} — ${serie.label} : ${formatValue(item[serie.key])}`
    return details ? `${label} · ${details}` : label
}

function tooltipForGroup(item) {
    const valeurs = safeSeries.value
        .map((serie) => `${serie.label} : ${formatValue(item[serie.key])}`)
        .join(' · ')
    const caption = item.caption ? ` · ${item.caption}` : ''
    return `${item.label || ''} — ${valeurs}${caption}`
}
</script>
