<template>
    <div>
        <!-- Groupe avec un seul élément : on affiche directement le lien -->
        <Link
            v-if="group.items.length === 1"
            :href="group.items[0].href"
            :class="[
                'flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-all',
                isActive(group.items[0].href)
                    ? 'bg-[#1B6B4A] text-white shadow-xs'
                    : 'text-gray-700 hover:bg-[#DFE1DC] hover:text-[#1B6B4A]'
            ]"
        >
            <component :is="group.items[0].icon" class="w-5 h-5 shrink-0" />
            <span>{{ group.items[0].label }}</span>
        </Link>

        <!-- Groupe repliable -->
        <template v-else>
            <button
                type="button"
                @click="toggleGroup"
                :aria-expanded="alwaysOpen || open"
                :aria-controls="`sidebar-group-${group.key}`"
                :class="[
                    'w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-all cursor-pointer',
                    hasActive
                        ? 'bg-[#DFE1DC] text-[#1B6B4A]'
                        : 'text-gray-700 hover:bg-[#DFE1DC] hover:text-[#1B6B4A]'
                ]"
            >
                <component :is="group.icon" class="w-5 h-5 shrink-0" />
                <span class="flex-1 text-left leading-snug">{{ group.label }}</span>
                <ChevronDown
                    v-if="!alwaysOpen"
                    class="w-4 h-4 shrink-0 transition-transform duration-200"
                    :class="{ 'rotate-180': open }"
                />
            </button>

            <Transition name="sidebar-group">
                <div
                    v-if="open || alwaysOpen"
                    :id="`sidebar-group-${group.key}`"
                    class="mt-1 ml-4 pl-3 border-l border-gray-300/80 space-y-1"
                >
                    <Link
                        v-for="item in group.items"
                        :key="item.href"
                        :href="item.href"
                        :class="[
                            'flex items-center gap-2.5 px-3 py-2 rounded-lg text-[13px] font-semibold transition-all',
                            isActive(item.href)
                                ? 'bg-[#1B6B4A] text-white shadow-xs'
                                : 'text-gray-600 hover:bg-[#DFE1DC] hover:text-[#1B6B4A]'
                        ]"
                    >
                        <component :is="item.icon" class="w-4 h-4 shrink-0" />
                        <span class="leading-snug">{{ item.label }}</span>
                    </Link>
                </div>
            </Transition>
        </template>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { ChevronDown } from 'lucide-vue-next'

const props = defineProps({
    group: { type: Object, required: true },
    open: { type: Boolean, default: false },
    alwaysOpen: { type: Boolean, default: false },
})

const emit = defineEmits(['toggle'])

const page = usePage()
const alwaysOpen = computed(() => props.alwaysOpen || props.group.alwaysOpen)

function isActive(href) {
    if (href === '/super-admin/parametres') {
        return page.url === href
    }

    return page.url === href || page.url.startsWith(`${href}/`)
}

const hasActive = computed(() => props.group.items.some((item) => isActive(item.href)))

function toggleGroup() {
    if (!alwaysOpen.value) {
        emit('toggle')
    }
}
</script>

<style scoped>
.sidebar-group-enter-active,
.sidebar-group-leave-active {
    transition: opacity 0.15s ease, transform 0.15s ease;
}

.sidebar-group-enter-from,
.sidebar-group-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}
</style>
