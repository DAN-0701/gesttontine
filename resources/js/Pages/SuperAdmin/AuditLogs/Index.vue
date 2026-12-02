<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Journal d'Audit de Sécurité</h1>
                <p class="text-xs text-gray-500 mt-1">Traçabilité complète et immuable de toutes les opérations sensibles effectuées sur la plateforme.</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Horodatage</th>
                                <th class="p-3.5">Association</th>
                                <th class="p-3.5">Auteur</th>
                                <th class="p-3.5">Action réalisée</th>
                                <th class="p-3.5">Cible</th>
                                <th class="p-3.5">Adresse IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="l in logs.data" :key="l.id" class="hover:bg-gray-50">
                                <td class="p-3.5 text-gray-500">{{ l.created_at }}</td>
                                <td class="p-3.5 font-bold text-gray-900">
                                    {{ l.association ? l.association.nom : 'Plateforme SaaS' }}
                                </td>
                                <td class="p-3.5">{{ l.user ? l.user.name : 'Système' }}</td>
                                <td class="p-3.5 font-mono text-[11px] font-bold text-[#1B6B4A]">{{ l.action }}</td>
                                <td class="p-3.5 text-gray-600">{{ l.model_type }} #{{ l.model_id || '-' }}</td>
                                <td class="p-3.5 font-mono text-gray-400">{{ l.ip_address || '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="logs.data.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucune entrée dans le journal d'audit.
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'

defineProps({
    logs: Object,
})
</script>
