<template>
    <Teleport to="body">
    <div v-if="show" class="fixed inset-0 bg-black/50 z-[120] flex items-center justify-center p-4 backdrop-blur-xs" @click.self="$emit('close')">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4">
            <div class="flex items-start gap-3">
                <div :class="['w-10 h-10 rounded-full flex items-center justify-center shrink-0', isDanger ? 'bg-red-100 text-red-600' : 'bg-emerald-100 text-[#1B6B4A]']">
                    <svg v-if="isDanger" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
                    <svg v-else class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                </div>
                <div class="flex-1 min-w-0">
                    <h3 class="text-base font-bold text-gray-900">{{ title }}</h3>
                    <p class="text-sm text-gray-500 mt-1 whitespace-pre-line">{{ message }}</p>
                </div>
            </div>
            <div class="flex items-center justify-end pt-2">
                <button type="button" @click="$emit('close')" class="px-4 py-2 text-sm font-semibold text-white bg-[#1B6B4A] hover:bg-[#155A3E] rounded-lg cursor-pointer">OK</button>
            </div>
        </div>
    </div>
    </Teleport>
</template>
<script setup>
defineProps({ show:Boolean, title:{type:String,default:'Information'}, message:{type:String,default:''}, isDanger:{type:Boolean,default:false} })
defineEmits(['close'])
</script>
