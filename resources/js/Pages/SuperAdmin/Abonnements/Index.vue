<template>
    <SuperAdminLayout title="Gestion des abonnements">
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-extrabold text-gray-900">Formules d'abonnement</h1>
                    <p class="text-sm text-gray-500 mt-1">Créez et gérez les packs SaaS, leurs durées et leurs frais de gestion par cycle.</p>
                </div>
                <button
                    type="button"
                    @click="openCreate"
                    class="px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145238] text-white text-sm font-bold shadow-sm transition-colors cursor-pointer"
                >
                    + Nouvel abonnement
                </button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div
                    v-for="pack in abonnementsList"
                    :key="pack.id"
                    class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 flex flex-col justify-between"
                >
                    <div>
                        <div class="flex items-start justify-between gap-2 mb-3">
                            <div>
                                <h2 class="text-lg font-extrabold text-gray-900">{{ pack.nom }}</h2>
                                <span
                                    :class="pack.statut === 'actif' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600'"
                                    class="inline-block mt-1 px-2.5 py-0.5 rounded-full text-xs font-bold uppercase"
                                >
                                    {{ pack.statut }}
                                </span>
                            </div>
                            <span class="px-2.5 py-1 rounded-lg bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold">
                                {{ pack.duree_mois }} mois
                            </span>
                        </div>

                        <p class="text-sm text-gray-600 mb-4 min-h-[2.5rem]">{{ pack.description || 'Aucune description' }}</p>

                        <div class="bg-[#F5F5F0] rounded-xl p-4 space-y-2 text-sm mb-4">
                            <div class="flex justify-between">
                                <span class="text-gray-500">Prix</span>
                                <span class="font-extrabold text-[#1B6B4A]">{{ formatMontant(pack.montant) }} FCFA</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">Frais de gestion / cycle</span>
                                <span class="font-bold text-gray-800">{{ formatMontant(pack.frais_gestion_cycle) }} FCFA</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">Souscriptions</span>
                                <span class="font-semibold text-gray-800">{{ pack.souscriptions_count ?? 0 }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">Associations liées</span>
                                <span class="font-semibold text-gray-800">{{ pack.association_abonnements_count ?? 0 }}</span>
                            </div>
                        </div>

                        <div v-if="pack.souscriptions && pack.souscriptions.length" class="mb-4">
                            <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Souscriptions récentes</p>
                            <div class="space-y-1.5">
                                <div
                                    v-for="s in pack.souscriptions"
                                    :key="s.id"
                                    class="flex items-center justify-between text-xs bg-gray-50 px-2.5 py-1.5 rounded-lg"
                                >
                                    <span class="truncate text-gray-700 max-w-[140px]">{{ s.email }}</span>
                                    <span
                                        :class="s.statut === 'paye' ? 'text-emerald-700' : (s.statut === 'annule' ? 'text-red-600' : 'text-amber-600')"
                                        class="font-bold uppercase"
                                    >
                                        {{ s.statut }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 pt-3 border-t border-gray-100">
                        <button
                            type="button"
                            @click="openEdit(pack)"
                            class="flex-1 py-2 px-3 rounded-lg border border-gray-300 text-xs font-bold text-gray-700 hover:bg-gray-50 cursor-pointer"
                        >
                            Modifier
                        </button>
                        <button
                            type="button"
                            @click="toggleStatus(pack)"
                            :class="pack.statut === 'actif' ? 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100' : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'"
                            class="flex-1 py-2 px-3 rounded-lg border text-xs font-bold cursor-pointer"
                        >
                            {{ pack.statut === 'actif' ? 'Désactiver' : 'Activer' }}
                        </button>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm px-4 pb-4">
                <Pagination
                    :links="abonnements.links"
                    :from="abonnements.from"
                    :to="abonnements.to"
                    :total="abonnements.total"
                    :per-page="abonnements.per_page"
                    @update:per-page="changePerPage"
                />
            </div>
        </div>

        <!-- Modal Création / Modification -->
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
            <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-6 relative">
                <button type="button" @click="showModal = false" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>

                <h3 class="text-lg font-extrabold text-gray-900 mb-4">
                    {{ editingPack ? 'Modifier l\'abonnement' : 'Nouvel abonnement' }}
                </h3>

                <form @submit.prevent="submitForm" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Nom du pack *</label>
                        <input v-model="form.nom" type="text" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Description</label>
                        <textarea v-model="form.description" rows="2" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]"></textarea>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Montant (FCFA) *</label>
                            <input v-model="form.montant" type="number" min="0" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Durée (mois) *</label>
                            <input v-model="form.duree_mois" type="number" min="1" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Frais de gestion par cycle (FCFA) *</label>
                        <input v-model="form.frais_gestion_cycle" type="number" min="0" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" />
                    </div>

                    <div class="pt-2 flex justify-end gap-3">
                        <button type="button" @click="showModal = false" class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">
                            Annuler
                        </button>
                        <button type="submit" :disabled="form.processing" class="px-5 py-2 rounded-lg bg-[#1B6B4A] hover:bg-[#145238] text-white text-sm font-bold disabled:opacity-50 cursor-pointer">
                            {{ editingPack ? 'Enregistrer' : 'Créer' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import Pagination from '@/Components/Pagination.vue'

const props = defineProps({
    abonnements: {
        type: [Array, Object],
        default: () => [],
    },
})

const abonnementsList = computed(() =>
    Array.isArray(props.abonnements) ? props.abonnements : (props.abonnements?.data || [])
)

function changePerPage(value) {
    router.get('/super-admin/abonnements', { per_page: Number(value) || 10 }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

const showModal = ref(false)
const editingPack = ref(null)

const form = useForm({
    nom: '',
    description: '',
    montant: 0,
    duree_mois: 1,
    frais_gestion_cycle: 0,
})

function formatMontant(val) {
    return Number(val || 0).toLocaleString('fr-FR')
}

function openCreate() {
    editingPack.value = null
    form.reset()
    form.montant = 10000
    form.duree_mois = 1
    form.frais_gestion_cycle = 500
    showModal.value = true
}

function openEdit(pack) {
    editingPack.value = pack
    form.nom = pack.nom
    form.description = pack.description || ''
    form.montant = pack.montant
    form.duree_mois = pack.duree_mois
    form.frais_gestion_cycle = pack.frais_gestion_cycle
    showModal.value = true
}

function submitForm() {
    const url = editingPack.value
        ? `/super-admin/abonnements/${editingPack.value.id}`
        : '/super-admin/abonnements'

    form.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false
            editingPack.value = null
        },
    })
}

function toggleStatus(pack) {
    router.post(`/super-admin/abonnements/${pack.id}/toggle`, {}, {
        preserveScroll: true,
    })
}
</script>
