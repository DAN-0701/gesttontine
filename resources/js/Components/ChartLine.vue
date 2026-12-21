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
                    stroke="#E8EDF0"
                    stroke-width="1"
                />
                <text
                    :x="padding.left - 8"
                    :y="tick.y + 4"
                    text-anchor="end"
                    font-size="10"
                    fill="#64748B"
                >
                    {{ formatCompact(tick.value) }}
                </text>
            </g>

            <path v-if="areaPath" :d="areaPath" :fill="`url(#${gradientId})`" />
            <path
                v-if="linePath"
                :d="linePath"
                fill="none"
                :stroke="color"
                stroke-width="3"
                stroke-linecap="round"
                stroke-linejoin="round"
            />

            <g v-for="(point, index) in points" :key="point.key ?? index">
                <circle :cx="point.x" :cy="point.y" r="4" fill="white" :stroke="color" stroke-width="2.5">
                    <title>{{ point.tooltip }}</title>
                </circle>
                <text
                    v-if="shouldShowLabel(index)"
                    :x="point.x"
                    :y="height - padding.bottom + 18"
                    text-anchor="middle"
                    font-size="10"
                    fill="#64748B"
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
    Math.max(0, ...safeItems.value.map((item) => Number(item.value || item.total || 0))),
)

const usableHeight = computed(() => props.height - padding.top - padding.bottom)
const usableWidth = computed(() => width - padding.left - padding.right)
const labelStep = computed(() => Math.ceil(safeItems.value.length / 8))
const scaleMax = computed(() => {
    if (maxValue.value <= 0) return 1
    return niceStep(maxValue.value / 4) * 4
})

const ticks = computed(() =>
    [0, 1, 2, 3, 4].map((index) => ({
        value: (scaleMax.value / 4) * index,
        y: padding.top + usableHeight.value * (1 - index / 4),
    })),
)

const points = computed(() =>
    safeItems.value.map((item, index) => {
        const value = Number(item.value || item.total || 0)
        const x = safeItems.value.length === 1
            ? padding.left + usableWidth.value / 2
            : padding.left + (index * usableWidth.value) / Math.max(1, safeItems.value.length - 1)
        const y = padding.top + usableHeight.value - (value / scaleMax.value) * usableHeight.value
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
            label: item.label ?? item.axisLabel ?? item.tooltip,
            tooltip: details ? `${titre}${formatted} · ${details}` : `${titre}${formatted}`,
        }
    }),
)

const linePath = computed(() => smoothPath(points.value))

const areaPath = computed(() => {
    if (!points.value.length) return ''
    const baseY = padding.top + usableHeight.value
    const first = points.value[0]
    const last = points.value[points.value.length - 1]
    return `${linePath.value} L ${last.x},${baseY} L ${first.x},${baseY} Z`
})

function shouldShowLabel(index) {
    if (safeItems.value.length <= 8) return true
    return index % labelStep.value === 0 || index === safeItems.value.length - 1
}

function smoothPath(pathPoints) {
    if (!pathPoints.length) return ''
    if (pathPoints.length === 1) return `M ${pathPoints[0].x},${pathPoints[0].y}`

    return pathPoints.reduce((path, point, index) => {
        if (index === 0) return `M ${point.x},${point.y}`

        const previous = pathPoints[index - 1]
        const beforePrevious = pathPoints[index - 2] || previous
        const next = pathPoints[index + 1] || point
        const control1X = previous.x + (point.x - beforePrevious.x) / 6
        const control1Y = previous.y + (point.y - beforePrevious.y) / 6
        const control2X = point.x - (next.x - previous.x) / 6
        const control2Y = point.y - (next.y - previous.y) / 6

        return `${path} C ${control1X},${control1Y} ${control2X},${control2Y} ${point.x},${point.y}`
    }, '')
}

function niceStep(value) {
    const magnitude = 10 ** Math.floor(Math.log10(value))
    const normalized = value / magnitude
    const rounded = normalized <= 1 ? 1 : normalized <= 2 ? 2 : normalized <= 5 ? 5 : 10
    return rounded * magnitude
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
    return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: number < 1 ? 1 : 0 }).format(number)
}
</script>
