<template>
    <SuperAdminLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Gestion des Associations</h1>
                    <p class="text-xs text-gray-500 mt-1">Consultez, approuvez, suspendez ou réactivez les tontines locataires.</p>
                </div>

                <Link
                    href="/demarrer"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-bold shadow-xs transition-colors self-start sm:self-auto"
                >
                    <span>+ Créer une association</span>
                </Link>
            </div>

            <!-- Filters -->
            <div class="bg-white p-4 rounded-2xl border border-gray-200 flex flex-wrap gap-4 items-center justify-between">
                <input
                    v-model="search"
                    @input="applyFilters"
                    type="text"
                    placeholder="Rechercher par nom ou adresse..."
                    class="px-4 py-2 border border-gray-200 rounded-xl text-xs w-72 focus:ring-2 focus:ring-gray-900"
                />

                <div class="flex items-center gap-2">
                    <span class="text-xs font-semibold text-gray-500">Statut :</span>
                    <select v-model="statut" @change="applyFilters" class="px-3 py-1.5 border border-gray-200 rounded-xl text-xs bg-white font-medium">
                        <option value="">Tous les statuts</option>
                        <option value="en_activite">En activité</option>
                        <option value="en_attente">En attente</option>
                        <option value="suspendue">Suspendue</option>
                    </select>
                </div>
            </div>

            <!-- Table -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Association</th>
                                <th class="p-3.5">Adresse</th>
                                <th class="p-3.5">Moyen paiement</th>
                                <th class="p-3.5">Participants</th>
                                <th class="p-3.5">Cycles</th>
                                <th class="p-3.5">Statut</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="a in associations.data" :key="a.id" class="hover:bg-gray-50">
                                <td class="p-3.5 font-bold text-gray-900">{{ a.nom }}</td>
                                <td class="p-3.5">{{ a.adresse || '-' }}</td>
                                <td class="p-3.5">{{ a.moyen_paiement || '-' }}</td>
                                <td class="p-3.5">{{ a.members_count }} membres</td>
                                <td class="p-3.5">{{ a.cycles_count }} cycles</td>
                                <td class="p-3.5">
                                    <span :class="[
                                        'px-2.5 py-0.5 rounded-full text-[10px] font-bold capitalize',
                                        a.statut === 'en_activite' ? 'bg-emerald-100 text-emerald-800' :
                                        a.statut === 'suspendue' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800'
                                    ]">
                                        {{ a.statut }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-right space-y-2">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        <button
                                            type="button"
                                            @click="administrerAssociation(a)"
                                            class="px-2.5 py-1 rounded-lg bg-[#1B6B4A] hover:bg-[#155A3E] text-white font-bold text-[10px] cursor-pointer"
                                        >
                                            {{ Number(a.id) === Number(activeAssociationId) ? 'Association active' : 'Administrer' }}
                                        </button>
                                        <button
                                            v-if="a.statut !== 'en_activite'"
                                            type="button"
                                            @click="changerStatut(a, 'en_activite')"
                                            class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px]"
                                        >
                                            {{ a.statut === 'suspendue' ? 'Réactiver' : 'Approuver' }}
                                        </button>
                                        <button
                                            v-if="a.statut === 'en_activite'"
                                            type="button"
                                            @click="changerStatut(a, 'suspendue')"
                                            class="px-2.5 py-1 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold text-[10px]"
                                        >
                                            Suspendre
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="associations.data.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucune association trouvée.
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        :links="associations.links"
                        :from="associations.from"
                        :to="associations.to"
                        :total="associations.total"
                        :per-page="associations.per_page"
                        @update:per-page="changePerPage"
                    />
                </div>
            </div>

        </div>

        <ConfirmModal :show="confirmState.show" :title="confirmState.title" :message="confirmState.message" :confirm-text="confirmState.confirmText" :is-danger="confirmState.isDanger" @confirm="confirmAction" @cancel="confirmState.show = false" />
    </SuperAdminLayout>
</template>

<script setup>
import { ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'

const props = defineProps({
    associations: Object,
    filters: Object,
    activeAssociationId: {
        type: Number,
        default: null,
    },
})

const search = ref(props.filters?.search || '')
const statut = ref(props.filters?.statut || '')
const confirmState = ref({ show:false,title:'',message:'',confirmText:'Confirmer',isDanger:false,action:null })
function askConfirm({title,message,confirmText='Confirmer',isDanger=false,action}){ confirmState.value={show:true,title,message,confirmText,isDanger,action} }
function confirmAction(){ const action=confirmState.value.action; confirmState.value.show=false; if(action) action() }

function applyFilters() {
    router.get('/super-admin/associations', {
        search: search.value,
        statut: statut.value,
    }, { preserveState: true, replace: true })
}

function changePerPage(value) {
    router.get('/super-admin/associations', {
        search: search.value,
        statut: statut.value,
        per_page: Number(value) || 10,
    }, { preserveState: true, replace: true })
}

function administrerAssociation(association) {
    router.post('/super-admin/administration-association/selectionner', {
        association_id: association.id,
    })
}

function changerStatut(association, nouveauStatut) {
    askConfirm({
        title: 'Changer le statut',
        message: `Confirmer le passage au statut "${nouveauStatut}" pour ${association.nom} ?`,
        confirmText: 'Confirmer',
        isDanger: nouveauStatut !== 'actif',
        action: () => router.post(`/super-admin/associations/${association.id}/statut`, { statut: nouveauStatut }),
    })
}
</script>
