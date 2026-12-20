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
            <defs>
                <linearGradient :id="gradientId" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" :stop-color="color" stop-opacity="0.28" />
                    <stop offset="100%" :stop-color="color" stop-opacity="0.02" />
                </linearGradient>
            </defs>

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

            <polygon v-if="areaPoints" :points="areaPoints" :fill="`url(#${gradientId})`" />
            <polyline
                v-if="linePoints"
                :points="linePoints"
                fill="none"
                :stroke="color"
                stroke-width="2.5"
                stroke-linecap="round"
                stroke-linejoin="round"
            />

            <g v-for="(point, index) in points" :key="point.key ?? index">
                <circle :cx="point.x" :cy="point.y" r="3.5" :fill="color">
                    <title>{{ point.tooltip }}</title>
                </circle>
                <text
                    v-if="shouldShowLabel(index)"
                    :x="point.x"
                    :y="height - padding.bottom + 18"
                    text-anchor="middle"
                    font-size="10"
                    fill="#6B7280"
                >
                    {{ point.label }}
                </text>
            </g>
        </svg>

        <div class="flex items-center gap-2 mt-1 text-[11px] text-gray-500">
            <span class="w-3 h-0.5 rounded-full" :style="{ backgroundColor: color }"></span>
            {{ label }}
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    items: { type: Array, default: () => [] },
    color: { type: String, default: '#1B6B4A' },
    label: { type: String, default: 'Évolution' },
    unit: { type: String, default: '' },
    height: { type: Number, default: 230 },
    ariaLabel: { type: String, default: 'Graphique d’évolution' },
})

const width = 640
const padding = { top: 18, right: 16, bottom: 40, left: 56 }
const gradientId = `evolutionFill-${Math.random().toString(36).slice(2, 9)}`

const safeItems = computed(() =>
    Array.isArray(props.items)
        ? props.items.filter((item) => item && typeof item === 'object')
        : [],
)

const maxValue = computed(() =>
    Math.max(1, ...safeItems.value.map((item) => Number(item.value || item.total || 0))),
)

const usableHeight = computed(() => props.height - padding.top - padding.bottom)
const usableWidth = computed(() => width - padding.left - padding.right)
const labelStep = computed(() => Math.ceil(safeItems.value.length / 12))

const ticks = computed(() =>
    [0, 0.25, 0.5, 0.75, 1].map((fraction) => ({
        value: maxValue.value * fraction,
        y: padding.top + usableHeight.value * (1 - fraction),
    })),
)

const points = computed(() =>
    safeItems.value.map((item, index) => {
        const value = Number(item.value || item.total || 0)
        const x = padding.left + (index * usableWidth.value) / Math.max(1, safeItems.value.length - 1)
        const y = padding.top + usableHeight.value - (value / maxValue.value) * usableHeight.value
        const formatted = formatValue(value)
        const details = [item.tooltip, item.caption]
            .filter(Boolean)
            .filter((detail) => detail !== item.label && detail !== item.axisLabel)
            .join(' · ')
        const titre = item.label ? `${item.label} — ` : ''

        return {
            key: item.key ?? index,
            x,
            y,
            label: item.axisLabel ?? item.tooltip ?? item.label,
            tooltip: details ? `${titre}${formatted} · ${details}` : `${titre}${formatted}`,
        }
    }),
)

const linePoints = computed(() => points.value.map((point) => `${point.x},${point.y}`).join(' '))

const areaPoints = computed(() => {
    if (!points.value.length) return ''
    const baseY = padding.top + usableHeight.value
    return `${padding.left},${baseY} ${linePoints.value} ${width - padding.right},${baseY}`
})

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
</script>
