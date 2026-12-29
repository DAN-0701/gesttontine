<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <fieldset :disabled="readOnly" class="space-y-6 min-w-0 border-0 p-0 m-0">
            <!-- Header -->
            <div>
                <Link href="/cycles" class="text-sm font-semibold text-[#1B6B4A] hover:underline inline-flex items-center gap-1 mb-2">
                    &larr; Retour aux cycles
                </Link>
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-bold text-gray-900">
                        {{ readOnly ? 'Paramètres du cycle' : (isRelance ? 'Relancer le cycle' : (isEditing ? (form.libelle || 'Modifier le cycle') : 'Nouveau cycle')) }}
                    </h1>
                    <span class="inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700">
                        {{ readOnly ? 'Consultation' : (isRelance ? 'Relance (Brouillon)' : 'Brouillon') }}
                    </span>
                </div>
                <p class="text-sm text-gray-500 mt-1">
                    {{ readOnly
                        ? 'Consultation seule : les informations ayant servi à créer le cycle sont affichées et ne peuvent pas être modifiées.'
                        : "Définissez les paramètres du cycle, puis ajoutez les membres. Tout reste modifiable tant que le cycle n'est pas démarré."
                    }}
                </p>
            </div>

            <!-- Paramètres du cycle -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 space-y-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-base font-bold text-gray-900">Paramètres du cycle</h2>
                    <div class="flex items-center gap-2">
                        <label class="text-xs font-semibold text-gray-700">Devise du cycle :</label>
                        <select
                            v-model="form.devise_id"
                            :disabled="cautionVerrouillee"
                            class="px-2.5 py-1.5 text-xs font-semibold rounded-lg border border-emerald-200 bg-emerald-50 text-[#1B6B4A] focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] disabled:opacity-60 disabled:cursor-not-allowed"
                        >
                            <option v-for="d in devisesDisponibles" :key="d.id" :value="d.id">
                                {{ d.code }} ({{ d.symbole }}) — {{ d.nom }}
                            </option>
                        </select>
                    </div>
                </div>

                <p v-if="cautionVerrouillee" class="text-[11px] text-amber-700">
                    La devise et le montant de caution ne peuvent plus être modifiés : un membre a déjà déposé une caution sur ce cycle.
                </p>

                <div v-if="deviseCourante && !deviseCourante.supporte_cinetpay" class="bg-sky-50 border border-sky-200 rounded-xl p-3 text-xs text-sky-900">
                    <p class="font-bold">Paiement en ligne indisponible pour cette devise.</p>
                    <p class="mt-1">
                        Les paiements en ligne (CinetPay) ne sont pas disponibles pour {{ deviseCourante.code }}.
                        Les paiements manuels et en espèces restent possibles.
                    </p>
                </div>

                <div v-if="deviseChangee" class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-900">
                    <p class="font-bold">La devise du cycle précédent n'est plus active.</p>
                    <p class="mt-1">
                        Les montants ont été vidés : ressaisissez-les dans la devise
                        {{ currencyLabel }}.
                        Les frais de gestion restent exprimés en FCFA.
                    </p>
                </div>

                <!-- Ligne 1 -->
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Nom du cycle <span class="text-red-500 font-bold">*</span></label>
                        <input
                            v-model="form.libelle"
                            type="text"
                            placeholder="ex: Tontine Famille 2026"
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="form.errors.libelle" class="text-xs text-red-600 mt-1">{{ form.errors.libelle }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Cotisation ({{ currencyLabel }}) <span class="text-red-500 font-bold">*</span></label>
                        <input
                            v-model.number="form.montant_cotisation"
                            type="number"
                            placeholder="ex: 20000"
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <p v-if="form.errors.montant_cotisation" class="text-xs text-red-600 mt-1">{{ form.errors.montant_cotisation }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Périodicité <span class="text-red-500 font-bold">*</span></label>
                        <select
                            v-model="form.periodicite"
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option v-for="p in periodicitesDisponibles" :key="p.id" :value="p.code_periodicite">
                                {{ p.description || p.code_periodicite }}
                            </option>
                            <template v-if="periodicitesDisponibles.length === 0">
                                <option value="mensuelle">Mensuelle</option>
                                <option value="trimestrielle">Trimestrielle</option>
                                <option value="semestrielle">Semestrielle</option>
                                <option value="annuelle">Annuelle</option>
                            </template>
                        </select>
                        <p v-if="form.errors.periodicite_id" class="text-xs text-red-600 mt-1">{{ form.errors.periodicite_id }}</p>
                        <p class="text-[10px] text-gray-400 mt-1">Périodicités définies dans votre paramétrage.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Date de début <span class="text-red-500 font-bold">*</span></label>
                        <div class="relative">
                            <input
                                :value="dateDebutDisplay"
                                type="text"
                                inputmode="numeric"
                                maxlength="10"
                                placeholder="jj/mm/aaaa"
                                @input="onDateDebutInput($event.target.value)"
                                @blur="normalizeDateDebut()"
                                class="w-full px-3.5 py-2.5 pr-10 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            />
                            <button type="button" @click="openDateDebutPicker" class="absolute inset-y-0 right-0 px-3 text-gray-400 hover:text-[#1B6B4A]" title="Choisir une date">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            </button>
                            <input ref="dateDebutPicker" v-model="form.date_debut" type="date" class="sr-only" tabindex="-1" aria-hidden="true" />
                        </div>
                        <p class="text-[10px] text-gray-400 mt-1">Format : jj/mm/aaaa</p>
                        <p v-if="form.errors.date_debut" class="text-xs text-red-600 mt-1">{{ form.errors.date_debut }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Date de fin (calculée auto)</label>
                        <input
                            :value="autoDateFinPreview"
                            type="text"
                            readonly
                            placeholder="Calculée automatiquement"
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-200 bg-gray-50 text-sm text-gray-700 font-semibold cursor-not-allowed"
                        />
                        <p class="text-[10px] text-gray-400 mt-1">Périodicité + Tolérance × {{ cycleMembers.length || 1 }} tour(s)</p>
                    </div>
                </div>

                <!-- Ligne 2 -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 pt-2">
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Caution obligatoire ({{ currencyLabel }})</label>
                        <select
                            v-if="availableCautionModels.length > 0 && !cautionVerrouillee"
                            v-model="selectedCautionModele"
                            @change="applyCautionModele"
                            class="w-full mb-2 px-3 py-2 rounded-lg border border-gray-300 bg-white text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option :value="null">— Choisir un modèle de caution —</option>
                            <option v-for="mc in availableCautionModels" :key="mc.id" :value="mc.id">
                                {{ mc.nom }} — {{ formatMoney(mc.montant) }} {{ currencyLabel }}
                            </option>
                        </select>
                        <input
                            v-model.number="form.montant_caution"
                            type="number"
                            min="0"
                            placeholder="ex: 50000"
                            :disabled="cautionVerrouillee"
                            :class="[
                                'w-full px-3.5 py-2.5 rounded-lg border text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]',
                                cautionVerrouillee
                                    ? 'border-gray-200 bg-gray-50 text-gray-500 cursor-not-allowed'
                                    : 'border-gray-300 bg-white text-gray-900'
                            ]"
                        />
                        <p v-if="cautionVerrouillee" class="text-[10px] text-amber-700 font-semibold mt-1">
                            Montant verrouillé : un membre a déjà déposé une caution sur ce cycle.
                        </p>
                        <p v-if="form.errors.montant_caution" class="text-xs text-red-600 mt-1">{{ form.errors.montant_caution }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Tolérance (jours)</label>
                        <input
                            v-model.number="form.delai_tolerance_jours"
                            type="number"
                            placeholder="ex: 2"
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Pénalité par retard ({{ currencyLabel }})</label>
                        <input
                            v-model.number="form.montant_penalite"
                            type="number"
                            placeholder="ex: 1000"
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-800 mb-1.5">Frais de gestion (FCFA)</label>
                        <input
                            :value="effectiveFraisGestion"
                            type="number"
                            readonly
                            disabled
                            class="w-full px-3.5 py-2.5 rounded-lg border border-gray-200 bg-gray-50 text-sm text-gray-700 font-bold cursor-not-allowed"
                        />
                        <p class="text-[10px] text-[#1B6B4A] font-semibold mt-1">
                            Frais de gestion : {{ formatMoney(effectiveFraisGestion) }} FCFA — toujours en FCFA, définis par votre abonnement{{ abonnementActifNom ? ` (${abonnementActifNom})` : '' }}.
                        </p>
                    </div>
                </div>

                <!-- Statuts autorisés pour le cycle -->
                <div class="pt-4 border-t border-gray-100 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800">Statuts autorisés pour ce cycle <span class="text-red-500 font-bold">*</span></label>
                            <p class="text-[10px] text-gray-400 mt-0.5">Seuls les membres dont le statut est coché peuvent participer à ce cycle.</p>
                        </div>
                        <span class="text-xs font-semibold text-gray-500">{{ selectedStatuts.length }} statut(s) sélectionné(s)</span>
                    </div>

                    <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                        <label
                            v-for="s in statutsUtilisables"
                            :key="s.id"
                            :class="[
                                'flex items-center gap-2 px-3 py-2 rounded-lg border text-xs font-semibold cursor-pointer transition-colors',
                                selectedStatuts.includes(Number(s.id))
                                    ? 'border-[#1B6B4A] bg-emerald-50 text-[#1B6B4A]'
                                    : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'
                            ]"
                        >
                            <input
                                type="checkbox"
                                :value="Number(s.id)"
                                v-model="form.statuts_autorises"
                                class="rounded border-gray-300 text-[#1B6B4A] focus:ring-[#1B6B4A]"
                            />
                            <span>{{ s.description_statut || s.code_statut }}</span>
                        </label>
                    </div>

                    <p v-if="form.errors.statuts_autorises" class="text-xs text-red-600">{{ form.errors.statuts_autorises }}</p>
                    <p v-if="selectedStatuts.length === 0" class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                        Sélectionnez au moins un statut : sans statut autorisé, aucun membre ne peut être ajouté.
                    </p>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
                <!-- Colonne gauche: Membres disponibles -->
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-bold text-gray-900">Membres disponibles</h3>
                        <span class="text-xs text-gray-500 font-medium">{{ filteredAvailableMembers.length }} disponible(s)</span>
                    </div>

                    <!-- Recherche membre + Filtre catégorie -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <input
                            v-model="memberSearch"
                            type="text"
                            placeholder="Rechercher par nom ou numéro..."
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        />
                        <select
                            v-model="memberCategorieFilter"
                            class="w-full px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                        >
                            <option value="toutes">Toutes les catégories</option>
                            <option value="sans">Sans catégorie</option>
                            <option v-for="cat in categoriesDisponibles" :key="cat.id" :value="String(cat.id)">
                                {{ cat.nom }}
                            </option>
                        </select>
                    </div>

                    <!-- Tout sélectionner & bouton ajouter -->
                    <div class="flex items-center justify-between pt-1">
                        <div class="flex items-center gap-2">
                            <input
                                id="selectAll"
                                type="checkbox"
                                v-model="isAllSelected"
                                @change="toggleSelectAll"
                                class="rounded border-gray-300 text-[#1B6B4A] focus:ring-[#1B6B4A]"
                            />
                            <label for="selectAll" class="text-xs font-semibold text-gray-700">Tout sélectionner</label>
                        </div>
                        <button
                            type="button"
                            @click="addSelectedMembers"
                            :disabled="selectedAvailableIds.length === 0"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-semibold rounded-lg disabled:opacity-40 transition-colors cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>Ajouter ({{ selectedAvailableIds.length }})</span>
                        </button>
                    </div>

                    <!-- Liste scrollable des membres réels en base -->
                    <div class="space-y-2 max-h-72 overflow-y-auto pr-1">
                        <div
                            v-for="m in filteredAvailableMembers"
                            :key="m.id"
                            class="flex items-center justify-between p-3 rounded-xl border border-gray-200 hover:border-gray-300 bg-white transition-colors"
                        >
                            <div class="flex items-center gap-3">
                                <input
                                    type="checkbox"
                                    :value="m.id"
                                    v-model="selectedAvailableIds"
                                    class="rounded border-gray-300 text-[#1B6B4A] focus:ring-[#1B6B4A]"
                                />
                                <div>
                                    <p class="text-sm font-semibold text-gray-900">
                                        {{ m.nom }}
                                    </p>
                                    <p class="text-xs text-gray-400">
                                        {{ m.telephone }}
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-gray-100 text-[10px] font-semibold text-gray-600">
                                            {{ m.statut_nom || m.statut_code }}
                                        </span>
                                        <span v-if="m.categorie_nom" class="ml-1 px-1.5 py-0.5 rounded bg-indigo-50 text-[10px] font-semibold text-indigo-700">
                                            {{ m.categorie_nom }}
                                        </span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div v-if="filteredAvailableMembers.length === 0" class="py-6 text-center text-gray-400 text-xs">
                            Aucun membre disponible à ajouter.
                        </div>
                    </div>

                    <div class="pt-2 border-t border-gray-100 flex items-center justify-between">
                        <p class="text-xs text-gray-400">
                            Seuls les membres dont le statut est autorisé sont listés.
                        </p>
                        <!-- Bouton Modal Création Membre en direct (Demande 9: sans quitter ni reset le cycle) -->
                        <button
                            v-if="canCreateMember"
                            type="button"
                            @click="showCreateMemberModal = true"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#1B6B4A] hover:underline cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                            </svg>
                            <span>Créer un membre ici</span>
                        </button>
                    </div>
                </div>

                <!-- Colonne droite: Membres inclus dans le cycle -->
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-bold text-gray-900">Membres du cycle</h3>
                        <span class="text-xs text-gray-500 font-medium">{{ cycleMembers.length }} membre(s)</span>
                    </div>

                    <p class="text-xs text-gray-500 leading-relaxed">
                        Le rang 1 reçoit au tour 1. Les rangs se renumérotent seuls : deux membres ne peuvent pas avoir le même rang.
                    </p>

                    <!-- Alerte membres au statut non autorisé -->
                    <div v-if="membresIncompatibles.length" class="bg-amber-50 border border-amber-200 rounded-xl p-3 space-y-2">
                        <p class="text-xs font-semibold text-amber-800">
                            {{ membresIncompatibles.length }} membre(s) du cycle ont un statut désormais interdit :
                            {{ membresIncompatibles.map(m => m.nom).join(', ') }}.
                        </p>
                        <button
                            type="button"
                            @click="retirerMembresIncompatibles"
                            class="text-xs font-bold text-amber-800 underline hover:text-amber-900 cursor-pointer"
                        >
                            Les retirer du cycle
                        </button>
                    </div>

                    <!-- Liste ordonnée des membres du cycle -->
                    <div class="space-y-3">
                        <div
                            v-for="(cm, index) in cycleMembers"
                            :key="cm.id"
                            class="flex items-center justify-between p-3 rounded-xl border border-gray-200 bg-white shadow-2xs"
                        >
                            <div class="flex items-center gap-3">
                                <span class="w-6 h-6 rounded-full bg-[#1B6B4A] text-white flex items-center justify-center text-xs font-bold">
                                    {{ index + 1 }}
                                </span>
                                <span class="text-sm font-semibold text-gray-900">{{ cm.nom }}</span>
                                <span v-if="cm.statut_nom || cm.statut_code" class="px-1.5 py-0.5 rounded bg-gray-100 text-[10px] font-semibold text-gray-600">
                                    {{ cm.statut_nom || cm.statut_code }}
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="moveUp(index)"
                                    :disabled="index === 0"
                                    class="p-1 text-gray-500 hover:text-gray-900 hover:bg-gray-100 rounded disabled:opacity-20 cursor-pointer"
                                    title="Monter le rang"
                                >
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
                                    </svg>
                                </button>
                                <button
                                    type="button"
                                    @click="moveDown(index)"
                                    :disabled="index === cycleMembers.length - 1"
                                    class="p-1 text-gray-500 hover:text-gray-900 hover:bg-gray-100 rounded disabled:opacity-20 cursor-pointer"
                                    title="Descendre le rang"
                                >
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>
                                <!-- Retirer du cycle avec modal card (Demande 4) -->
                                <button
                                    type="button"
                                    @click="askRemoveMember(cm, index)"
                                    class="p-1 text-red-500 hover:text-red-700 hover:bg-red-50 rounded ml-1 cursor-pointer"
                                    title="Retirer du cycle"
                                >
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div v-if="cycleMembers.length === 0" class="py-10 text-center text-gray-400 text-xs border border-dashed border-gray-200 rounded-xl">
                            Aucun membre dans le cycle pour l'instant. Cochez des membres à gauche et cliquez sur « Ajouter ».
                        </div>
                    </div>

                    <!-- Encart vert résumé -->
                    <div v-if="cycleMembers.length > 0" class="bg-[#1B6B4A] text-white p-4 rounded-xl space-y-1 mt-4">
                        <p class="text-xs font-semibold uppercase tracking-wider text-emerald-100">Cagnotte par tour</p>
                        <p class="text-xl font-bold">
                            {{ formatMoney(totalCagnotte) }} {{ currencyLabel }}
                        </p>
                        <p class="text-xs text-emerald-100">
                            {{ cycleMembers.length }} cotisations de {{ formatMoney(form.montant_cotisation || 0) }} {{ currencyLabel }}
                            <template v-if="isFcfa && form.frais_gestion > 0">
                                · moins {{ formatMoney(form.frais_gestion) }} FCFA de frais
                            </template>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Footer Buttons -->
            <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-200">
                <Link
                    href="/cycles"
                    class="px-5 py-2.5 border border-gray-300 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-lg transition-colors"
                >
                    {{ readOnly ? 'Retour aux cycles' : 'Annuler' }}
                </Link>
                <button
                    v-if="!readOnly"
                    type="button"
                    @click="submit"
                    :disabled="form.processing || cycleMembers.length === 0 || selectedStatuts.length === 0 || membresIncompatibles.length > 0"
                    class="inline-flex items-center gap-2 px-6 py-2.5 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-sm font-semibold rounded-lg shadow-sm transition-colors disabled:opacity-50 cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span>{{ isEditing ? 'Enregistrer les modifications' : 'Enregistrer le cycle' }}</span>
                </button>
            </div>

            <!-- Modal Création Membre en direct (Demande 9) -->
            <div
                v-if="canCreateMember && showCreateMemberModal"
                class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4 backdrop-blur-xs animate-in fade-in duration-150"
                @click.self="showCreateMemberModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <h3 class="text-base font-bold text-gray-900">Créer un nouveau membre</h3>
                        <button
                            @click="showCreateMemberModal = false"
                            class="text-gray-400 hover:text-gray-600 font-bold p-1 text-sm cursor-pointer"
                        >
                            &times;
                        </button>
                    </div>

                    <form @submit.prevent="submitCreateMember" class="space-y-3 max-h-[70vh] overflow-y-auto pr-1">
                        <p v-if="newMemberError" class="text-xs text-red-600 bg-red-50 border border-red-100 rounded-lg px-3 py-2">{{ newMemberError }}</p>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-800 mb-1">Nom <span class="text-red-500">*</span></label>
                                <input v-model="newMemberForm.nom" type="text" required placeholder="ex: Kouassi" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:ring-2 focus:ring-[#1B6B4A]" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-800 mb-1">Prénom <span class="text-red-500">*</span></label>
                                <input v-model="newMemberForm.prenom" type="text" required placeholder="ex: Jean" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:ring-2 focus:ring-[#1B6B4A]" />
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <CountrySelect
                                v-model="newMemberForm.pays_residence"
                                label="Pays de résidence"
                                input-id="new_member_pays_residence"
                                hint="Indicatif proposé par défaut, modifiable dans le champ téléphone."
                            />
                            <div>
                                <label class="block text-xs font-semibold text-gray-800 mb-1">Email (login portail) <span class="text-red-500">*</span></label>
                                <input v-model="newMemberForm.email" type="email" required placeholder="ex: nom@mail.com" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:ring-2 focus:ring-[#1B6B4A]" />
                            </div>
                        </div>
                        <InternationalPhoneInput
                            v-model="newMemberForm.telephone"
                            :default-country="newMemberForm.pays_residence"
                            label="Téléphone"
                            input-id="new_member_telephone"
                            name="telephone"
                            required
                            hint="Format international (ex: +2250700123456, +33612345678)."
                        />
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Adresse <span class="text-red-500">*</span></label>
                            <input v-model="newMemberForm.adresse" type="text" required placeholder="Lieu d'habitation" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:ring-2 focus:ring-[#1B6B4A]" />
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-800 mb-1">Type de pièce d'identité</label>
                                <select v-model="newMemberForm.type_piece_identite" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 bg-white focus:ring-2 focus:ring-[#1B6B4A]">
                                    <option v-for="piece in typesPiecesList" :key="piece.code_piece" :value="piece.code_piece">{{ piece.nom_piece || piece.code_piece }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-800 mb-1">Numéro de pièce</label>
                                <input v-model="newMemberForm.numero_piece_identite" type="text" placeholder="ex: CI00293849" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:ring-2 focus:ring-[#1B6B4A]" />
                            </div>
                        </div>
                        <IdentityDocumentUpload
                            :type-piece="newMemberForm.type_piece_identite"
                            v-model:recto="newMemberForm.recto"
                            v-model:verso="newMemberForm.verso"
                            required
                        />
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-800 mb-1">Date d'adhésion <span class="text-red-500">*</span></label>
                                <input v-model="newMemberForm.date_adhesion" type="date" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:ring-2 focus:ring-[#1B6B4A]" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-800 mb-1">Statut <span class="text-red-500">*</span></label>
                                <select v-model="newMemberForm.statut_id" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 bg-white focus:ring-2 focus:ring-[#1B6B4A]">
                                    <option v-for="st in props.statutsDisponibles" :key="st.id" :value="st.id">{{ st.code_statut }} - {{ st.description_statut || st.code_statut }}</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Catégorie de membre <span class="text-gray-400 font-normal">(optionnel)</span></label>
                            <select v-model="newMemberForm.categorie_membre_id" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 bg-white focus:ring-2 focus:ring-[#1B6B4A]">
                                <option :value="null">Aucune catégorie</option>
                                <option v-for="cat in props.categoriesDisponibles" :key="cat.id" :value="cat.id">
                                    {{ cat.nom }}{{ cat.description ? ` — ${cat.description}` : '' }}
                                </option>
                            </select>
                        </div>
                        <p class="rounded-lg bg-emerald-50 border border-emerald-100 p-3 text-xs text-emerald-800">
                            Le mot de passe temporaire sécurisé sera envoyé par e-mail au membre.
                        </p>

                        <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                            <button type="button" @click="showCreateMemberModal = false" class="px-4 py-2 text-xs font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg cursor-pointer">Annuler</button>
                            <button type="submit" :disabled="newMemberLoading" class="px-4 py-2 text-xs font-semibold text-white bg-[#1B6B4A] hover:bg-[#155A3E] rounded-lg disabled:opacity-50 flex items-center gap-1.5 cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                                <span>{{ newMemberLoading ? 'Enregistrement...' : 'Enregistrer le membre' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Confirmation Modal Card (Demande 4) -->
            <ConfirmModal
                :show="confirmData.show"
                :title="confirmData.title"
                :message="confirmData.message"
                :confirmText="confirmData.confirmText"
                :isDanger="confirmData.isDanger"
                @confirm="handleConfirmAction"
                @cancel="confirmData.show = false"
            />
            </fieldset>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { Link, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'
import CountrySelect from '@/Components/CountrySelect.vue'
import InternationalPhoneInput from '@/Components/InternationalPhoneInput.vue'
import IdentityDocumentUpload from '@/Components/IdentityDocumentUpload.vue'

const props = defineProps({
    cycle: Object,
    readOnly: {
        type: Boolean,
        default: false,
    },
    isRelance: {
        type: Boolean,
        default: false,
    },
    fraisGestionAbonnement: {
        type: Number,
        default: null,
    },
    abonnementActifNom: {
        type: String,
        default: null,
    },
    membresDisponibles: {
        type: Array,
        default: () => []
    },
    membresDuCycle: {
        type: Array,
        default: () => []
    },
    statutsDisponibles: {
        type: Array,
        default: () => []
    },
    categoriesDisponibles: {
        type: Array,
        default: () => []
    },
    statutsAutorisesDefaut: {
        type: Array,
        default: () => []
    },
    deviseActive: {
        type: Object,
        default: null,
    },
    deviseDefaut: {
        type: Object,
        default: null,
    },
    devisesDisponibles: {
        type: Array,
        default: () => [],
    },
    periodicitesDisponibles: {
        type: Array,
        default: () => [],
    },
    modelesCautions: {
        type: Array,
        default: () => [],
    },
    typesPieces: {
        type: Array,
        default: () => [],
    },
    cautionVerrouillee: {
        type: Boolean,
        default: false,
    },
    deviseChangee: {
        type: Boolean,
        default: false,
    },
})

const page = usePage()
const canCreateMember = computed(() => !!page.props.auth?.user?.permissions?.creer_membre)

const effectiveFraisGestion = computed(() => {
    if (props.fraisGestionAbonnement !== null && props.fraisGestionAbonnement !== undefined) {
        return Number(props.fraisGestionAbonnement)
    }
    return Number(props.cycle?.frais_gestion ?? 0)
})

const isEditing = computed(() => !!props.cycle?.id && !props.isRelance)

// Devise sélectionnée pour le cycle (Lot 1)
const deviseCourante = computed(() => {
    const list = props.devisesDisponibles || []
    const found = list.find(d => Number(d.id) === Number(form.devise_id))
    return found || props.deviseActive || props.deviseDefaut || null
})

const currencyLabel = computed(() => deviseCourante.value?.symbole || 'FCFA')
const isFcfa = computed(() =>
    ['FCFA', 'XOF', 'XAF'].includes(String(deviseCourante.value?.code || 'FCFA').toUpperCase())
)

// Modèles de caution réutilisables (Lot 1 : filtrés selon la devise du cycle)
const selectedCautionModele = ref(null)
const availableCautionModels = computed(() => {
    const list = props.modelesCautions || []
    const deviceId = form?.devise_id
    if (!deviceId) return list
    return list.filter(m =>
        m.devise_id === null || m.devise_id === undefined || Number(m.devise_id) === Number(deviceId)
    )
})

function applyCautionModele() {
    if (selectedCautionModele.value === null) return
    const modele = availableCautionModels.value.find(m => Number(m.id) === Number(selectedCautionModele.value))
    if (modele) {
        form.montant_caution = Number(modele.montant)
    }
}

// Périodicité initiale : celle du cycle, sinon la périodicité par défaut,
// sinon la première périodicité active de l'association.
function resoudrePeriodiciteInitiale() {
    const list = props.periodicitesDisponibles || []
    if (props.cycle?.periodicite_id) {
        const found = list.find(p => Number(p.id) === Number(props.cycle.periodicite_id))
        if (found) return found
    }
    const code = props.cycle?.periodicite
    if (code) {
        const found = list.find(p => String(p.code_periodicite) === String(code))
        if (found) return found
    }

    // Nouveau cycle : périodicité par défaut de l'association, sinon la
    // mensuelle (valeur historique), sinon la première disponible.
    return list.find(p => p.est_defaut)
        || list.find(p => String(p.code_periodicite) === 'mensuelle')
        || list[0]
        || null
}

const periodiciteInitiale = resoudrePeriodiciteInitiale()

const selectedPeriodicite = computed(() => {
    const list = props.periodicitesDisponibles || []
    return list.find(p => String(p.code_periodicite) === String(form.periodicite)) || null
})

// Formulaire Cycle
const form = useForm({
    cycle_parent_id: props.cycle?.cycle_parent_id || null,
    devise_id: props.cycle?.devise_id || props.deviseDefaut?.id || props.deviseActive?.id || null,
    libelle: props.cycle?.libelle || '',
    montant_cotisation: props.cycle?.montant_cotisation || null,
    montant_caution: props.cycle?.montant_caution ?? null,
    periodicite_id: periodiciteInitiale?.id ?? null,
    periodicite: periodiciteInitiale?.code_periodicite || props.cycle?.periodicite || 'mensuelle',
    date_debut: props.cycle?.date_debut || '',
    delai_tolerance_jours: props.cycle?.delai_tolerance_jours ?? 2,
    montant_penalite: props.cycle?.montant_penalite ?? 1000,
    frais_gestion: props.fraisGestionAbonnement ?? props.cycle?.frais_gestion ?? 0,
    statuts_autorises: (props.cycle?.statuts_autorises && props.cycle.statuts_autorises.length
        ? props.cycle.statuts_autorises
        : props.statutsAutorisesDefaut
    ).map(Number),
    membres: [],
})

watch(() => form.devise_id, () => {
    selectedCautionModele.value = null
})

// Liste locale des membres disponibles
const availableMembersList = ref([...props.membresDisponibles])

// Membres sélectionnés pour le cycle
const cycleMembers = ref([...props.membresDuCycle])
const selectedAvailableIds = ref([])
const memberSearch = ref('')
const memberCategorieFilter = ref('toutes')
const isAllSelected = ref(false)

const selectedStatuts = computed(() => (form.statuts_autorises || []).map(Number))

const statutsUtilisables = computed(() =>
    props.statutsDisponibles.filter(s => s.actif || selectedStatuts.value.includes(Number(s.id)))
)

const codesAutorises = computed(() => {
    const ids = new Set(selectedStatuts.value)
    return new Set(
        props.statutsDisponibles
            .filter(s => ids.has(Number(s.id)))
            .map(s => String(s.code_statut || '').toLowerCase())
    )
})

function statutAutorise(member) {
    return codesAutorises.value.has(String(member.statut_code || '').toLowerCase())
}

const membresIncompatibles = computed(() => cycleMembers.value.filter(m => !statutAutorise(m)))

const filteredAvailableMembers = computed(() => {
    let list = availableMembersList.value.filter(m => statutAutorise(m) && !isAlreadyInCycle(m.id))
    if (memberCategorieFilter.value === 'sans') {
        list = list.filter(m => !m.categorie_id)
    } else if (memberCategorieFilter.value !== 'toutes') {
        list = list.filter(m => String(m.categorie_id) === String(memberCategorieFilter.value))
    }
    if (!memberSearch.value) return list
    const q = memberSearch.value.toLowerCase()
    return list.filter(m =>
        (m.nom && m.nom.toLowerCase().includes(q)) ||
        (m.telephone && m.telephone.toLowerCase().includes(q))
    )
})

function isAlreadyInCycle(id) {
    return cycleMembers.value.some(m => m.id === id)
}

function toggleSelectAll() {
    if (isAllSelected.value) {
        selectedAvailableIds.value = filteredAvailableMembers.value
            .filter(m => !isAlreadyInCycle(m.id))
            .map(m => m.id)
    } else {
        selectedAvailableIds.value = []
    }
}

function addSelectedMembers() {
    selectedAvailableIds.value.forEach(id => {
        const found = availableMembersList.value.find(m => m.id === id)
        if (found && statutAutorise(found) && !isAlreadyInCycle(id)) {
            cycleMembers.value.push({ ...found })
        }
    })
    selectedAvailableIds.value = []
    isAllSelected.value = false
}

function retirerMembresIncompatibles() {
    cycleMembers.value = cycleMembers.value.filter(m => statutAutorise(m))
}

// Confirmation Card pour retirer un membre (Demande 4)
const confirmData = ref({
    show: false,
    title: '',
    message: '',
    confirmText: 'Confirmer',
    isDanger: false,
    action: null,
})

function askRemoveMember(member, index) {
    confirmData.value = {
        show: true,
        title: 'Retirer le membre du cycle',
        message: `Voulez-vous vraiment retirer ${member.nom} de ce cycle ?`,
        confirmText: 'Retirer',
        isDanger: true,
        action: () => {
            cycleMembers.value.splice(index, 1)
        }
    }
}

function handleConfirmAction() {
    if (confirmData.value.action) {
        confirmData.value.action()
    }
    confirmData.value.show = false
}

function moveUp(index) {
    if (index <= 0) return
    const temp = cycleMembers.value[index]
    cycleMembers.value[index] = cycleMembers.value[index - 1]
    cycleMembers.value[index - 1] = temp
}

function moveDown(index) {
    if (index >= cycleMembers.value.length - 1) return
    const temp = cycleMembers.value[index]
    cycleMembers.value[index] = cycleMembers.value[index + 1]
    cycleMembers.value[index + 1] = temp
}

const totalCagnotte = computed(() => {
    const total = cycleMembers.value.length * (form.montant_cotisation || 0)
    return Math.max(0, isFcfa.value ? total - (form.frais_gestion || 0) : total)
})

const autoDateFinPreview = computed(() => {
    if (!form.date_debut) return '—'
    const nbTours = Math.max(1, cycleMembers.value.length)
    const tol = Number(form.delai_tolerance_jours) || 0
    const d = new Date(form.date_debut + 'T00:00:00')
    if (isNaN(d.getTime())) return '—'

    // Durée d'un tour issue de la périodicité choisie par l'association.
    let months = 0
    let days = 0
    const p = selectedPeriodicite.value
    if (p && Number(p.duree_mois) > 0) {
        months = Number(p.duree_mois)
    } else if (p && Number(p.duree_jours) > 0) {
        days = Number(p.duree_jours)
    } else if (form.periodicite === 'trimestrielle') {
        months = 3
    } else if (form.periodicite === 'semestrielle') {
        months = 6
    } else if (form.periodicite === 'annuelle') {
        months = 12
    } else if (form.periodicite === 'hebdomadaire') {
        days = 7
    } else if (form.periodicite === 'journalier' || form.periodicite === 'quotidien') {
        days = 1
    } else {
        months = 1
    }

    for (let i = 0; i < nbTours; i++) {
        if (months > 0) {
            d.setMonth(d.getMonth() + months)
        }
        if (days > 0) {
            d.setDate(d.getDate() + days)
        }
        d.setDate(d.getDate() + tol)
    }

    return d.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' })
})

function submit() {
    form.membres = cycleMembers.value.map(m => m.id)
    form.statuts_autorises = selectedStatuts.value
    form.periodicite_id = selectedPeriodicite.value?.id ?? null
    if (isEditing.value) {
        form.put(`/cycles/${props.cycle.id}`)
    } else {
        form.post('/cycles')
    }
}

// Modal Création Membre en direct (Demande 9)
const showCreateMemberModal = ref(false)
const newMemberLoading = ref(false)
const typesPiecesList = computed(() => (props.typesPieces && props.typesPieces.length > 0)
    ? props.typesPieces
    : [{ code_piece: 'CNI', nom_piece: "Carte Nationale d'Identité" }]
)
const defaultStatutId = computed(() => {
    const actif = (props.statutsDisponibles || []).find(s => String(s.code_statut).toLowerCase() === 'actif')
    return actif?.id ?? props.statutsDisponibles?.[0]?.id ?? null
})
const newMemberForm = ref({
    nom: '',
    prenom: '',
    telephone: '',
    pays_residence: '',
    email: '',
    adresse: '',
    type_piece_identite: typesPiecesList.value[0]?.code_piece || 'CNI',
    numero_piece_identite: '',
    recto: null,
    verso: null,
    date_adhesion: new Date().toISOString().split('T')[0],
    statut_id: defaultStatutId.value,
    categorie_membre_id: null,
})

const newMemberError = ref('')
async function submitCreateMember() {
    if (!canCreateMember.value) {
        newMemberError.value = 'Action non autorisée : permission de création de membre requise.'
        return
    }
    newMemberLoading.value = true
    newMemberError.value = ''
    try {
        const hasFiles = !!(newMemberForm.value.recto || newMemberForm.value.verso)
        const headers = {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/)||[])[1] || ''),
        }

        let body
        if (hasFiles) {
            body = new FormData()
            Object.entries(newMemberForm.value).forEach(([key, value]) => {
                if (value !== null && value !== undefined && value !== '') {
                    body.append(key, value)
                }
            })
        } else {
            headers['Content-Type'] = 'application/json'
            body = JSON.stringify(newMemberForm.value)
        }

        const res = await fetch('/members', {
            method: 'POST',
            headers,
            credentials: 'same-origin',
            body,
        })

        const data = await res.json().catch(() => ({}))
        if (!res.ok) {
            const errs = data?.errors ? Object.values(data.errors).flat().join(' ') : (data?.message || 'Erreur lors de la création du membre.')
            newMemberError.value = errs
            return
        }
        if (data && data.member) {
            const statut = (props.statutsDisponibles || []).find(s => Number(s.id) === Number(data.member.statut_id))
            const categorie = (props.categoriesDisponibles || []).find(c => Number(c.id) === Number(data.member.categorie_membre_id))
            const newMember = {
                id: data.member.id,
                nom: `${data.member.prenom} ${data.member.nom}`,
                telephone: data.member.telephone,
                statut_id: data.member.statut_id || null,
                statut_code: statut?.code_statut || 'actif',
                statut_nom: statut?.description_statut || statut?.code_statut || 'Actif',
                categorie_id: data.member.categorie_membre_id || null,
                categorie_code: categorie?.code_categorie || null,
                categorie_nom: categorie?.nom || null,
                dans_cycle: false,
            }
            availableMembersList.value.unshift(newMember)
            cycleMembers.value.push(newMember)
            showCreateMemberModal.value = false
            newMemberForm.value = {
                nom: '',
                prenom: '',
                telephone: '',
                pays_residence: '',
                email: '',
                adresse: '',
                type_piece_identite: typesPiecesList.value[0]?.code_piece || 'CNI',
                numero_piece_identite: '',
                recto: null,
                verso: null,
                date_adhesion: new Date().toISOString().split('T')[0],
                statut_id: defaultStatutId.value,
                categorie_membre_id: null,
            }
        }
    } catch (e) {
        newMemberError.value = "Erreur lors de la création du membre."
    } finally {
        newMemberLoading.value = false
    }
}

const dateDebutPicker = ref(null)
const dateDebutDisplay = ref(formatDateInput(form.date_debut))
watch(() => form.date_debut, (v) => { dateDebutDisplay.value = formatDateInput(v) })
function formatDateInput(value) {
    if (!value) return ''
    const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/)
    if (m) return `${m[3]}/${m[2]}/${m[1]}`
    const dmy = String(value).match(/^(\d{2})\/(\d{2})\/(\d{4})$/)
    if (dmy) return String(value)
    return String(value)
}
function onDateDebutInput(value) {
    const digits = String(value).replace(/\D/g, '').slice(0, 8)
    let formatted = digits
    if (digits.length > 4) formatted = `${digits.slice(0,2)}/${digits.slice(2,4)}/${digits.slice(4)}`
    else if (digits.length > 2) formatted = `${digits.slice(0,2)}/${digits.slice(2)}`
    dateDebutDisplay.value = formatted
    const m = formatted.match(/^(\d{2})\/(\d{2})\/(\d{4})$/)
    if (m) {
        const iso = `${m[3]}-${m[2]}-${m[1]}`
        const dt = new Date(`${iso}T00:00:00`)
        if (!isNaN(dt.getTime()) && dt.getFullYear() === Number(m[3]) && dt.getMonth() + 1 === Number(m[2]) && dt.getDate() === Number(m[1])) form.date_debut = iso
    } else if (!digits) { form.date_debut = '' }
}
function normalizeDateDebut() { dateDebutDisplay.value = formatDateInput(form.date_debut) }
function openDateDebutPicker() { const el = dateDebutPicker.value; if (!el) return; if (typeof el.showPicker === 'function') el.showPicker(); else el.click() }
function formatMoney(amount) {
    if (amount === undefined || amount === null) return '0'
    return amount.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ')
}
</script>
