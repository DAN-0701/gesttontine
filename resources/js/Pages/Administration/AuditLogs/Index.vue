<template>
    <AppLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900">Modifications du système</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Historique clair des changements effectués dans votre association.
                        Vous ne voyez que les modifications de votre propre association.
                    </p>
                </div>
                <div class="text-xs font-semibold text-gray-500 bg-white border border-gray-200 rounded-lg px-3 py-2">
                    {{ logs.total || 0 }} entrée(s)
                </div>
            </div>

            <!-- Filtres -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs p-4 space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div class="md:col-span-2">
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Recherche</label>
                        <input
                            v-model="filters.search"
                            type="text"
                            placeholder="Action, module, utilisateur, adresse IP..."
                            class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            @keyup.enter="applyFilters"
                        />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Auteur</label>
                        <select v-model="filters.user_id" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                            <option value="">Tous</option>
                            <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Type d'action</label>
                        <select v-model="filters.action" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                            <option value="">Toutes les actions</option>
                            <option v-for="a in actions" :key="a" :value="a">{{ actionLabel(a) }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Module concerné</label>
                        <select v-model="filters.model_type" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]">
                            <option value="">Tous les modules</option>
                            <option v-for="m in modules" :key="m" :value="m">{{ moduleLabel(m) }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Date début</label>
                        <input v-model="filters.date_debut" type="date" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Date fin</label>
                        <input v-model="filters.date_fin" type="date" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]" />
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-gray-100">
                    <button
                        type="button"
                        @click="resetFilters"
                        class="px-4 py-2 rounded-lg border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer"
                    >
                        Réinitialiser
                    </button>
                    <button
                        type="button"
                        @click="applyFilters"
                        class="px-5 py-2 rounded-lg bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-bold cursor-pointer"
                    >
                        Filtrer
                    </button>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5 cursor-pointer select-none" @click="toggleSort('created_at')">
                                    Date & heure <span class="text-[#1B6B4A]">{{ sortIndicator('created_at') }}</span>
                                </th>
                                <th class="p-3.5">Auteur</th>
                                <th class="p-3.5">Modification effectuée</th>
                                <th class="p-3.5 cursor-pointer select-none" @click="toggleSort('model_type')">
                                    Module <span class="text-[#1B6B4A]">{{ sortIndicator('model_type') }}</span>
                                </th>
                                <th class="p-3.5">Adresse IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="l in logs.data" :key="l.id" class="hover:bg-gray-50 align-top">
                                <td class="p-3.5 text-gray-500 whitespace-nowrap">
                                    {{ formatDateTimeFr(l.created_at) }}
                                </td>
                                <td class="p-3.5">
                                    <p class="font-semibold text-gray-800">{{ l.user ? l.user.name : 'Système' }}</p>
                                    <p v-if="l.user" class="text-[10px] text-gray-400">{{ l.user.email }}</p>
                                </td>
                                <td class="p-3.5 text-gray-800">
                                    <p class="leading-relaxed">{{ describeLog(l) }}</p>
                                    <span class="inline-block mt-1.5 px-2 py-0.5 rounded-full bg-emerald-50 text-[#1B6B4A] font-bold text-[10px]">
                                        {{ actionLabel(l.action) }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-gray-600">
                                    {{ moduleLabel(l.model_type) }}
                                </td>
                                <td class="p-3.5 font-mono text-gray-400">{{ l.ip_address || '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="!logs.data || logs.data.length === 0" class="p-12 text-center text-gray-400 text-sm">
                    Aucune modification ne correspond à ces critères.
                </div>

                <div class="px-4 pb-4">
                    <Pagination
                        v-if="logs.links && logs.links.length"
                        :links="logs.links"
                        :from="logs.from"
                        :to="logs.to"
                        :total="logs.total"
                        :per-page="Number(filters.per_page) || 10"
                        @update:per-page="changePerPage"
                    />
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { reactive } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import { formatDateTimeFr } from '@/utils/date'
import { actionLabel, moduleLabel, humanize } from '@/utils/labels'

const props = defineProps({
    logs: Object,
    users: { type: Array, default: () => [] },
    actions: { type: Array, default: () => [] },
    modules: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
})

const filters = reactive({
    search: props.filters?.search || '',
    user_id: props.filters?.user_id || '',
    action: props.filters?.action || '',
    model_type: props.filters?.model_type || '',
    date_debut: props.filters?.date_debut || '',
    date_fin: props.filters?.date_fin || '',
    sort: props.filters?.sort || 'created_at',
    direction: props.filters?.direction || 'desc',
    per_page: Number(props.filters?.per_page) || 10,
})

function sortIndicator(column) {
    if (filters.sort !== column) return '↕'
    return filters.direction === 'asc' ? '↑' : '↓'
}

function buildParams() {
    const params = {}
    Object.entries(filters).forEach(([key, value]) => {
        if (value !== '' && value !== null && value !== undefined) {
            params[key] = value
        }
    })
    return params
}

function applyFilters() {
    filters.sort = filters.sort || 'created_at'
    router.get('/administration/audit-logs', buildParams(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

function resetFilters() {
    filters.search = ''
    filters.user_id = ''
    filters.action = ''
    filters.model_type = ''
    filters.date_debut = ''
    filters.date_fin = ''
    filters.sort = 'created_at'
    filters.direction = 'desc'
    filters.per_page = 10
    router.get('/administration/audit-logs', {}, { preserveState: false, replace: true })
}

function changePerPage(value) {
    filters.per_page = Number(value)
    applyFilters()
}

function toggleSort(column) {
    if (filters.sort === column) {
        filters.direction = filters.direction === 'asc' ? 'desc' : 'asc'
    } else {
        filters.sort = column
        filters.direction = 'asc'
    }
    applyFilters()
}

function quote(value) {
    return value ? `« ${value} »` : ''
}

function targetLabel(log) {
    if (log.cible_libelle) return quote(log.cible_libelle)

    const nv = log.nouvelles_valeurs || {}
    const av = log.anciennes_valeurs || {}

    const complet = [nv.prenom ?? av.prenom, nv.nom ?? av.nom].filter(Boolean).join(' ')
    if (complet) return quote(complet)
    if (nv.utilisateur) return quote(nv.utilisateur)
    if (nv.description_statut) return quote(nv.description_statut)
    if (nv.code_statut) return quote(nv.code_statut)
    if (nv.description) return quote(nv.description)

    return log.model_id ? `#${log.model_id}` : ''
}

function statutLabel(log) {
    const nv = log.nouvelles_valeurs || {}
    const valeur = nv.statut_libelle || nv.statut_description || nv.description_statut
        || nv.statut || nv.code_statut

    return valeur ? humanize(valeur) : null
}

function describeLog(log) {
    const auteur = log.user?.name || 'Le système'
    const cible = targetLabel(log)
    const module = moduleLabel(log.model_type).toLowerCase()
    const statut = statutLabel(log)
    const action = log.action || ''

    let phrase

    switch (action) {
        case 'changement_statut_membre':
            phrase = `${auteur} a modifié le statut du membre ${cible}`
            if (statut) phrase += ` en « ${statut} »`
            break
        case 'changement_statut_utilisateur':
            phrase = `${auteur} a modifié le statut de l'utilisateur ${cible}`
            if (statut) phrase += ` en « ${statut} »`
            break
        case 'creation_membre':
            phrase = `${auteur} a créé le membre ${cible}`
            break
        case 'modification_membre':
            phrase = `${auteur} a modifié la fiche du membre ${cible}`
            break
        case 'suppression_membre':
            phrase = `${auteur} a supprimé le membre ${cible}`
            break
        case 'import_membres': {
            const nombre = log.nouvelles_valeurs?.importes ?? 0
            phrase = `${auteur} a importé ${nombre} membre(s) depuis un fichier Excel`
            break
        }
        case 'connexion_utilisateur':
            phrase = `${auteur} s'est connecté à la plateforme`
            break
        case 'modification_permissions_role':
            phrase = `${auteur} a modifié les droits du rôle ${cible}`
            break
        case 'modification_charte_identite':
            phrase = `${auteur} a modifié l'identité et les coordonnées de l'association`
            break
        case 'modification_charte_logo':
            phrase = `${auteur} a mis à jour le logo de l'association`
            break
        case 'suppression_charte_logo':
            phrase = `${auteur} a supprimé le logo de l'association`
            break
        case 'modification_charte_document':
            phrase = `${auteur} a mis à jour la charte de l'association`
            break
        case 'modification_charte_organigramme':
            phrase = `${auteur} a mis à jour l'organigramme de l'association`
            break
        case 'modification_charte_informations':
            phrase = `${auteur} a mis à jour les informations administratives de l'association`
            break
        default:
            if (action.startsWith('changement_statut')) {
                phrase = `${auteur} a changé le statut de ${module} ${cible}`
            } else if (action.startsWith('creation') || action.startsWith('ajout')) {
                phrase = `${auteur} a créé ${module} ${cible}`
            } else if (action.startsWith('modification')) {
                phrase = `${auteur} a modifié ${module} ${cible}`
            } else if (action.startsWith('suppression')) {
                phrase = `${auteur} a supprimé ${module} ${cible}`
            } else if (action.startsWith('activation')) {
                phrase = `${auteur} a activé ${module} ${cible}`
            } else if (action.startsWith('desactivation')) {
                phrase = `${auteur} a désactivé ${module} ${cible}`
            } else if (action.startsWith('suspension')) {
                phrase = `${auteur} a suspendu ${module} ${cible}`
            } else if (action.startsWith('restauration')) {
                phrase = `${auteur} a restauré ${module} ${cible}`
            } else if (action.startsWith('paiement') || action.startsWith('depot') || action.startsWith('utilisation')) {
                phrase = `${auteur} a enregistré une opération de ${module} ${cible}`
            } else {
                phrase = `${auteur} a effectué « ${actionLabel(action)} » sur ${module} ${cible}`
            }
    }

    const quand = formatDateTimeFr(log.created_at)
    return `${phrase.trim()} le ${quand}.`
}
</script>
