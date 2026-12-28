<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Clés d'accès Entreprise</h1>
                    <p class="text-xs text-gray-500 mt-1">Générez et distribuez des clés d'accès uniques pour autoriser la création de nouvelles associations.</p>
                </div>

                <form @submit.prevent="genererCles" class="flex items-center gap-3">
                    <select v-model="nombreCles" class="px-3 py-2 border rounded-xl text-xs bg-white font-medium">
                        <option :value="1">1 nouvelle clé</option>
                        <option :value="5">5 nouvelles clés</option>
                        <option :value="10">10 nouvelles clés</option>
                    </select>
                    <button
                        type="submit"
                        class="px-4 py-2 rounded-xl bg-gray-900 hover:bg-black text-white text-xs font-bold shadow-sm transition-all"
                    >
                        + Générer des clés
                    </button>
                </form>
            </div>

            <!-- Table -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <form @submit.prevent="rechercher" class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Rechercher par clé ou association..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <select v-model="statut" @change="rechercher" class="px-3 py-2 rounded-xl border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                        <option value="">Tous les statuts</option>
                        <option value="non_utilise">Non utilisée</option>
                        <option value="utilise">Utilisée</option>
                        <option value="revoque">Révoquée</option>
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold cursor-pointer">
                        Rechercher
                    </button>
                    <button v-if="search || statut" type="button" @click="reinitialiser" class="px-3 py-2 rounded-xl border border-gray-200 text-xs font-semibold text-gray-600 hover:bg-gray-50 cursor-pointer">
                        Effacer
                    </button>
                </form>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Clé d'accès</th>
                                <th class="p-3.5">Statut</th>
                                <th class="p-3.5">Association rattachée</th>
                                <th class="p-3.5">Date de création</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="c in cles.data" :key="c.id" class="hover:bg-gray-50">
                                <td class="p-3.5">
                                    <div class="flex items-center gap-2">
                                        <span class="font-mono font-bold text-gray-900">
                                            {{ revelees[c.id] ? c.cle : masquerCle(c.cle) }}
                                        </span>
                                        <button
                                            type="button"
                                            @click="toggleReveal(c)"
                                            class="px-2 py-0.5 rounded-md border border-gray-300 text-gray-700 hover:bg-gray-100 font-semibold text-[10px]"
                                            :title="revelees[c.id] ? 'Masquer la clé' : 'Réafficher la clé'"
                                        >
                                            {{ revelees[c.id] ? 'Masquer' : 'Révéler' }}
                                        </button>
                                        <button
                                            type="button"
                                            @click="copierCle(c)"
                                            class="px-2 py-0.5 rounded-md border border-gray-300 text-gray-700 hover:bg-gray-100 font-semibold text-[10px]"
                                        >
                                            {{ copieId === c.id ? 'Copiée ✓' : 'Copier' }}
                                        </button>
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2.5 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                        c.statut === 'non_utilise' ? 'bg-emerald-100 text-emerald-800' :
                                        c.statut === 'utilise' ? 'bg-blue-100 text-blue-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ c.statut === 'non_utilise' ? 'non utilisée' : (c.statut === 'utilise' ? 'utilisée' : 'révoquée') }}
                                    </span>
                                </td>
                                <td class="p-3.5 font-semibold text-gray-800">
                                    {{ c.association ? c.association.nom : 'Non encore attribuée' }}
                                </td>
                                <td class="p-3.5 text-gray-500">{{ formatDateFr(c.created_at) }}</td>
                                <td class="p-3.5 text-right">
                                    <div class="flex justify-end gap-2">
                                        <button
                                            v-if="c.statut !== 'revoque'"
                                            type="button"
                                            @click="revoquerCle(c)"
                                            class="px-2.5 py-1 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 font-bold text-[10px]"
                                        >
                                            Révoquer
                                        </button>
                                        <button
                                            v-else
                                            type="button"
                                            @click="reactiverCle(c)"
                                            class="px-2.5 py-1 rounded-lg border border-emerald-200 text-emerald-700 hover:bg-emerald-50 font-bold text-[10px]"
                                        >
                                            Réactiver
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="cles.data.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucune clé d'accès générée.
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="cles.links"
                        :from="cles.from"
                        :to="cles.to"
                        :total="cles.total"
                        :per-page="cles.per_page"
                        @update:per-page="changePerPage"
                    />
                </div>
            </div>

            <ConfirmModal
                :show="confirmState.show"
                :title="confirmState.title"
                :message="confirmState.message"
                :confirm-text="confirmState.confirmText"
                :is-danger="confirmState.isDanger"
                @confirm="confirmAction"
                @cancel="confirmState.show = false"
            />
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { ref, reactive } from 'vue'
import { router } from '@inertiajs/vue3'
import { Search } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'
import { formatDateFr } from '@/utils/date'

const props = defineProps({
    cles: Object,
    filters: {
        type: Object,
        default: () => ({ search: '', statut: '' }),
    },
})

const search = ref(props.filters?.search || '')
const statut = ref(props.filters?.statut || '')

function rechercher() {
    router.get('/super-admin/cles-acces', {
        search: search.value || undefined,
        statut: statut.value || undefined,
        per_page: props.cles?.per_page || 10,
    }, { preserveState: true, preserveScroll: true, replace: true })
}

function reinitialiser() {
    search.value = ''
    statut.value = ''
    rechercher()
}

const nombreCles = ref(1)
const revelees = reactive({})
const copieId = ref(null)
const confirmState = ref({ show:false,title:'',message:'',confirmText:'Confirmer',isDanger:false,action:null })

function masquerCle(cle) {
    if (!cle) return '—'
    return '•••••-•••••-•••••'
}

function toggleReveal(cle) {
    revelees[cle.id] = !revelees[cle.id]
}

async function copierCle(cle) {
    if (!cle.cle) return

    try {
        await navigator.clipboard.writeText(cle.cle)
        copieId.value = cle.id
        setTimeout(() => {
            if (copieId.value === cle.id) copieId.value = null
        }, 2000)
    } catch (e) {
        // Repli pour les navigateurs sans API clipboard.
        const input = document.createElement('textarea')
        input.value = cle.cle
        document.body.appendChild(input)
        input.select()
        document.execCommand('copy')
        document.body.removeChild(input)
        copieId.value = cle.id
        setTimeout(() => {
            if (copieId.value === cle.id) copieId.value = null
        }, 2000)
    }
}

function changePerPage(value) {
    router.get('/super-admin/cles-acces', {
        search: search.value || undefined,
        statut: statut.value || undefined,
        per_page: Number(value) || 10,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

function askRevoke(cle) {
    confirmState.value = {
        show: true,
        title: 'Révoquer cette clé',
        message: `Voulez-vous révoquer la clé ${masquerCle(cle.cle)} ? Cette action empêchera son utilisation.`,
        confirmText: 'Révoquer',
        isDanger: true,
        action: () => router.post(`/super-admin/cles-acces/${cle.id}/revoquer`, {}, { preserveScroll: true }),
    }
}

function confirmAction() {
    const action = confirmState.value.action
    confirmState.value.show = false
    if (action) action()
}

function revoquerCle(cle){ askRevoke(cle) }

function reactiverCle(cle) {
    confirmState.value = {
        show: true,
        title: 'Réactiver cette clé',
        message: `Voulez-vous réactiver la clé ${masquerCle(cle.cle)} ? Elle pourra de nouveau être utilisée.`,
        confirmText: 'Réactiver',
        isDanger: false,
        action: () => router.post(`/super-admin/cles-acces/${cle.id}/reactiver`, {}, { preserveScroll: true }),
    }
}

function genererCles() {
    router.post('/super-admin/cles-acces', {
        nombre: nombreCles.value,
    })
}

</script>
