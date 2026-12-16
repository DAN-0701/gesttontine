<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-8">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Paramètres Globaux de la Plateforme</h1>
                    <p class="text-xs text-gray-500 mt-1">Définissez les rôles, statuts, périodicités et devises proposés par défaut lors de la création d'une association.</p>
                </div>
                <a href="/super-admin/roles" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold shadow-sm transition-all">
                    Gérer les Rôles Utilisateurs →
                </a>
            </div>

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
                            <span :class="[
                                'px-2 py-0.5 text-[10px] font-bold rounded-full',
                                r.statut ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                            ]">
                                {{ r.statut ? 'Actif' : 'Désactivé' }}
                            </span>
                        </div>
                        <p v-if="!roles || roles.length === 0" class="text-xs text-gray-400 italic">Aucun rôle global.</p>
                    </div>
                </div>

                <!-- Périodicités par défaut -->
                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <h3 class="text-base font-bold text-gray-900">Périodicités de cotisations par défaut</h3>
                    <div class="space-y-3">
                        <div v-for="p in periodicites" :key="p.id" class="p-3.5 rounded-xl bg-[#F5F5F0] border border-gray-100 flex items-center justify-between gap-3">
                            <div>
                                <p class="text-xs font-bold text-gray-900 capitalize">{{ p.code_periodicite }}</p>
                                <p class="text-[11px] text-gray-500 mt-0.5">{{ p.description }} · {{ p.duree_jours }} jours</p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span :class="[
                                    'px-2 py-0.5 text-[10px] font-bold rounded-full',
                                    p.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                ]">
                                    {{ p.actif ? 'Active' : 'Désactivée' }}
                                </span>
                                <button
                                    type="button"
                                    @click="toggle('periodicites', p)"
                                    class="px-2 py-1 text-[10px] font-bold rounded-lg border border-gray-300 hover:bg-white cursor-pointer"
                                >
                                    {{ p.actif ? 'Désactiver' : 'Activer' }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Statuts Membres par défaut -->
                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <h3 class="text-base font-bold text-gray-900">Statuts des Membres par défaut</h3>
                    <div class="space-y-3">
                        <div v-for="sm in statutsMembres" :key="sm.id" class="p-3.5 rounded-xl bg-[#F5F5F0] border border-gray-100 flex items-center justify-between gap-3">
                            <div>
                                <p class="text-xs font-bold text-gray-900 capitalize">{{ sm.code_statut }}</p>
                                <p class="text-[11px] text-gray-500 mt-0.5">{{ sm.description_statut }}</p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span :class="[
                                    'px-2 py-0.5 text-[10px] font-bold rounded-full',
                                    sm.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                ]">
                                    {{ sm.actif ? 'Actif' : 'Désactivé' }}
                                </span>
                                <button
                                    type="button"
                                    @click="toggle('statuts-membres', sm)"
                                    class="px-2 py-1 text-[10px] font-bold rounded-lg border border-gray-300 hover:bg-white cursor-pointer"
                                >
                                    {{ sm.actif ? 'Désactiver' : 'Activer' }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Statuts Utilisateurs par défaut -->
                <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                    <h3 class="text-base font-bold text-gray-900">Statuts des Utilisateurs par défaut</h3>
                    <div class="space-y-3">
                        <div v-for="su in statutsUsers" :key="su.id" class="p-3.5 rounded-xl bg-[#F5F5F0] border border-gray-100 flex items-center justify-between gap-3">
                            <div>
                                <p class="text-xs font-bold text-gray-900 capitalize">{{ su.code_statut }}</p>
                                <p class="text-[11px] text-gray-500 mt-0.5">{{ su.description_statut }}</p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span :class="[
                                    'px-2 py-0.5 text-[10px] font-bold rounded-full',
                                    su.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                ]">
                                    {{ su.actif ? 'Actif' : 'Désactivé' }}
                                </span>
                                <button
                                    type="button"
                                    @click="toggle('statuts-utilisateurs', su)"
                                    class="px-2 py-1 text-[10px] font-bold rounded-lg border border-gray-300 hover:bg-white cursor-pointer"
                                >
                                    {{ su.actif ? 'Désactiver' : 'Activer' }}
                                </button>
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
        <ConfirmModal :show="confirmState.show" :title="confirmState.title" :message="confirmState.message" :confirm-text="confirmState.confirmText" :is-danger="confirmState.isDanger" @confirm="confirmAction" @cancel="confirmState.show = false" />
    </SuperAdminLayout>
</template>

<script setup>
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'

const confirmState = ref({ show:false,title:'',message:'',confirmText:'Confirmer',isDanger:false,action:null })
function askConfirm({title,message,confirmText='Confirmer',isDanger=false,action}){ confirmState.value={show:true,title,message,confirmText,isDanger,action} }
function confirmAction(){ const action=confirmState.value.action; confirmState.value.show=false; if(action) action() }

defineProps({
    roles: Array,
    permissions: Array,
    statutsMembres: Array,
    statutsUsers: Array,
    periodicites: Array,
    devises: Array,
})

function toggle(type, item) {
    const label = item.code_periodicite || item.code_statut || item.nom_statut || item.nom_devise || item.nom || item.id
    askConfirm({
        title: 'Changer le statut',
        message: `Changer le statut de « ${label} » ?`,
        confirmText: 'Confirmer',
        isDanger: false,
        action: () => router.post(`/super-admin/parametres/${type}/${item.id}/toggle`, {}, { preserveScroll: true }),
    })
}
</script>
