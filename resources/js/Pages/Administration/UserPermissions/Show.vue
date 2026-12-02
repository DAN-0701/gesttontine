<template>
    <AppLayout>
        <div class="max-w-4xl mx-auto space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Permissions Individuelles</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Utilisateur : <strong class="text-gray-900">{{ targetUser.name }}</strong> ({{ targetUser.email }}) ·
                        Rôle : <span class="capitalize font-semibold">{{ targetUser.role_model ? targetUser.role_model.nom : targetUser.role }}</span>
                    </p>
                </div>
                <Link href="/utilisateurs" class="text-xs text-[#1B6B4A] hover:underline font-bold">
                    ← Retour aux utilisateurs
                </Link>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                <p class="text-xs text-gray-600 leading-relaxed">
                    Vous pouvez accorder explicitement une permission supplémentaire ou révoquer un droit accordé par le rôle de base de cet utilisateur.
                </p>

                <div class="divide-y divide-gray-100">
                    <div
                        v-for="p in allPermissions"
                        :key="p.id"
                        class="py-3 flex items-center justify-between hover:bg-gray-50/50 px-2 rounded-lg"
                    >
                        <div>
                            <p class="text-xs font-bold text-gray-900">{{ p.description || p.nom }}</p>
                            <p class="text-[11px] text-gray-400 font-mono">{{ p.nom }}</p>
                        </div>

                        <div class="flex items-center gap-2">
                            <span
                                v-if="userPerms[p.id] !== undefined"
                                :class="[
                                    'text-[10px] font-bold px-2 py-0.5 rounded-full',
                                    userPerms[p.id].autorise ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                ]"
                            >
                                {{ userPerms[p.id].autorise ? 'Accordé' : 'Révoqué' }}
                            </span>
                            <span v-else class="text-[10px] text-gray-400 font-medium">Par défaut rôle</span>

                            <button
                                type="button"
                                @click="togglePermission(p.id, true)"
                                class="px-2.5 py-1 rounded-lg border border-emerald-200 text-emerald-700 hover:bg-emerald-50 text-[10px] font-bold"
                            >
                                Autoriser
                            </button>
                            <button
                                type="button"
                                @click="togglePermission(p.id, false)"
                                class="px-2.5 py-1 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 text-[10px] font-bold"
                            >
                                Révoquer
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

const props = defineProps({
    targetUser: Object,
    allPermissions: Array,
    userPerms: Object,
})

function togglePermission(permissionId, autorise) {
    router.post(`/administration/utilisateurs/${props.targetUser.id}/permissions`, {
        permission_id: permissionId,
        autorise: autorise,
    }, { preserveScroll: true })
}
</script>
