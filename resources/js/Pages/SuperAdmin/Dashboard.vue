<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-8">
            <div>
                <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2.5">
                    <LayoutDashboard class="w-6 h-6 text-[#1B6B4A]" />
                    <span>Tableau de bord Plateforme SaaS</span>
                </h1>
                <p class="text-xs text-gray-500 mt-1">Supervision globale de l'ensemble des associations, membres, cycles et paiements.</p>
            </div>

            <!-- KPI Cards Grid -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold text-gray-500">Total Associations</p>
                        <p class="text-3xl font-black text-gray-900 mt-1">{{ stats.total_associations }}</p>
                        <p class="text-[11px] text-emerald-600 font-semibold mt-1">{{ stats.associations_actives }} actives</p>
                    </div>
                    <div class="p-2.5 rounded-xl bg-[#1B6B4A]/10 text-[#1B6B4A]">
                        <Building2 class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold text-gray-500">Total Participants</p>
                        <p class="text-3xl font-black text-gray-900 mt-1">{{ stats.total_membres }}</p>
                        <p class="text-[11px] text-gray-400 mt-1">Sur toutes les associations</p>
                    </div>
                    <div class="p-2.5 rounded-xl bg-blue-50 text-blue-600">
                        <Users class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold text-gray-500">Cycles Actifs</p>
                        <p class="text-3xl font-black text-[#1B6B4A] mt-1">{{ stats.cycles_actifs }}</p>
                        <p class="text-[11px] text-gray-400 mt-1">{{ stats.total_cycles }} créés au total</p>
                    </div>
                    <div class="p-2.5 rounded-xl bg-emerald-50 text-[#1B6B4A]">
                        <RefreshCw class="w-5 h-5" />
                    </div>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold text-gray-500">Volume Collecté</p>
                        <p class="text-2xl font-black text-gray-900 mt-1">{{ formatMontant(stats.volume_collecte) }} FCFA</p>
                        <p class="text-[11px] text-gray-400 mt-1">{{ stats.total_paiements }} transactions</p>
                    </div>
                    <div class="p-2.5 rounded-xl bg-amber-50 text-amber-600">
                        <Wallet class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Associations Récentes -->
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                    <h2 class="text-base font-bold text-gray-900">Dernières Associations Enregistrées</h2>
                    <Link href="/super-admin/associations" class="text-xs text-[#1B6B4A] hover:underline font-bold">
                        Voir toutes les associations →
                    </Link>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3">Association</th>
                                <th class="p-3">Adresse</th>
                                <th class="p-3">Statut</th>
                                <th class="p-3">Membres</th>
                                <th class="p-3">Cycles</th>
                                <th class="p-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="a in recentAssociations" :key="a.id" class="hover:bg-gray-50">
                                <td class="p-3 font-bold text-gray-900">{{ a.nom }}</td>
                                <td class="p-3">{{ a.adresse || 'Non renseignée' }}</td>
                                <td class="p-3">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                        a.statut === 'en_activite' ? 'bg-emerald-100 text-emerald-800' :
                                        a.statut === 'suspendue' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800'
                                    ]">
                                        {{ a.statut }}
                                    </span>
                                </td>
                                <td class="p-3">{{ a.members_count }} membres</td>
                                <td class="p-3">{{ a.cycles_count }} cycles</td>
                                <td class="p-3 text-right">
                                    <Link :href="`/super-admin/associations?search=${a.nom}`" class="text-xs text-[#1B6B4A] hover:underline font-bold">
                                        Détails
                                    </Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Dernières opérations d'audit -->
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-2xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                    <h2 class="text-base font-bold text-gray-900">Dernières modifications du système</h2>
                    <Link href="/super-admin/audit-logs" class="text-xs text-[#1B6B4A] hover:underline font-bold">
                        Consulter tout l'historique →
                    </Link>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3">Date</th>
                                <th class="p-3">Association</th>
                                <th class="p-3">Utilisateur</th>
                                <th class="p-3">Action</th>
                                <th class="p-3">Adresse IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="log in recentLogs" :key="log.id" class="hover:bg-gray-50">
                                <td class="p-3 text-gray-500">{{ formatDateTimeFr(log.created_at) }}</td>
                                <td class="p-3 font-semibold">{{ log.association ? log.association.nom : 'Plateforme' }}</td>
                                <td class="p-3">{{ log.user ? log.user.name : 'Système' }}</td>
                                <td class="p-3 font-semibold text-gray-900">{{ actionLabel(log.action) }}</td>
                                <td class="p-3 text-gray-400 font-mono">{{ log.ip_address || '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { Link } from '@inertiajs/vue3'
import { LayoutDashboard, Building2, Users, RefreshCw, Wallet } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import { formatDateTimeFr } from '@/utils/date'
import { actionLabel } from '@/utils/labels'

defineProps({
    stats: Object,
    recentAssociations: Array,
    recentLogs: Array,
})

function formatMontant(v) {
    if (!v) return '0'
    return Number(v).toLocaleString('fr-FR')
}
</script>
