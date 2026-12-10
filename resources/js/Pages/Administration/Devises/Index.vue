<template>
    <AppLayout>
        <div class="max-w-5xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2.5">
                    <Coins class="w-6 h-6 text-[#1B6B4A]" />
                    <span>Devise de l'Association</span>
                </h1>
                <p class="text-xs text-gray-500 mt-1">
                    Une seule devise est active à la fois. Elle est copiée et figée dans chaque nouveau cycle :
                    un changement de devise ne modifie jamais les cycles déjà créés.
                </p>
            </div>

            <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-4 flex items-start gap-3">
                <Coins class="w-4 h-4 text-[#1B6B4A] mt-0.5 shrink-0" />
                <div class="text-xs text-emerald-900">
                    <p class="font-bold">Devise active actuelle : {{ activeDevise ? `${activeDevise.code_devise} (${activeDevise.symbole || activeDevise.code_devise})` : 'Aucune (FCFA par défaut)' }}</p>
                    <p class="mt-1 text-emerald-800">
                        Le changement de devise est journalisé. Les montants des nouveaux cycles devront être saisis dans la nouvelle devise.
                        Les frais de gestion de la plateforme restent toujours exprimés en FCFA.
                    </p>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Code</th>
                                <th class="p-3.5">Nom</th>
                                <th class="p-3.5">Symbole</th>
                                <th class="p-3.5 text-center">Paiement en ligne</th>
                                <th class="p-3.5 text-center">Statut Association</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="d in devises" :key="d.id" :class="d.est_defaut ? 'bg-emerald-50/40' : 'hover:bg-gray-50/50'">
                                <td class="p-3.5 font-mono font-bold text-gray-900">
                                    {{ d.code_devise }}
                                    <span v-if="d.est_defaut" class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#1B6B4A] text-white">
                                        Devise active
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
                                        {{ d.est_actif ? 'Active' : 'Non active' }}
                                    </span>
                                    <span v-if="d.statut_global !== 'actif'" class="block text-[9px] text-red-500 mt-0.5">
                                        Désactivée par la plateforme
                                    </span>
                                </td>
                                <td class="p-3.5 text-right whitespace-nowrap">
                                    <button
                                        v-if="d.statut_global === 'actif' && !d.est_defaut"
                                        type="button"
                                        @click="demanderChangement(d)"
                                        class="px-2.5 py-1 rounded-lg border border-[#1B6B4A]/30 text-[#1B6B4A] hover:bg-[#1B6B4A]/10 text-xs font-bold cursor-pointer"
                                    >
                                        Choisir cette devise
                                    </button>
                                    <span v-else-if="d.est_defaut" class="text-[10px] font-semibold text-[#1B6B4A]">
                                        Utilisée pour les nouveaux cycles
                                    </span>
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
            title="Changer la devise de l'association"
            :message="confirm.message"
            confirmText="Changer la devise"
            :isDanger="false"
            @confirm="confirmerChangement"
            @cancel="confirm.show = false"
        />
    </AppLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { Coins } from 'lucide-vue-next'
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

const confirm = ref({
    show: false,
    message: '',
    devise: null,
})

function demanderChangement(devise) {
    confirm.value = {
        show: true,
        devise,
        message: `La devise ${devise.code_devise} deviendra la seule devise active de l'association. Les cycles existants conserveront leur devise actuelle. Les montants des nouveaux cycles devront être saisis en ${devise.symbole || devise.code_devise}. Confirmer ?`,
    }
}

function confirmerChangement() {
    const devise = confirm.value.devise
    confirm.value.show = false
    if (!devise) return
    router.post(`/administration/devises/${devise.id}/defaut`, {}, { preserveScroll: true })
}
</script>
