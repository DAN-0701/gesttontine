<template>
    <Teleport to="body">
        <ConfirmModal
            :show="confirmDialogState.show"
            :title="confirmDialogState.title"
            :message="confirmDialogState.message"
            :confirm-text="confirmDialogState.confirmText"
            :cancel-text="confirmDialogState.cancelText"
            :is-danger="confirmDialogState.isDanger"
            overlay-class="z-[110]"
            @confirm="resolveConfirm(true)"
            @cancel="resolveConfirm(false)"
        />
    </Teleport>
</template>

<script setup>
import ConfirmModal from '@/Components/ConfirmModal.vue'
import { confirmDialogState, resolveConfirm } from '@/utils/confirm'
</script>
