<template>
    <SuperAdminLayout>
        <div class="max-w-5xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900 flex items-center gap-2.5">
                    <ShieldCheck class="w-7 h-7 text-[#1B6B4A]" />
                    Administration Association
                </h1>
                <p class="text-xs text-gray-500 mt-1">
                    Sélectionnez une association pour accéder à son espace d'administration complet tout en conservant votre identité {{ roleLabel }}.
                </p>
            </div>

            <!-- Carte de sélection directe -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-xs p-6 space-y-4">
                <div class="rounded-xl bg-[#1B6B4A]/5 border border-[#1B6B4A]/20 p-4 text-xs text-gray-700 leading-relaxed">
                    <strong class="text-[#1B6B4A]">Traçabilité garantie :</strong>
                    aucune usurpation d'identité n'est effectuée. Toutes les opérations réalisées dans l'espace de l'association sélectionnée sont enregistrées dans le journal d'audit à votre nom (<strong>{{ roleLabel }}</strong>).
                </div>

                <form @submit.prevent="soumettreSelection" class="flex flex-col sm:flex-row items-stretch sm:items-end gap-3">
                    <div class="flex-1">
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">Sélectionner une association *</label>
                        <select
                            v-model="selectedId"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 bg-white text-sm font-semibold text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option :value="null" disabled>— Choisir une association —</option>
                            <option v-for="a in associations" :key="a.id" :value="a.id">
                                {{ a.nom }} ({{ a.statut }})
                            </option>
                        </select>
                    </div>

                    <button
                        type="submit"
                        :disabled="!selectedId || form.processing"
                        class="px-5 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-bold shadow-xs transition-colors disabled:opacity-50 cursor-pointer flex items-center justify-center gap-2"
                    >
                        <span>Accéder à l'administration</span>
                        <ArrowRight class="w-4 h-4" />
                    </button>
                </form>
            </div>

            <!-- Liste rapide des associations -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <h2 class="text-sm font-bold text-gray-900">Associations disponibles ({{ filteredAssociations.length }})</h2>
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Rechercher une association..."
                        class="w-full sm:w-72 px-3 py-1.5 rounded-xl border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                    />
                </div>
                <div class="divide-y divide-gray-100">
                    <div
                        v-for="a in filteredAssociations"
                        :key="a.id"
                        class="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-gray-50/70 transition-colors"
                    >
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-bold text-gray-900">{{ a.nom }}</span>
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        a.statut === 'en_activite'
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-amber-100 text-amber-800'
                                    ]"
                                >
                                    {{ a.statut }}
                                </span>
                                <span
                                    v-if="Number(a.id) === Number(activeAssociationId)"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#1B6B4A] text-white"
                                >
                                    Active
                                </span>
                            </div>
                            <p class="text-xs text-gray-500 mt-1">
                                {{ a.membres_count }} membre(s) · {{ a.cycles_count }} cycle(s) · {{ a.users_count }} utilisateur(s)
                            </p>
                        </div>

                        <button
                            type="button"
                            @click="activerDirect(a.id)"
                            class="px-4 py-2 rounded-xl bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-bold transition-colors cursor-pointer shrink-0"
                        >
                            Administrer cette association
                        </button>
                    </div>
                    <div v-if="associations.length === 0" class="p-8 text-center text-xs text-gray-400">
                        Aucune association enregistrée.
                    </div>
                </div>
            </div>
        </div>
    </SuperAdminLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useForm, router } from '@inertiajs/vue3'
import { ArrowRight, ShieldCheck } from 'lucide-vue-next'
import SuperAdminLayout from '@/Layouts/SuperAdminLayout.vue'

const props = defineProps({
    associations: {
        type: Array,
        default: () => [],
    },
    activeAssociationId: {
        type: Number,
        default: null,
    },
    isSuperAdmin: {
        type: Boolean,
        default: true,
    },
})

const roleLabel = computed(() => (props.isSuperAdmin ? 'Super Administrateur' : 'Administrateur Plateforme'))

const search = ref('')
const filteredAssociations = computed(() => {
    const q = search.value.trim().toLowerCase()
    if (!q) return props.associations
    return props.associations.filter((a) =>
        (a.nom || '').toLowerCase().includes(q) || (a.statut || '').toLowerCase().includes(q)
    )
})

const selectedId = ref(props.activeAssociationId || (props.associations[0]?.id ?? null))
const form = useForm({
    association_id: selectedId.value,
})

function soumettreSelection() {
    if (!selectedId.value) return
    form.association_id = selectedId.value
    form.post('/super-admin/administration-association/selectionner')
}

function activerDirect(id) {
    router.post('/super-admin/administration-association/selectionner', {
        association_id: id,
    })
}
</script>
