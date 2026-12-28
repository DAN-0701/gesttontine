<template>
    <AppLayout>
        <div class="max-w-5xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2.5">
                    <Coins class="w-6 h-6 text-[#1B6B4A]" />
                    <span>Devises de l'Association</span>
                </h1>
                <p class="text-xs text-gray-500 mt-1">
                    Plusieurs devises peuvent être disponibles à la fois. Une seule est la devise par défaut :
                    elle est présélectionnée lors de la création d'un cycle. La devise reste ensuite figée dans chaque cycle
                    créé.
                </p>
            </div>

            <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-4 flex items-start gap-3">
                <Coins class="w-4 h-4 text-[#1B6B4A] mt-0.5 shrink-0" />
                <div class="text-xs text-emerald-900">
                    <p class="font-bold">Devise par défaut : {{ activeDevise ? `${activeDevise.code_devise} (${activeDevise.symbole || activeDevise.code_devise})` : 'Aucune (FCFA par défaut)' }}</p>
                    <p class="mt-1 text-emerald-800">
                        Toute activation, désactivation ou changement de devise est journalisé. Les montants des nouveaux cycles devront être saisis dans la devise choisie.
                        Les frais de gestion de la plateforme restent toujours exprimés en FCFA.
                    </p>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par code, nom ou symbole..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="filtreCinetpay" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">Paiement en ligne : Tous</option>
                        <option value="oui">CinetPay OK</option>
                        <option value="non">Manuel uniquement</option>
                    </select>
                    <select v-model="filtreStatut" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="all">Disponibilité : Toutes</option>
                        <option value="actif">Disponible</option>
                        <option value="inactif">Non disponible</option>
                    </select>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Code</th>
                                <th class="p-3.5">Nom</th>
                                <th class="p-3.5">Symbole</th>
                                <th class="p-3.5 text-center">Paiement en ligne</th>
                                <th class="p-3.5 text-center">Disponibilité</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="d in filteredDevises" :key="d.id" :class="d.est_defaut ? 'bg-emerald-50/40' : 'hover:bg-gray-50/50'">
                                <td class="p-3.5 font-mono font-bold text-gray-900">
                                    {{ d.code_devise }}
                                    <span v-if="d.est_defaut" class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#1B6B4A] text-white">
                                        Par défaut
                                    </span>
                                </td>
                                <td class="p-3.5 font-bold text-gray-900">{{ d.nom_devise }}</td>
                                <td class="p-3.5">{{ d.symbole }}</td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        d.supporte_cinetpay ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-600'
                                    ]">
                                        {{ d.supporte_cinetpay ? 'CinetPay OK' : 'Manuel uniquement' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2.5 py-0.5 rounded-full text-[10px] font-bold',
                                        d.est_actif ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600'
                                    ]">
                                        {{ d.est_actif ? 'Disponible' : 'Non disponible' }}
                                    </span>
                                    <span v-if="d.statut_global !== 'actif'" class="block text-[9px] text-red-500 mt-0.5">
                                        Désactivée par la plateforme
                                    </span>
                                </td>
                                <td class="p-3.5 text-right whitespace-nowrap space-x-1.5">
                                    <template v-if="d.statut_global === 'actif'">
                                        <button
                                            v-if="!d.est_defaut"
                                            type="button"
                                            @click="demanderDefaut(d)"
                                            class="px-2.5 py-1 rounded-lg border border-[#1B6B4A]/30 text-[#1B6B4A] hover:bg-[#1B6B4A]/10 text-xs font-bold cursor-pointer"
                                        >
                                            Définir par défaut
                                        </button>
                                        <button
                                            v-if="d.est_actif && !d.est_defaut"
                                            type="button"
                                            @click="demanderDesactivation(d)"
                                            class="px-2.5 py-1 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 text-xs font-bold cursor-pointer"
                                        >
                                            Désactiver
                                        </button>
                                        <button
                                            v-if="!d.est_actif"
                                            type="button"
                                            @click="activer(d)"
                                            class="px-2.5 py-1 rounded-lg border border-emerald-200 text-emerald-700 hover:bg-emerald-50 text-xs font-bold cursor-pointer"
                                        >
                                            Activer
                                        </button>
                                        <span v-if="d.est_defaut" class="text-[10px] font-semibold text-[#1B6B4A]">
                                            Présélectionnée pour les nouveaux cycles
                                        </span>
                                    </template>
                                    <span v-else class="text-[10px] text-gray-400">
                                        Indisponible
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <ConfirmModal
            :show="confirm.show"
            :title="confirm.title"
            :message="confirm.message"
            :confirmText="confirm.confirmText"
            :isDanger="confirm.isDanger"
            @confirm="confirmer"
            @cancel="confirm.show = false"
        />
    </AppLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { Coins, Search } from 'lucide-vue-next'
import AppLayout from '@/Layouts/AppLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'

const props = defineProps({
    devises: {
        type: Array,
        default: () => [],
    },
    deviseActiveId: {
        type: Number,
        default: null,
    },
})

const activeDevise = computed(() =>
    props.devises.find((d) => Number(d.id) === Number(props.deviseActiveId)) || null
)

const search = ref('')
const filtreCinetpay = ref('all')
const filtreStatut = ref('all')

const filteredDevises = computed(() => {
    const q = search.value.trim().toLowerCase()
    return props.devises.filter((d) => {
        const matchText = !q
            || (d.code_devise || '').toLowerCase().includes(q)
            || (d.nom_devise || '').toLowerCase().includes(q)
            || (d.symbole || '').toLowerCase().includes(q)
        const matchCp = filtreCinetpay.value === 'all'
            || (filtreCinetpay.value === 'oui' && d.supporte_cinetpay)
            || (filtreCinetpay.value === 'non' && !d.supporte_cinetpay)
        const matchStatut = filtreStatut.value === 'all'
            || (filtreStatut.value === 'actif' && d.est_actif)
            || (filtreStatut.value === 'inactif' && !d.est_actif)
        return matchText && matchCp && matchStatut
    })
})

const confirm = ref({
    show: false,
    title: '',
    message: '',
    confirmText: 'Confirmer',
    isDanger: false,
    action: null,
    devise: null,
})

function demanderDefaut(devise) {
    confirm.value = {
        show: true,
        title: 'Définir la devise par défaut',
        devise,
        action: 'defaut',
        confirmText: 'Définir par défaut',
        isDanger: false,
        message: `La devise ${devise.code_devise} deviendra la devise par défaut de l'association. Les autres devises resteront disponibles. Confirmer ?`,
    }
}

function demanderDesactivation(devise) {
    confirm.value = {
        show: true,
        title: 'Désactiver cette devise',
        devise,
        action: 'desactiver',
        confirmText: 'Désactiver',
        isDanger: true,
        message: `La devise ${devise.code_devise} ne sera plus proposée lors de la création d'un cycle. Les cycles existants conserveront leur devise. Confirmer ?`,
    }
}

function activer(devise) {
    router.post(`/administration/devises/${devise.id}/toggle`, {}, { preserveScroll: true })
}

function confirmer() {
    const devise = confirm.value.devise
    const action = confirm.value.action
    confirm.value.show = false
    if (!devise) return

    if (action === 'defaut') {
        router.post(`/administration/devises/${devise.id}/defaut`, {}, { preserveScroll: true })
    } else if (action === 'desactiver') {
        router.post(`/administration/devises/${devise.id}/toggle`, {}, { preserveScroll: true })
    }
}
</script>
