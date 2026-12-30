<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-8">
            <!-- Header avec titre et bouton Nouvel Utilisateur -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 flex items-center gap-2.5">
                        <Users class="w-6 h-6 text-[#1B6B4A]" />
                        <span>Utilisateurs de l'Association</span>
                    </h1>
                    <p class="text-sm text-gray-500 mt-1">
                        Gestion des comptes utilisateurs, rôles attribués, statuts et permissions individuelles.
                    </p>
                </div>
                <button
                    v-if="canCreateUser"
                    type="button"
                    @click="showCreateModal = true"
                    class="px-4 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-xs shadow-md transition-all flex items-center gap-2 cursor-pointer"
                >
                    <UserPlus class="w-4 h-4" />
                    <span>Nouvel Utilisateur</span>
                </button>
            </div>

            <!-- SECTION 1 : Liste des utilisateurs avec filtres -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 space-y-4">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                    <h2 class="text-sm font-bold text-gray-800 flex items-center gap-2">
                        <Users class="w-4 h-4 text-[#1B6B4A]" />
                        <span>Liste des utilisateurs ({{ filteredUsers.length }})</span>
                    </h2>

                    <!-- Barre de recherche et filtres -->
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative">
                            <Search class="w-3.5 h-3.5 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Rechercher par nom ou email..."
                                class="pl-8 pr-3 py-1.5 border border-gray-200 rounded-xl text-xs bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] w-56"
                            />
                        </div>

                        <select
                            v-model="roleFilter"
                            class="px-3 py-1.5 border border-gray-200 rounded-xl text-xs bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] capitalize"
                        >
                            <option value="">Tous les rôles</option>
                            <option v-for="r in distinctRoleNames" :key="r" :value="r">{{ r }}</option>
                        </select>

                        <select
                            v-model="statutFilter"
                            class="px-3 py-1.5 border border-gray-200 rounded-xl text-xs bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option value="">Tous les statuts</option>
                            <option v-for="st in distinctStatutNames" :key="st" :value="st">{{ st }}</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="text-gray-400 border-b border-gray-100 uppercase text-[10px] font-bold">
                                <th class="pb-3 pr-3">Nom</th>
                                <th class="pb-3 pr-3">Email</th>
                                <th class="pb-3 pr-3">Rôle actuel</th>
                                <th class="pb-3 pr-3">Statut</th>
                                <th class="pb-3 pr-3">Date création</th>
                                <th class="pb-3 pr-3">Dernière connexion</th>
                                <th class="pb-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            <tr
                                v-for="u in filteredUsers"
                                :key="u.id"
                                class="hover:bg-gray-50/70 transition-colors"
                            >
                                <td class="py-3.5 pr-3 font-bold text-gray-900">{{ u.name }}</td>
                                <td class="py-3.5 pr-3 text-gray-600 font-mono">{{ u.email }}</td>
                                <td class="py-3.5 pr-3">
                                    <select
                                        v-if="isAdmin"
                                        :value="u.role_id"
                                        :disabled="u.id === currentUserId"
                                        @change="updateRole(u, $event)"
                                        :class="[
                                            'px-2.5 py-1.5 border border-gray-200 rounded-lg text-[11px] font-semibold focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] capitalize',
                                            u.id === currentUserId
                                                ? 'bg-gray-100 text-gray-500 cursor-not-allowed opacity-80'
                                                : 'bg-white cursor-pointer'
                                        ]"
                                        :title="u.id === currentUserId ? 'Vous ne pouvez pas modifier votre propre rôle' : 'Modifier le rôle directement'"
                                    >
                                        <option v-for="r in rolesList" :key="r.id" :value="r.id">
                                            {{ r.nom }} — {{ r.association_id === null ? 'Base' : 'Local' }}
                                        </option>
                                        <option v-if="u.role_id && !rolesList.some(r => r.id === u.role_id)" :value="u.role_id">{{ u.role }}</option>
                                    </select>
                                    <span v-else :class="['inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold capitalize', roleBadgeClass(u.role)]">
                                        <Shield class="w-3 h-3" />
                                        <span>{{ u.role }}</span>
                                    </span>
                                    <span
                                        v-if="u.role_actif === false"
                                        class="ml-1 inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-amber-100 text-amber-800 align-middle"
                                        title="Le rôle de cet utilisateur est suspendu"
                                    >
                                        Rôle suspendu
                                    </span>
                                </td>
                                <td class="py-3.5 pr-3">
                                    <span :class="[
                                        'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border',
                                        statutStyle(u.statut_code).badge
                                    ]">
                                        <span :class="['w-1.5 h-1.5 rounded-full', statutStyle(u.statut_code).dot]"></span>
                                        {{ u.statut_nom || statutLabel(u.statut_code) }}
                                    </span>
                                </td>
                                <td class="py-3.5 pr-3 text-gray-500">
                                    <span class="inline-flex items-center gap-1">
                                        <Calendar class="w-3 h-3 text-gray-400" />
                                        {{ u.created_at || '-' }}
                                    </span>
                                </td>
                                <td class="py-3.5 pr-3 text-gray-500">
                                    <span class="inline-flex items-center gap-1">
                                        <Clock class="w-3 h-3 text-gray-400" />
                                        {{ u.last_login_at || 'Jamais' }}
                                    </span>
                                </td>
                                <td class="py-3.5 text-right">
                                    <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                        <template v-if="isAdmin">
                                            <button
                                                type="button"
                                                :disabled="u.id === currentUserId"
                                                :title="u.id === currentUserId ? 'Vous ne pouvez pas modifier votre propre rôle' : 'Changer le rôle'"
                                                @click="u.id !== currentUserId && openRoleModal(u)"
                                                :class="[
                                                    'inline-flex items-center gap-1 text-[11px] font-bold px-2.5 py-1 rounded-lg transition-colors',
                                                    u.id === currentUserId
                                                        ? 'bg-gray-100 text-gray-400 cursor-not-allowed opacity-60'
                                                        : 'text-amber-700 bg-amber-50 hover:bg-amber-100 cursor-pointer'
                                                ]"
                                            >
                                                <ShieldCheck class="w-3.5 h-3.5" />
                                                <span>Rôle</span>
                                            </button>
                                            <Link
                                                :href="`/administration/utilisateurs/${u.id}/permissions`"
                                                class="inline-flex items-center gap-1 text-[11px] text-[#1B6B4A] font-bold px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 transition-colors"
                                            >
                                                <SlidersHorizontal class="w-3.5 h-3.5" />
                                                <span>Droits</span>
                                            </Link>
                                        </template>
                                        <!-- Select de statut rapide (permission de modification des utilisateurs) -->
                                        <select
                                            v-if="canManageUsers"
                                            :value="u.statut_id ?? ''"
                                            :disabled="u.id === currentUserId"
                                            @change="updateStatut(u, $event)"
                                            :class="[
                                                'px-2 py-1 rounded-lg border border-gray-200 text-[11px] font-semibold focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]',
                                                u.id === currentUserId
                                                    ? 'bg-gray-100 text-gray-500 cursor-not-allowed opacity-80'
                                                    : 'bg-white text-gray-700 cursor-pointer'
                                            ]"
                                            :title="u.id === currentUserId ? 'Vous ne pouvez pas modifier votre propre statut' : 'Changer le statut de cet utilisateur'"
                                        >
                                            <option v-if="!u.statut_id" value="" disabled>—</option>
                                            <option
                                                v-if="u.statut_id && !statutsQuickList.some(s => Number(s.id) === Number(u.statut_id))"
                                                :value="u.statut_id"
                                            >
                                                {{ u.statut_nom || statutLabel(u.statut_code) }}
                                            </option>
                                            <option v-for="s in statutsQuickList" :key="s.id" :value="s.id">
                                                {{ s.description_statut || s.code_statut }}
                                            </option>
                                        </select>
                                        <span v-if="!isAdmin && !canManageUsers" class="text-xs text-gray-400 font-medium">Standard</span>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="filteredUsers.length === 0">
                                <td colspan="7" class="py-8 text-center text-gray-400">
                                    Aucun utilisateur ne correspond aux critères de recherche.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Pagination
                    v-if="usersPagination && usersPagination.total > 0"
                    :links="usersPagination.links"
                    :from="usersPagination.from"
                    :to="usersPagination.to"
                    :total="usersPagination.total"
                    :per-page="usersPagination.per_page"
                    @update:per-page="changePerPage"
                />
            </div>

            <!-- SECTION 2 : Statuts Utilisateurs -->
            <div v-if="can('voir_statuts_utilisateurs')" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-5">
                    <h2 class="text-sm font-bold text-gray-800 flex items-center gap-2">
                        <CheckCircle2 class="w-4 h-4 text-[#1B6B4A]" />
                        <span>Statuts Utilisateurs</span>
                    </h2>

                    <button
                        v-if="can('creer_statut_user')"
                        type="button"
                        @click="openAjouterStatut"
                        class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-xl shadow-xs transition-colors cursor-pointer whitespace-nowrap"
                    >
                        <Plus class="w-3.5 h-3.5" />
                        <span>Ajouter un statut</span>
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-gray-700">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3.5">Code Statut</th>
                                <th class="p-3.5">Description</th>
                                <th class="p-3.5">Origine</th>
                                <th class="p-3.5 text-center">Statut</th>
                                <th class="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 font-medium">
                            <tr v-for="s in (statutsUsers || [])" :key="s.id" class="hover:bg-gray-50/50">
                                <td class="p-3.5 font-bold text-gray-900 capitalize">{{ s.code_statut }}</td>
                                <td class="p-3.5">{{ s.description_statut }}</td>
                                <td class="p-3.5">
                                    <div class="flex flex-col items-start gap-1">
                                        <span :class="[
                                            'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                            (!s.est_global ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-700')
                                        ]">
                                            {{ (s.est_global ? 'Base plateforme' : 'Personnalisé (association)') }}
                                        </span>
                                        <span v-if="s.est_global" class="text-[10px] text-gray-400">
                                            <span v-if="s.global_actif === false">Désactivé par la plateforme (indisponible)</span>
                                            <span v-else>Géré par la plateforme (activable/désactivable pour votre association)</span>
                                        </span>
                                        <span v-if="s.est_global && s.personnalise" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-violet-100 text-violet-800">Personnalisé pour cette association</span>
                                    </div>
                                </td>
                                <td class="p-3.5 text-center">
                                    <span :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        s.actif ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                    ]">
                                        {{ s.actif ? 'Actif' : 'Désactivé' }}
                                    </span>
                                </td>
                                <td class="p-3.5 text-right">
                                    <div v-if="can('modifier_statut_user')" class="inline-flex items-center gap-2">
                                        <button
                                            v-if="s.peut_modifier"
                                            type="button"
                                            @click="openModifierStatut(s)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200 hover:bg-gray-50 cursor-pointer"
                                        >
                                            Modifier
                                        </button>
                                        <button
                                            v-else-if="s.est_global && s.global_actif !== false && can('modifier_statut_user')"
                                            type="button"
                                            @click="openModifierStatut(s)"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-[#1B6B4A]/30 text-[#1B6B4A] hover:bg-emerald-50 cursor-pointer"
                                        >
                                            Personnaliser
                                        </button>
                                        <button
                                            type="button"
                                            @click="toggleStatutUser(s)"
                                            :disabled="s.global_actif === false"
                                            :class="s.global_actif === false ? 'opacity-50 cursor-not-allowed' : 'hover:bg-gray-50 cursor-pointer'"
                                            class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-200"
                                        >
                                            {{ s.actif ? 'Désactiver' : 'Activer' }}
                                        </button>
                                    </div>
                                    <span v-else class="text-[10px] text-gray-400">Action non autorisée</span>
                                </td>
                            </tr>
                            <tr v-if="!statutsUsers || statutsUsers.length === 0">
                                <td colspan="5" class="p-6 text-center text-gray-400">
                                    Aucun statut utilisateur créé. Utilisez le bouton « Ajouter un statut ».
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- MODAL ATTRIBUTION / MODIFICATION DE RÔLE -->
            <div
                v-if="showRoleModal && selectedUser"
                class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50 backdrop-blur-xs"
                @click.self="showRoleModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <div>
                            <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">
                                <ShieldCheck class="w-4 h-4 text-[#1B6B4A]" />
                                <span>Attribuer un rôle</span>
                            </h2>
                            <p class="text-xs text-gray-500 mt-0.5">{{ selectedUser.name }} ({{ selectedUser.email }})</p>
                        </div>
                        <button type="button" @click="showRoleModal = false" class="text-gray-400 hover:text-gray-600 cursor-pointer">
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <div class="p-3.5 rounded-xl bg-[#F8F9FA] border border-gray-200 flex items-center justify-between">
                        <span class="text-xs font-semibold text-gray-600">Rôle actuel :</span>
                        <span :class="['inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold capitalize', roleBadgeClass(selectedUser.role)]">
                            <Shield class="w-3.5 h-3.5" />
                            <span>{{ selectedUser.role }}</span>
                        </span>
                    </div>

                    <form @submit.prevent="submitRoleAssignment" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Nouveau rôle *</label>
                            <select
                                v-model="roleAssignForm.role_id"
                                required
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] capitalize"
                            >
                                <option v-for="r in rolesList" :key="r.id" :value="r.id">
                                    {{ r.nom }} — {{ r.association_id === null ? 'Base' : 'Local' }} {{ r.id === selectedUser.role_id ? '(Actuel)' : '' }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Statut du compte</label>
                            <select
                                v-model="roleAssignForm.statut_id"
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] capitalize"
                            >
                                <option :value="null">Actif (par défaut)</option>
                                <option v-for="s in statutsUsersActifs" :key="s.id" :value="s.id">
                                    {{ s.code_statut }} - {{ s.description_statut || s.code_statut }}
                                </option>
                            </select>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                            <button type="button" @click="showRoleModal = false" class="inline-flex items-center gap-1.5 px-4 py-2 border border-gray-300 hover:bg-gray-50 text-gray-700 text-xs font-semibold rounded-lg cursor-pointer">
                                <X class="w-3.5 h-3.5" />
                                <span>Annuler</span>
                            </button>
                            <button type="submit" :disabled="roleAssignForm.processing" class="inline-flex items-center gap-1.5 px-5 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-bold rounded-lg disabled:opacity-50 cursor-pointer">
                                <Save class="w-3.5 h-3.5" />
                                <span>Enregistrer</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Modal Création Utilisateur -->
            <div
                v-if="showCreateModal"
                class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50 backdrop-blur-xs"
                @click.self="showCreateModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <div>
                            <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">
                                <UserPlus class="w-4 h-4 text-[#1B6B4A]" />
                                <span>Créer un nouvel utilisateur</span>
                            </h2>
                            <p class="text-xs text-gray-500 mt-0.5">Attribuez un rôle et les identifiants de connexion.</p>
                        </div>
                        <button type="button" @click="showCreateModal = false" class="text-gray-400 hover:text-gray-600 p-1 cursor-pointer">
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <form @submit.prevent="submit" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Nom complet <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.name"
                                type="text"
                                required
                                placeholder="ex: Aya Konan"
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            />
                            <p v-if="form.errors.name" class="mt-1 text-xs text-red-600">{{ form.errors.name }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Email de connexion <span class="text-red-500 font-bold">*</span></label>
                            <input
                                v-model="form.email"
                                type="email"
                                required
                                placeholder="ex: aya.konan@mail.ci"
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            />
                            <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">{{ form.errors.email }}</p>
                        </div>

                        <p class="rounded-lg bg-emerald-50 border border-emerald-100 p-3 text-xs text-emerald-800">
                            Le mot de passe temporaire sécurisé sera envoyé par e-mail. L’utilisateur devra le changer à la première connexion.
                        </p>

                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Rôle initial <span class="text-red-500 font-bold">*</span></label>
                            <select
                                v-model="form.role_id"
                                required
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] capitalize"
                            >
                                <option v-for="r in rolesList" :key="r.id" :value="r.id">
                                    {{ r.nom }} — {{ r.association_id === null ? 'Base' : 'Local' }} - {{ r.description || 'Rôle standard' }}
                                </option>
                            </select>
                            <p v-if="form.errors.role_id" class="mt-1 text-xs text-red-600">{{ form.errors.role_id }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">Statut</label>
                            <select
                                v-model="form.statut_id"
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] capitalize"
                            >
                                <option :value="null">En attente (par défaut jusqu'à la 1re connexion)</option>
                                <option v-for="s in statutsUsersActifs" :key="s.id" :value="s.id">
                                    {{ s.code_statut }} - {{ s.description_statut || s.code_statut }}
                                </option>
                            </select>
                        </div>

                        <div v-if="permissionGroups.length > 0">
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="block text-xs font-semibold text-gray-800">
                                    Permissions individuelles (optionnel — {{ form.permission_ids.length }} sélectionnée(s))
                                </label>
                                <button
                                    type="button"
                                    @click="toggleAllPermissionGroups"
                                    class="text-[10px] font-bold text-[#1B6B4A] hover:underline cursor-pointer"
                                >
                                    {{ permissionGroupsExpanded ? 'Tout replier' : 'Tout déplier' }}
                                </button>
                            </div>
                            <div class="border border-gray-200 rounded-xl overflow-hidden max-h-56 overflow-y-auto">
                                <div
                                    v-for="group in permissionGroups"
                                    :key="group.key"
                                    class="border-b last:border-b-0 border-gray-100"
                                >
                                    <div class="px-3 py-2 bg-[#F5F5F0] flex items-center justify-between gap-2">
                                        <button
                                            type="button"
                                            @click="togglePermissionGroup(group.key)"
                                            class="flex items-center gap-1.5 text-xs font-bold text-gray-900 cursor-pointer text-left"
                                        >
                                            <ChevronDown :class="['w-3.5 h-3.5 text-gray-500 transition-transform', expandedPermissionGroups[group.key] !== false ? '' : '-rotate-90']" />
                                            <span>{{ group.label }}</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="togglePermissionGroupSelection(group)"
                                            class="text-[10px] font-bold text-[#1B6B4A] hover:underline cursor-pointer"
                                        >
                                            {{ isPermissionGroupFull(group) ? 'Retirer le groupe' : 'Sélectionner le groupe' }}
                                        </button>
                                    </div>
                                    <div v-show="expandedPermissionGroups[group.key] !== false" class="px-3 py-2 space-y-1.5 bg-white">
                                        <label
                                            v-for="p in group.items"
                                            :key="p.id"
                                            class="flex items-center gap-2 text-xs text-gray-700 cursor-pointer"
                                        >
                                            <input
                                                type="checkbox"
                                                :value="p.id"
                                                v-model="form.permission_ids"
                                                class="rounded border-gray-300 text-[#1B6B4A] focus:ring-[#1B6B4A] cursor-pointer"
                                            />
                                            <span>{{ p.description || p.nom }}</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <p v-if="form.errors.permission_ids" class="mt-1 text-xs text-red-600">{{ form.errors.permission_ids }}</p>
                        </div>

                        <div class="flex items-center gap-3 pt-3 border-t border-gray-100">
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="flex-1 inline-flex items-center justify-center gap-1.5 py-2.5 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-sm font-semibold rounded-lg shadow-sm transition-colors disabled:opacity-50 cursor-pointer"
                            >
                                <Save class="w-4 h-4" />
                                <span>{{ form.processing ? 'Création...' : 'Créer l\'utilisateur' }}</span>
                            </button>
                            <button
                                type="button"
                                @click="showCreateModal = false"
                                class="inline-flex items-center gap-1.5 px-4 py-2.5 border border-gray-300 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-lg transition-colors cursor-pointer"
                            >
                                <X class="w-4 h-4" />
                                <span>Annuler</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- MODAL STATUT UTILISATEUR (Ajouter / Modifier) -->
        <div
            v-if="showStatutModal"
            class="fixed inset-0 z-[60] bg-black/40 backdrop-blur-xs flex items-center justify-center p-4"
            @click.self="fermerStatutModal"
        >
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h2 class="text-base font-bold text-gray-900">
                        {{ statutEnEdition ? 'Modifier le statut' : 'Ajouter un statut' }}
                    </h2>
                    <button type="button" @click="fermerStatutModal" class="text-gray-400 hover:text-gray-600 cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="submitStatut" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Code du statut *</label>
                        <input
                            v-model="statutForm.code_statut"
                            type="text"
                            required
                            placeholder="Ex : en_conge"
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="statutForm.errors.code_statut" class="mt-1 text-xs text-red-600">{{ statutForm.errors.code_statut }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Description *</label>
                        <input
                            v-model="statutForm.description_statut"
                            type="text"
                            required
                            placeholder="Ex : En congé temporaire"
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="statutForm.errors.description_statut" class="mt-1 text-xs text-red-600">{{ statutForm.errors.description_statut }}</p>
                    </div>

                    <div class="flex items-center gap-3 pt-3 border-t border-gray-100">
                        <button
                            type="submit"
                            :disabled="statutForm.processing"
                            class="flex-1 py-2.5 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-sm font-semibold rounded-lg shadow-sm transition-colors disabled:opacity-50 cursor-pointer"
                        >
                            {{ statutEnEdition ? 'Enregistrer' : 'Ajouter' }}
                        </button>
                        <button
                            type="button"
                            @click="fermerStatutModal"
                            class="px-4 py-2.5 border border-gray-300 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-lg transition-colors cursor-pointer"
                        >
                            Annuler
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Link, router, useForm, usePage } from '@inertiajs/vue3'
import {
    Users, UserPlus, Search, Shield, ShieldCheck, SlidersHorizontal,
    Calendar, Clock, CheckCircle2, Plus, Save, X, Eye, EyeOff, ChevronDown
} from 'lucide-vue-next'
import AppLayout from '@/Layouts/AppLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import { statutStyle, statutLabel } from '@/utils/statut'
import { groupPermissionsList } from '@/utils/permissions'
import { askConfirm, hasSuccessfulResponse } from '@/utils/confirm'

const page = usePage()

const props = defineProps({
    users: [Array, Object],
    roles: Array,
    statutsUsers: Array,
    statutsUsersActifs: {
        type: Array,
        default: () => [],
    },
    membres: Array,
    permissions: {
        type: Array,
        default: () => [],
    },
})

const usersPagination = computed(() => Array.isArray(props.users) ? null : props.users)
const usersList = computed(() => Array.isArray(props.users) ? props.users : (props.users?.data || []))

const showCreateModal = ref(false)
const showRoleModal = ref(false)
const selectedUser = ref(null)
const showStatutModal = ref(false)
const statutEnEdition = ref(null)
const expandedPermissionGroups = ref({})
const permissionGroupsExpanded = ref(false)

const can = (permission) => {
    const user = page.props.auth?.user
    if (!user) return false
    if (user.is_super_admin) return true
    return !!user.permissions?.[permission]
}

const permissionGroups = computed(() => groupPermissionsList(props.permissions || []))

const searchQuery = ref('')
const roleFilter = ref('')
const statutFilter = ref('')

const canCreateUser = computed(() => can('creer_utilisateur'))

const currentUserId = computed(() => page.props.auth?.user?.id ?? null)

const isAdmin = computed(() => can('gerer_roles'))

const canManageUsers = computed(() => can('modifier_utilisateur') || can('gerer_roles'))

const statutsQuickList = computed(() => {
    return props.statutsUsersActifs && props.statutsUsersActifs.length > 0
        ? props.statutsUsersActifs
        : (props.statutsUsers || []).filter(s => s.actif)
})

const rolesList = computed(() => {
    if (props.roles && props.roles.length > 0) return props.roles
    return [
        { id: 1, nom: 'gestionnaire' },
        { id: 2, nom: 'tresorier' },
    ]
})

const distinctRoleNames = computed(() => {
    return [...new Set(usersList.value.map(u => u.role).filter(Boolean))]
})

const distinctStatutNames = computed(() => {
    return [...new Set(usersList.value.map(u => u.statut_nom || 'Actif'))]
})

const filteredUsers = computed(() => {
    const q = searchQuery.value.trim().toLowerCase()
    return usersList.value.filter(u => {
        const matchesSearch = !q ||
            (u.name || '').toLowerCase().includes(q) ||
            (u.email || '').toLowerCase().includes(q)
        const matchesRole = !roleFilter.value || (u.role || '').toLowerCase() === roleFilter.value.toLowerCase()
        const matchesStatut = !statutFilter.value || (u.statut_nom || 'Actif') === statutFilter.value
        return matchesSearch && matchesRole && matchesStatut
    })
})

function changePerPage(value) {
    router.get('/utilisateurs', { per_page: Number(value) || 10 }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

function roleBadgeClass(role) {
    const r = (role || '').toLowerCase()
    if (r === 'administrateur') return 'bg-purple-100 text-purple-700'
    if (r === 'gestionnaire') return 'bg-[#155A3E] text-white'
    if (r === 'tresorier' || r === 'trésorier') return 'bg-amber-100 text-amber-800'
    if (r === 'secretaire' || r === 'secrétaire') return 'bg-cyan-100 text-cyan-800'
    return 'bg-blue-100 text-blue-700'
}

const form = useForm({
    name: '',
    email: '',
    role_id: rolesList.value.length > 0 ? rolesList.value[0].id : null,
    statut_id: null,
    permission_ids: [],
})

function togglePermissionGroup(key) {
    expandedPermissionGroups.value[key] = expandedPermissionGroups.value[key] === false
}

function toggleAllPermissionGroups() {
    permissionGroupsExpanded.value = !permissionGroupsExpanded.value
    const next = {}
    for (const group of permissionGroups.value) {
        next[group.key] = permissionGroupsExpanded.value
    }
    expandedPermissionGroups.value = next
}

function isPermissionGroupFull(group) {
    const selected = new Set(form.permission_ids.map(Number))
    return group.items.length > 0 && group.items.every((p) => selected.has(Number(p.id)))
}

function togglePermissionGroupSelection(group) {
    const groupIds = group.items.map((p) => Number(p.id))
    const selected = new Set(form.permission_ids.map(Number))
    if (isPermissionGroupFull(group)) {
        form.permission_ids = Array.from(selected).filter((id) => !groupIds.includes(id))
    } else {
        for (const id of groupIds) {
            selected.add(id)
        }
        form.permission_ids = Array.from(selected)
    }
}

const roleAssignForm = useForm({
    role_id: null,
    statut_id: null,
})

const statutForm = useForm({
    code_statut: '',
    description_statut: '',
})

/**
 * Changement de rôle directement depuis la liste déroulante.
 */
function updateRole(u, event) {
    if (u.id === currentUserId.value) return
    const roleId = Number(event.target.value)
    if (!roleId || roleId === u.role_id) return
    const role = rolesList.value.find((r) => Number(r.id) === roleId)

    askConfirm({
        title: 'Modifier le rôle de cet utilisateur ?',
        message: `Le rôle de ${u.name} passera de « ${u.role} » à « ${role?.nom || roleId} ».`,
        confirmText: 'Modifier',
        onCancel: () => {
            event.target.value = u.role_id
        },
        action: () => {
            router.post(`/utilisateurs/${u.id}/role`, {
                role_id: roleId,
                statut_id: u.statut_id ?? null,
            }, {
                preserveScroll: true,
                onError: () => {
                    event.target.value = u.role_id
                },
            })
        },
    })
}

/**
 * Changement rapide de statut depuis la liste déroulante.
 */
function updateStatut(u, event) {
    if (u.id === currentUserId.value) return
    const statutId = Number(event.target.value)
    if (!statutId || statutId === u.statut_id) return
    const statut = statutsQuickList.value.find((s) => Number(s.id) === statutId)

    askConfirm({
        title: 'Modifier le statut de cet utilisateur ?',
        message: `Le statut de ${u.name} sera changé en « ${statut?.description_statut || statut?.code_statut || statutId} ».`,
        confirmText: 'Modifier',
        onCancel: () => {
            event.target.value = u.statut_id ?? ''
        },
        action: () => {
            router.post(`/utilisateurs/${u.id}/statut`, { statut_id: statutId }, {
                preserveScroll: true,
                onError: () => {
                    event.target.value = u.statut_id ?? ''
                },
            })
        },
    })
}

function openRoleModal(u) {
    selectedUser.value = u
    roleAssignForm.role_id = u.role_id || (rolesList.value.find(r => r.nom === u.role)?.id ?? rolesList.value[0]?.id ?? null)
    roleAssignForm.statut_id = u.statut_id ?? null
    showRoleModal.value = true
}

function submitRoleAssignment() {
    if (!selectedUser.value) return
    const role = rolesList.value.find((r) => Number(r.id) === Number(roleAssignForm.role_id))
    askConfirm({
        title: 'Enregistrer l’attribution du rôle ?',
        message: `Le rôle de ${selectedUser.value.name} sera modifié${role ? ` en « ${role.nom} »` : ''}.`,
        confirmText: 'Enregistrer',
        action: () => {
            roleAssignForm.post(`/utilisateurs/${selectedUser.value.id}/role`, {
                preserveScroll: true,
                onSuccess: (page) => {
                    if (hasSuccessfulResponse(page)) {
                        showRoleModal.value = false
                        selectedUser.value = null
                    }
                },
            })
        },
    })
}

function submit() {
    form.post('/utilisateurs', {
        onSuccess: (page) => {
            if (hasSuccessfulResponse(page)) {
                form.reset()
                showCreateModal.value = false
            }
        },
    })
}

function openAjouterStatut() {
    statutEnEdition.value = null
    statutForm.reset()
    statutForm.clearErrors()
    showStatutModal.value = true
}

function openModifierStatut(statut) {
    statutEnEdition.value = statut
    statutForm.clearErrors()
    statutForm.code_statut = statut.code_statut
    statutForm.description_statut = statut.description_statut
    showStatutModal.value = true
}

function fermerStatutModal() {
    showStatutModal.value = false
    statutEnEdition.value = null
    statutForm.reset()
    statutForm.clearErrors()
}

function submitStatut() {
    const url = statutEnEdition.value
        ? `/administration/statuts-utilisateurs/${statutEnEdition.value.id}`
        : '/administration/statuts-utilisateurs'
    const runSubmit = () => {
        statutForm.post(url, {
            preserveScroll: true,
            onSuccess: (page) => {
                if (hasSuccessfulResponse(page)) {
                    fermerStatutModal()
                }
            },
        })
    }

    if (!statutEnEdition.value) {
        runSubmit()
        return
    }

    askConfirm({
        title: 'Enregistrer ce statut ?',
        message: `Le statut « ${statutForm.code_statut} » sera mis à jour pour votre association.`,
        confirmText: 'Enregistrer',
        cancelText: 'Annuler',
        action: runSubmit,
    })
}

function toggleStatutUser(s) {
    askConfirm({
        title: s.actif ? 'Désactiver ce statut ?' : 'Activer ce statut ?',
        message: `Voulez-vous vraiment ${s.actif ? 'désactiver' : 'activer'} le statut « ${s.description_statut || s.code_statut} » ?`,
        confirmText: s.actif ? 'Désactiver' : 'Activer',
        isDanger: !!s.actif,
        action: () => router.post(`/administration/statuts-utilisateurs/${s.id}/toggle`, {}, { preserveScroll: true }),
    })
}
</script>
