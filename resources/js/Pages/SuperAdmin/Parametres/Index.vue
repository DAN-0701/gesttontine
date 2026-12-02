<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-8">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Paramètres Globaux de la Plateforme</h1>
                <p class="text-xs text-gray-500 mt-1">Définissez les rôles, permissions, statuts, périodicités et devises proposés par défaut lors de la création d'une association.</p>
            </div>

            <!-- Tabs / Sections Grid -->
            <div class="grid md:grid-cols-2 gap-6">
                <!-- Rôles par défaut -->
                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <h3 class="text-base font-bold text-gray-900">Rôles système par défaut</h3>
                    <div class="space-y-3">
                        <div v-for="r in roles" :key="r.id" class="p-3.5 rounded-xl bg-[#F5F5F0] border border-gray-100 flex items-center justify-between">
                            <div>
                                <p class="text-xs font-bold text-gray-900 capitalize">{{ r.nom }}</p>
                                <p class="text-[11px] text-gray-500 mt-0.5">{{ r.description || 'Rôle standard' }}</p>
                            </div>
                            <span class="px-2 py-0.5 bg-emerald-100 text-emerald-800 text-[10px] font-bold rounded-full">Actif</span>
                        </div>
                    </div>
                </div>

                <!-- Périodicités par défaut -->
                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <h3 class="text-base font-bold text-gray-900">Périodicités de cotisations par défaut</h3>
                    <div class="space-y-3">
                        <div v-for="p in periodicites" :key="p.id" class="p-3.5 rounded-xl bg-[#F5F5F0] border border-gray-100 flex items-center justify-between">
                            <div>
                                <p class="text-xs font-bold text-gray-900 capitalize">{{ p.code_periodicite }}</p>
                                <p class="text-[11px] text-gray-500 mt-0.5">{{ p.description }} · {{ p.duree_jours }} jours</p>
                            </div>
                            <span class="text-xs font-bold text-gray-500 font-mono">{{ p.duree_jours }}j</span>
                        </div>
                    </div>
                </div>

                <!-- Statuts Membres par défaut -->
                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <h3 class="text-base font-bold text-gray-900">Statuts des Membres par défaut</h3>
                    <div class="space-y-3">
                        <div v-for="sm in statutsMembres" :key="sm.id" class="p-3.5 rounded-xl bg-[#F5F5F0] border border-gray-100 flex items-center justify-between">
                            <div>
                                <p class="text-xs font-bold text-gray-900 capitalize">{{ sm.code_statut }}</p>
                                <p class="text-[11px] text-gray-500 mt-0.5">{{ sm.description_statut }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Devises par défaut -->
                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <h3 class="text-base font-bold text-gray-900">Devises monétaires par défaut</h3>
                    <div class="space-y-3">
                        <div v-for="d in devises" :key="d.id" class="p-3.5 rounded-xl bg-[#F5F5F0] border border-gray-100 flex items-center justify-between">
                            <div>
                                <p class="text-xs font-bold text-gray-900 font-mono">{{ d.code_devise }}</p>
                                <p class="text-[11px] text-gray-500 mt-0.5">{{ d.nom_devise }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'

defineProps({
    roles: Array,
    permissions: Array,
    statutsMembres: Array,
    statutsUsers: Array,
    periodicites: Array,
    devises: Array,
})
</script>
