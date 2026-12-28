<template>
    <Teleport to="body">
        <div
            v-if="alertDialogState.show"
            class="fixed inset-0 bg-black/50 z-[130] flex items-center justify-center p-4 backdrop-blur-xs"
            @click.self="closeAlert"
        >
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4">
                <div class="flex items-start gap-3">
                    <div :class="['w-10 h-10 rounded-full flex items-center justify-center shrink-0', iconClass]">
                        <svg v-if="alertDialogState.variant === 'success'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                        <svg v-else-if="alertDialogState.variant === 'error'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <svg v-else class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div class="flex-1 min-w-0">
                        <h3 class="text-base font-bold text-gray-900">{{ alertDialogState.title }}</h3>
                        <p class="text-sm text-gray-600 mt-1 whitespace-pre-line">{{ alertDialogState.message }}</p>
                    </div>
                </div>
                <div class="flex items-center justify-end pt-2">
                    <button
                        type="button"
                        :class="['px-4 py-2 text-sm font-semibold text-white rounded-lg cursor-pointer', buttonClass]"
                        @click="closeAlert"
                    >
                        OK
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { computed } from 'vue'
import { alertDialogState, closeAlert } from '@/utils/confirm'

const VARIANT_CLASSES = {
    success: {
        icon: 'bg-emerald-100 text-emerald-600',
        button: 'bg-[#1B6B4A] hover:bg-[#155A3E]',
    },
    error: {
        icon: 'bg-red-100 text-red-600',
        button: 'bg-red-600 hover:bg-red-700',
    },
    warning: {
        icon: 'bg-amber-100 text-amber-600',
        button: 'bg-amber-600 hover:bg-amber-700',
    },
    info: {
        icon: 'bg-blue-100 text-blue-600',
        button: 'bg-[#1B6B4A] hover:bg-[#155A3E]',
    },
}

const iconClass = computed(() => VARIANT_CLASSES[alertDialogState.variant]?.icon || VARIANT_CLASSES.info.icon)
const buttonClass = computed(() => VARIANT_CLASSES[alertDialogState.variant]?.button || VARIANT_CLASSES.info.button)
</script>
