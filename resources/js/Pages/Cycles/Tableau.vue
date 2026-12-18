<template>
    <AppLayout>
        <div class="max-w-7xl mx-auto space-y-6">
            <!-- Header avec actions et boutons + icônes -->
            <div>
                <Link href="/cycles" class="text-sm font-semibold text-[#1B6B4A] hover:underline inline-flex items-center gap-1 mb-2">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                    <span>Retour aux cycles</span>
                </Link>
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold text-gray-900">{{ cycle?.libelle }}</h1>
                        <span
                            :class="[
                                'inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold',
                                cycle?.statut === 'actif'
                                    ? 'bg-emerald-50 text-emerald-700'
                                    : cycle?.statut === 'brouillon'
                                    ? 'bg-amber-50 text-amber-700'
                                    : 'bg-gray-100 text-gray-600'
                            ]"
                        >
                            {{ cycle?.statut === 'actif' ? 'En cours' : cycle?.statut }}
                        </span>
                    </div>

                    <!-- Action Relancer le cycle si terminé -->
                    <button
                        v-if="cycle?.statut === 'termine'"
                        type="button"
                        @click="relancerCycle"
                        class="inline-flex items-center gap-2 px-4 py-2 bg-[#1B6B4A] hover:bg-[#145338] text-white text-xs font-semibold rounded-lg shadow-sm transition-colors cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                        <span>Relancer ce cycle</span>
                    </button>

                    <!-- Action Clôturer le tour courant & Démarrer -->
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            v-if="cycle?.statut === 'brouillon' && canStartCycle"
                            type="button"
                            @click="askDemarrerCycle"
                            class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-semibold rounded-lg shadow-sm transition-colors cursor-pointer"
                        >
                            <span>Démarrer le cycle</span>
                        </button>
                        <button
                            v-if="canClotureTour && tourOuvert"
                            type="button"
                            @click="askCloturerTour"
                            class="inline-flex items-center gap-2 px-4 py-2 bg-[#1B6B4A] hover:bg-[#155A3E] text-white text-xs font-semibold rounded-lg shadow-sm transition-colors cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>Clôturer le tour {{ tourOuvert.numero }}</span>
                        </button>
                    </div>
                </div>
                <p class="text-sm text-gray-500 mt-1">
                    {{ membres.length }} membre(s) · {{ formatMoney(cycle?.montant_cotisation) }} {{ deviseLabel }} par {{ cycle?.periodicite || 'mois' }}
                    <span v-if="cycle?.montant_caution > 0" class="ml-2 text-amber-700 font-semibold">· Caution obligatoire : {{ formatMoney(cycle.montant_caution) }} {{ deviseLabel }}</span>
                </p>
            </div>

            <!-- Section Cautions obligatoires du cycle -->
            <div v-if="cycle?.montant_caution > 0 || cycle?.statut === 'brouillon'" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-bold text-gray-900">Cautions obligatoires des membres</h2>
                        <p class="text-xs text-gray-500">
                            Caution requise : <strong>{{ formatMoney(cycle?.montant_caution || 0) }} {{ deviseLabel }}</strong> par membre avant le démarrage du cycle.
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F5F5F0] text-gray-600 font-bold uppercase text-[10px]">
                            <tr>
                                <th class="p-3">Rang</th>
                                <th class="p-3">Membre</th>
                                <th class="p-3">Caution déposée</th>
                                <th class="p-3">Solde restant</th>
                                <th class="p-3">Statut</th>
                                <th class="p-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="m in membres" :key="'caution-' + m.id" class="hover:bg-gray-50/50">
                                <td class="p-3 font-bold text-gray-700">#{{ m.rang }}</td>
                                <td class="p-3 font-semibold text-gray-900">{{ m.nom }}</td>
                                <td class="p-3 font-semibold text-gray-800">{{ formatMoney(cautions?.[m.id]?.montant_initial || 0) }} {{ deviseLabel }}</td>
                                <td class="p-3 font-bold text-[#1B6B4A]">{{ formatMoney(cautions?.[m.id]?.montant_restant || 0) }} {{ deviseLabel }}</td>
                                <td class="p-3">
                                    <span v-if="(cautions?.[m.id]?.montant_initial || 0) >= (cycle?.montant_caution || 0) && (cycle?.montant_caution || 0) > 0" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                        Payée
                                    </span>
                                    <span v-else-if="(cautions?.[m.id]?.montant_initial || 0) > 0" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                        Partielle
                                    </span>
                                    <span v-else class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-700">
                                        Non payée
                                    </span>
                                </td>
                                <td class="p-3 text-right space-x-1.5 whitespace-nowrap">
                                    <button
                                        v-if="canRecordPayment"
                                        type="button"
                                        :disabled="isCautionPaid(m.id)"
                                        @click="!isCautionPaid(m.id) && openDepositCautionModal(m)"
                                        :class="[
                                            'px-3 py-1 rounded-lg text-[11px] font-bold transition-colors',
                                            isCautionPaid(m.id)
                                                ? 'bg-gray-200 text-gray-400 cursor-not-allowed'
                                                : 'bg-[#1B6B4A] hover:bg-[#145338] text-white cursor-pointer'
                                        ]"
                                    >
                                        {{ isCautionPaid(m.id) ? 'Caution payée' : 'Déposer caution' }}
                                    </button>
                                    <button
                                        v-if="!isCautionPaid(m.id) && canRemoveMember"
                                        type="button"
                                        @click="askRetirerMembre(m)"
                                        class="px-2.5 py-1 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 text-[11px] font-bold cursor-pointer"
                                    >
                                        Retirer du cycle
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Grille matricielle dynamique -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 overflow-hidden">
                <div v-if="membres.length > 0 && tours.length > 0" class="overflow-x-auto pb-4">
                    <table class="w-full border-separate border-spacing-2 text-center text-xs">
                        <thead>
                            <tr>
                                <th class="text-left font-semibold text-gray-500 pb-3 pr-4 w-44">
                                    Membre (rang)
                                </th>
                                <th v-for="t in tours" :key="t.id" class="pb-3 px-1 min-w-[90px]">
                                    <div class="font-bold text-gray-900 text-sm">T{{ t.numero }}</div>
                                    <div class="text-[11px] text-gray-400 font-normal">{{ formatDate(t.date_prevue) }}</div>
                                    <div class="text-[11px] text-gray-500 font-medium capitalize">{{ t.statut }}</div>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="m in membres" :key="m.id">
                                <!-- Membre Row Label avec flèches monter/descendre pour swap bénéficiaire/rang -->
                                <td class="text-left font-medium text-gray-800 pr-4 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <!-- Flèches monter / descendre (Demande utilisateur) -->
                                        <div v-if="canChangeBeneficiary" class="flex flex-col gap-0.5">
                                            <button
                                                type="button"
                                                @click="swapMemberRang(m, 'up')"
                                                :disabled="m.rang <= 1 || swapLoading"
                                                class="p-0.5 text-gray-400 hover:text-[#1B6B4A] hover:bg-emerald-50 rounded disabled:opacity-20 disabled:hover:bg-transparent cursor-pointer"
                                                title="Monter le rang / avancer le tour bénéficiaire"
                                            >
                                                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 15l7-7 7 7" />
                                                </svg>
                                            </button>
                                            <button
                                                type="button"
                                                @click="swapMemberRang(m, 'down')"
                                                :disabled="m.rang >= membres.length || swapLoading"
                                                class="p-0.5 text-gray-400 hover:text-[#1B6B4A] hover:bg-emerald-50 rounded disabled:opacity-20 disabled:hover:bg-transparent cursor-pointer"
                                                title="Descendre le rang / retarder le tour bénéficiaire"
                                            >
                                                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
                                                </svg>
                                            </button>
                                        </div>

                                        <span class="w-5 h-5 rounded-full bg-gray-100 text-gray-700 flex items-center justify-center text-[10px] font-bold">
                                            {{ m.rang }}
                                        </span>
                                        <span class="font-bold text-gray-900 ml-1">{{ m.nom }}</span>
                                        <button
                                            v-if="canRemoveMember && cycle?.statut !== 'termine' && !hasReceivedMoney(m.id)"
                                            type="button"
                                            @click="askRetirerMembre(m)"
                                            title="Retirer ce membre du cycle"
                                            class="ml-1.5 px-2 py-0.5 rounded bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 text-[10px] font-bold cursor-pointer"
                                        >
                                            Retirer
                                        </button>
                                    </div>
                                </td>

                                <!-- Cases pour chaque tour -->
                                <td v-for="t in tours" :key="t.id" class="p-0.5">
                                    <!-- Si ce membre est le bénéficiaire de ce tour -->
                                    <div
                                        v-if="t.beneficiaire && t.beneficiaire.id === m.id"
                                        :class="[
                                            'w-full py-3.5 rounded-lg font-bold text-xs flex items-center justify-center transition-colors',
                                            t.statut === 'ouvert' || t.statut === 'ferme' || t.statut === 'distribue'
                                                ? 'bg-[#155A3E] text-white shadow-2xs'
                                                : 'border-2 border-dashed border-gray-300 text-gray-500 bg-gray-50/50'
                                        ]"
                                    >
                                        Bénéficiaire
                                    </div>

                                    <!-- Sinon case de cotisation -->
                                    <div
                                        :class="[
                                            'w-full py-2.5 px-1 rounded-lg text-xs font-semibold flex flex-col items-center justify-center transition-all',
                                            getCotisationClass(m, t)
                                        ]"
                                    >
                                        <span>{{ getCotisationStatusText(m, t) }}</span>
                                        <span
                                            v-if="getCotisationReste(m, t) > 0"
                                            class="text-[10px] font-normal opacity-90 mt-0.5"
                                        >
                                            Reste: {{ formatMoney(getCotisationReste(m, t)) }} {{ currencyLabel }}
                                        </span>

                                        <!-- Boutons Payer (tour ouvert) / Annuler (paiements existants) -->
                                        <div v-if="t.statut === 'ouvert' || (canCancel && getActivePayments(m, t).length > 0)" class="mt-1.5 flex items-center justify-center gap-1 flex-wrap">
                                            <button
                                                v-if="t.statut === 'ouvert'"
                                                type="button"
                                                :disabled="!canRecordPayment || getCotisationReste(m, t) <= 0"
                                                @click="canRecordPayment && getCotisationReste(m, t) > 0 && handleCellClick(m, t)"
                                                :title="getCotisationReste(m, t) <= 0 ? 'Cotisation déjà réglée' : (canRecordPayment ? 'Enregistrer un paiement' : 'Permission requise')"
                                                :class="[
                                                    'px-2 py-0.5 rounded text-[10px] font-bold transition-colors',
                                                    canRecordPayment && getCotisationReste(m, t) > 0
                                                        ? 'bg-[#1B6B4A] text-white hover:bg-[#155A3E] cursor-pointer'
                                                        : 'bg-gray-200 text-gray-400 cursor-not-allowed'
                                                ]"
                                            >
                                                Payer
                                            </button>

                                            <button
                                                v-if="canCancel && getActivePayments(m, t).length > 0"
                                                type="button"
                                                @click="openCancelCellModal(m, t)"
                                                title="Annuler un paiement effectué"
                                                class="px-2 py-0.5 rounded text-[10px] font-bold bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 cursor-pointer"
                                            >
                                                Annuler
                                            </button>

                                            <button
                                                v-if="getActivePayments(m, t).length > 0"
                                                type="button"
                                                @click="ouvrirRecuPaiement(m, t)"
                                                title="Voir le reçu du dernier paiement"
                                                class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-50 hover:bg-gray-100 text-gray-700 border border-gray-200 cursor-pointer"
                                            >
                                                Reçu
                                            </button>
                                        </div>

                                        <!-- Bouton Utiliser la caution si impayé et caution disponible -->
                                        <button
                                            v-if="canUseCaution && getCotisationReste(m, t) > 0 && hasAvailableCaution(m.id) && (t.is_retard_applicable || getCotisation(m, t)?.statut === 'en_retard')"
                                            type="button"
                                            @click="askUtiliserCaution(m, t)"
                                            class="mt-1 px-2 py-0.5 rounded text-[10px] font-bold bg-amber-500 hover:bg-amber-600 text-white cursor-pointer"
                                        >
                                            Utiliser caution
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Zone d'action Clôture Forcée sous les paiements du cycle (Demande utilisateur) -->
                <div v-if="canClotureTour && tourOuvert" class="mt-6 pt-4 border-t border-gray-100 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-red-50/50 p-4 rounded-xl border border-red-100">
                    <div>
                        <h4 class="text-xs font-bold text-red-900 flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            <span>Clôture forcée du Tour {{ tourOuvert.numero }}</span>
                        </h4>
                        <p class="text-[11px] text-red-700 mt-0.5">
                            En cas d'impayés non résolus ou de blocage, vous pouvez forcer la clôture du tour en cours avec un motif justificatif obligatoire.
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="openClotureForceeModal"
                        class="shrink-0 inline-flex items-center gap-1.5 px-3.5 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-colors cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                        </svg>
                        <span>Forcer la clôture du tour</span>
                    </button>
                </div>
            </div>

            <!-- Modal Paiement & Gestion Pénalité (Demandes 6 & 7) -->
            <div
                v-if="showPaymentModal"
                class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4 backdrop-blur-xs animate-in fade-in duration-150"
                @click.self="showPaymentModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden">
                    <div class="px-6 pt-5 pb-3 flex items-center justify-between border-b border-gray-100 shrink-0">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">
                                Cotisation Tour {{ activeModalTour?.numero }} · {{ activeModalMember?.nom }}
                            </h3>
                            <p class="text-xs text-gray-500">
                                Statut actuel : <span class="font-semibold capitalize text-gray-800">{{ getCotisationStatusText(activeModalMember, activeModalTour) }}</span>
                            </p>
                        </div>
                        <button
                            @click="showPaymentModal = false"
                            class="text-gray-400 hover:text-gray-600 font-bold p-1 text-sm cursor-pointer"
                        >
                            &times;
                        </button>
                    </div>

                    <div class="px-6 py-4 overflow-y-auto flex-1 space-y-4">
                        <!-- Encarts montants -->
                        <div class="grid grid-cols-2 gap-3">
                            <div class="bg-gray-50 p-3 rounded-xl border border-gray-100">
                                <p class="text-[11px] text-gray-500 font-medium">Déjà payé</p>
                                <p class="text-base font-bold text-gray-900 mt-1">
                                    {{ formatMoney(activeCotisation?.montant_paye ?? 0) }} {{ deviseLabel }}
                                </p>
                            </div>
                            <div class="bg-red-50 p-3 rounded-xl border border-red-100">
                                <p class="text-[11px] text-red-600 font-medium">Reste dû</p>
                                <p class="text-base font-bold text-red-700 mt-1">
                                    {{ formatMoney(activeCotisation?.reste_du ?? cycle?.montant_cotisation) }} {{ deviseLabel }}
                                </p>
                            </div>
                        </div>

                        <!-- Formulaire d'enregistrement d'un paiement (Ordre : 1. Moyen de paiement -> 2. Tours à payer -> 3. Montant) -->
                        <form v-if="canRecordPayment" id="admin-payment-form" @submit.prevent="submitPayment" class="space-y-4">
                        <!-- 1. Moyen de paiement -->
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1">1. Moyen de paiement *</label>
                            <select
                                v-model="paymentForm.moyen_paiement_id"
                                @change="paymentForm.mode = (paymentForm.moyen_paiement_id === 'caution' ? 'Caution' : (moyensManuelList.find(m=>m.id === paymentForm.moyen_paiement_id)?.nom_paiement || 'Espèces'))"
                                class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-xs font-semibold focus:ring-2 focus:ring-[#1B6B4A]"
                            >
                                <option v-if="canUseCaution" value="caution" :disabled="cautionDisponibleActive <= 0">
                                    Caution (solde: {{ formatMoney(cautionDisponibleActive) }} {{ deviseLabel }}){{ cautionDisponibleActive <= 0 ? ' - indisponible' : '' }}
                                </option>
                                <option v-for="mp in moyensManuelList" :key="mp.id" :value="mp.id">
                                    {{ mp.nom_paiement }} ({{ mp.type_paiement === 'en_ligne' ? 'En ligne / Mobile' : 'Manuel' }})
                                </option>
                            </select>
                            <p v-if="isCautionMode" class="text-[11px] text-amber-700 mt-1">
                                Le montant sera prélevé sur la caution du membre (plafonné au solde disponible). Aucune reconstitution n'est imposée.
                            </p>
                        </div>

                        <!-- 2. Tours à payer -->
                        <div class="space-y-1.5">
                            <label class="block text-xs font-semibold text-gray-900">2. Tours à payer *</label>
                            <div class="grid grid-cols-1 gap-1.5 text-xs">
                                <label class="flex items-center gap-2 p-2 rounded-lg border border-gray-200 cursor-pointer hover:bg-gray-50">
                                    <input type="radio" v-model="paymentForm.mode_anticipation" value="un_tour" class="text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                                    <span class="font-semibold text-gray-800">Un tour après l'autre (Tour {{ activeModalTour?.numero }})</span>
                                </label>
                                <label class="flex items-center gap-2 p-2 rounded-lg border border-gray-200 cursor-pointer hover:bg-gray-50">
                                    <input type="radio" v-model="paymentForm.mode_anticipation" value="plusieurs_tours" class="text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                                    <span class="font-semibold text-gray-800">Sélectionner un nombre de tours à payer (Anticipé)</span>
                                </label>
                                <label class="flex items-center gap-2 p-2 rounded-lg border border-gray-200 cursor-pointer hover:bg-gray-50">
                                    <input type="radio" v-model="paymentForm.mode_anticipation" value="tout_cycle" class="text-[#1B6B4A] focus:ring-[#1B6B4A]" />
                                    <span class="font-semibold text-gray-800">Payer tous les tours du cycle en une fois ({{ memberUnpaidTours.length }} tour(s))</span>
                                </label>
                            </div>
                        </div>

                        <!-- Liste de sélection si plusieurs tours -->
                        <div v-if="paymentForm.mode_anticipation === 'plusieurs_tours'" class="p-3 bg-gray-50 rounded-xl border border-gray-200 space-y-1.5 max-h-36 overflow-y-auto">
                            <p class="text-[11px] font-bold text-gray-700">Cochez les tours à régler :</p>
                            <label v-for="ut in memberUnpaidTours" :key="ut.tour_id" class="flex items-center justify-between text-xs p-1.5 bg-white rounded border border-gray-100 cursor-pointer">
                                <div class="flex items-center gap-2">
                                    <input type="checkbox" :value="ut.tour_id" v-model="paymentForm.tour_ids" class="rounded text-[#1B6B4A]" />
                                    <span class="font-semibold">Tour {{ ut.numero }}</span>
                                </div>
                                <span class="text-gray-600 font-medium">{{ formatMoney(ut.reste_du) }} {{ deviseLabel }}</span>
                            </label>
                        </div>

                        <!-- 3. Montant -->
                        <div>
                            <label class="block text-xs font-semibold text-gray-900 mb-1">3. Montant à régler ({{ deviseLabel }}) *</label>
                            <input
                                v-if="paymentForm.mode_anticipation === 'un_tour'"
                                v-model.number="paymentForm.montant"
                                type="number"
                                required
                                min="1"
                                :max="activeCotisation?.reste_du || cycle?.montant_cotisation"
                                :disabled="activeCotisation?.reste_du <= 0"
                                class="w-full px-3 py-2.5 rounded-lg border border-gray-300 text-xs font-semibold focus:ring-2 focus:ring-[#1B6B4A] disabled:bg-gray-100 disabled:text-gray-400"
                            />
                            <div v-else class="px-3 py-2.5 rounded-lg border border-emerald-200 bg-emerald-50 text-sm font-black text-emerald-800">
                                {{ formatMoney(computedAnticipatedTotal) }} {{ deviseLabel }}
                            </div>
                        </div>

                        </form>
                        <div v-else class="p-4 bg-amber-50 border border-amber-200 rounded-xl flex items-center justify-between text-xs text-amber-800">
                            <span>Vous ne disposez pas de l'autorisation requise pour enregistrer un paiement.</span>
                        </div>
                    </div>

                    <div v-if="canRecordPayment" class="px-6 py-4 border-t border-gray-100 bg-white flex items-center gap-3 shrink-0">
                        <button
                            type="submit"
                            form="admin-payment-form"
                            :disabled="paymentLoading || (paymentForm.mode_anticipation === 'un_tour' ? activeCotisation?.reste_du <= 0 : computedAnticipatedTotal <= 0)"
                            :class="[
                                'flex-1 inline-flex items-center justify-center gap-2 py-2.5 text-white text-xs font-semibold rounded-lg transition-colors',
                                (paymentForm.mode_anticipation === 'un_tour' ? activeCotisation?.reste_du <= 0 : computedAnticipatedTotal <= 0) ? 'bg-gray-400 cursor-not-allowed' : 'bg-[#1B6B4A] hover:bg-[#155A3E] cursor-pointer'
                            ]"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span>{{ paymentLoading ? 'Enregistrement...' : 'Valider le paiement' }}</span>
                        </button>
                        <button
                            type="button"
                            @click="showPaymentModal = false"
                            class="px-4 py-2.5 border border-gray-300 hover:bg-gray-50 text-gray-700 text-xs font-semibold rounded-lg cursor-pointer"
                        >
                            Fermer
                        </button>
                    </div>
                    <div v-else class="px-6 py-4 border-t border-gray-100 bg-white flex justify-end shrink-0">
                        <button
                            type="button"
                            @click="showPaymentModal = false"
                            class="px-4 py-2.5 border border-gray-300 hover:bg-gray-50 text-gray-700 text-xs font-semibold rounded-lg cursor-pointer"
                        >
                            Fermer
                        </button>
                    </div>
                </div>
            </div>

            <!-- Modal Motif Annulation (Demande 7) -->
            <div
                v-if="showCancelReasonModal"
                class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4 backdrop-blur-xs animate-in fade-in duration-150"
                @click.self="showCancelReasonModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4">
                    <h3 class="text-base font-bold text-gray-900">
                        {{ cancelTargetType === 'paiement' ? 'Annuler le paiement' : 'Annuler la pénalité' }}
                    </h3>
                    <p class="text-xs text-gray-500">
                        Veuillez renseigner un justificatif ou motif obligatoire d'annulation.
                    </p>

                    <form @submit.prevent="submitCancelWithReason" class="space-y-4">
                        <!-- Sélection du paiement précis à annuler si plusieurs -->
                        <div v-if="cancelTargetType === 'paiement' && cancelablePaymentsList.length > 0" class="space-y-1.5">
                            <label class="block text-xs font-semibold text-gray-800">Sélectionnez le paiement à annuler *</label>
                            <div class="space-y-1.5 max-h-40 overflow-y-auto">
                                <label
                                    v-for="p in cancelablePaymentsList"
                                    :key="p.id"
                                    class="flex items-center justify-between p-2.5 rounded-lg border border-gray-200 cursor-pointer hover:bg-gray-50 text-xs"
                                >
                                    <div class="flex items-center gap-2">
                                        <input type="radio" :value="p" v-model="cancelTargetItem" class="text-red-600 focus:ring-red-500" />
                                        <div>
                                            <span class="font-bold text-gray-900">{{ formatMoney(p.montant) }} {{ deviseLabel }}</span>
                                            <span class="text-gray-500 ml-1">· {{ p.mode }}</span>
                                        </div>
                                    </div>
                                    <span class="text-[11px] text-gray-400">{{ formatDate(p.date_paiement) }}</span>
                                </label>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Motif d'annulation *</label>
                            <textarea
                                v-model="cancelReason"
                                required
                                rows="3"
                                placeholder="ex: Erreur de saisie / Justificatif médical fourni..."
                                class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900 focus:ring-2 focus:ring-[#1B6B4A]"
                            ></textarea>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-2">
                            <button
                                type="button"
                                @click="showCancelReasonModal = false"
                                class="px-4 py-2 text-xs font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg cursor-pointer"
                            >
                                Annuler
                            </button>
                            <button
                                type="submit"
                                class="px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-lg cursor-pointer"
                            >
                                Confirmer l'annulation
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Confirmation Modal Card (Demande 4) -->
            <AlertModal :show="alertState.show" :title="alertState.title" :message="alertState.message" :is-danger="alertState.isDanger" @close="alertState.show = false" />
            <ConfirmModal
                :show="confirmData.show"
                :title="confirmData.title"
                :message="confirmData.message"
                :confirmText="confirmData.confirmText"
                :isDanger="confirmData.isDanger"
                @confirm="handleConfirmAction"
                @cancel="confirmData.show = false"
            />

            <!-- Modal Clôture Forcée (Demande utilisateur) -->
            <div
                v-if="showClotureForceeModal"
                class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4 backdrop-blur-xs animate-in fade-in duration-150"
                @click.self="showClotureForceeModal = false"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <h3 class="text-base font-bold text-red-600">
                            Clôture forcée du Tour {{ tourOuvert?.numero }}
                        </h3>
                        <button
                            @click="showClotureForceeModal = false"
                            class="text-gray-400 hover:text-gray-600 font-bold p-1 text-sm cursor-pointer"
                        >
                            &times;
                        </button>
                    </div>

                    <form @submit.prevent="submitClotureForcee" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1.5">
                                Motif justificatif obligatoire <span class="text-red-500 font-bold">*</span>
                            </label>
                            <textarea
                                v-model="clotureForceeMotif"
                                required
                                rows="3"
                                placeholder="Indiquez le motif de cette clôture forcée (ex: défaut de paiement persistant, accord exceptionnel des membres)..."
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-red-500"
                            ></textarea>
                            <p class="text-[11px] text-gray-500 mt-1">
                                Le tour actuel sera clôturé de force, les cotisations restantes seront archivées et le tour suivant sera ouvert.
                            </p>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                            <button
                                type="button"
                                @click="showClotureForceeModal = false"
                                class="px-4 py-2 text-xs font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg cursor-pointer"
                            >
                                Annuler
                            </button>
                            <button
                                type="submit"
                                :disabled="clotureForceeLoading || !clotureForceeMotif.trim()"
                                class="px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-lg disabled:opacity-50 cursor-pointer"
                            >
                                {{ clotureForceeLoading ? 'Clôture en cours...' : 'Confirmer la clôture forcée' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Modal Dépôt de Caution -->
            <div v-if="showCautionDepositModal" class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" @click.self="showCautionDepositModal = false">
                <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl space-y-4">
                    <h3 class="text-base font-bold text-gray-900">Déposer une caution · {{ cautionDepositMember?.nom }}</h3>
                    <form @submit.prevent="submitDepositCaution" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-800 mb-1">Montant de la caution ({{ deviseLabel }}) *</label>
                            <input
                                v-model.number="cautionDepositMontant"
                                type="number"
                                min="1"
                                required
                                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
                            />
                        </div>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="showCautionDepositModal = false" class="px-4 py-2 border border-gray-300 rounded-lg text-xs font-semibold">Annuler</button>
                            <button type="submit" :disabled="cautionDepositLoading" class="px-4 py-2 bg-[#1B6B4A] text-white rounded-lg text-xs font-bold cursor-pointer">
                                {{ cautionDepositLoading ? 'Enregistrement...' : 'Enregistrer la caution' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Modal Vérification Cautions avant démarrage -->
            <div v-if="cautionStartModal.show" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4" @click.self="cautionStartModal.show = false">
                <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 font-bold text-lg">!</div>
                        <div>
                            <h3 class="text-base font-bold text-gray-900">Vérification des cautions obligatoires</h3>
                            <p class="text-xs text-gray-600 mt-1">{{ cautionStartModal.message }}</p>
                        </div>
                    </div>

                    <div class="bg-gray-50 rounded-xl border border-gray-200 max-h-52 overflow-y-auto divide-y divide-gray-200">
                        <div v-for="um in cautionStartModal.unpaidMembers" :key="um.member_id" class="p-3 flex items-center justify-between text-xs">
                            <div>
                                <p class="font-bold text-gray-900">{{ um.nom }}</p>
                                <p class="text-[11px] text-gray-500">{{ um.telephone }}</p>
                            </div>
                            <div class="text-right">
                                <p class="font-bold text-red-600">Manquant : {{ formatMoney(um.montant_manquant) }} {{ deviseLabel }}</p>
                                <p class="text-[10px] text-gray-400">Payé : {{ formatMoney(um.montant_paye) }} / {{ formatMoney(um.montant_caution) }} {{ deviseLabel }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-gray-100">
                        <button type="button" @click="cautionStartModal.show = false" class="px-4 py-2 border border-gray-300 rounded-lg text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">
                            Annuler
                        </button>
                        <button type="button" @click="confirmDemarrerAvecOption('demarrer_sans_retrait')" class="px-4 py-2 border border-amber-300 bg-amber-50 hover:bg-amber-100 rounded-lg text-xs font-bold text-amber-900 cursor-pointer">
                            NON (Démarrer sans retrait)
                        </button>
                        <button type="button" @click="confirmDemarrerAvecOption('retirer_non_payes')" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-xs font-bold cursor-pointer">
                            OUI (Retirer et démarrer)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'
import AlertModal from '@/Components/AlertModal.vue'
import { formatDateFr } from '@/utils/date'

const props = defineProps({
    cycle: Object,
    membres: {
        type: Array,
        default: () => []
    },
    tours: {
        type: Array,
        default: () => []
    },
    cautions: {
        type: Object,
        default: () => ({})
    },
    moyensPaiementManuel: {
        type: Array,
        default: () => []
    },
    tourOuvert: Object
})

const page = usePage()

const deviseLabel = computed(() => props.cycle?.devise_symbole || 'FCFA')

const moyensManuelList = computed(() => {
    if (props.moyensPaiementManuel && props.moyensPaiementManuel.length > 0) {
        return props.moyensPaiementManuel
    }
    return [{ id: null, nom_paiement: 'Espèces' }]
})

const cautionDisponibleActive = computed(() => {
    const memberId = activeModalMember.value?.id
    const c = memberId ? props.cautions?.[memberId] : null
    if (!c || !['active', 'partiellement_utilisee'].includes(c.statut)) return 0
    return Number(c.montant_restant || 0)
})

const isCautionMode = computed(() => paymentForm.value.moyen_paiement_id === 'caution')

const canUseCaution = computed(() => {
    if (page.props.auth?.user?.is_association_admin || page.props.auth?.user?.role === 'administrateur') return true
    if (page.props.auth?.user?.permissions) {
        return !!page.props.auth.user.permissions.utiliser_caution
    }
    return page.props.auth?.user?.role === 'tresorier'
})

function hasAvailableCaution(memberId) {
    const c = props.cautions?.[memberId]
    return c && Number(c.montant_restant) > 0 && ['active', 'partiellement_utilisee'].includes(c.statut)
}

function askUtiliserCaution(membre, tour) {
    const c = getCotisation(membre, tour)
    const caution = props.cautions?.[membre.id]
    if (!c || !caution) return

    confirmData.value = {
        show: true,
        title: 'Utiliser la caution du membre',
        message: `Le membre ${membre.nom} n'a pas payé sa cotisation (${formatMoney(c.reste_du)} ${deviseLabel.value}). Une caution de ${formatMoney(caution.montant_restant)} ${deviseLabel.value} est disponible. Souhaitez-vous utiliser cette caution ?`,
        confirmText: 'Utiliser la caution',
        isDanger: false,
        action: () => {
            router.post(`/cotisations/${c.id}/utiliser-caution`, {}, { preserveScroll: true })
        }
    }
}

const canClotureTour = computed(() => {
    if (page.props.auth?.user?.permissions) {
        return !!page.props.auth.user.permissions.cloturer_tour
    }
    const role = page.props.auth?.user?.role
    return role === 'administrateur' || role === 'gestionnaire'
})

const canStartCycle = computed(() => {
    if (page.props.auth?.user?.is_association_admin || page.props.auth?.user?.role === 'administrateur') return true
    if (page.props.auth?.user?.permissions) {
        return !!page.props.auth.user.permissions.demarrer_cycle
    }
    return page.props.auth?.user?.role === 'gestionnaire'
})

// Dépôt de caution par l'admin/trésorier
const showCautionDepositModal = ref(false)
const cautionDepositMember = ref(null)
const cautionDepositMontant = ref(0)
const cautionDepositLoading = ref(false)

function openDepositCautionModal(membre) {
    cautionDepositMember.value = membre
    const deja = Number(props.cautions?.[membre.id]?.montant_initial || 0)
    const req = Number(props.cycle?.montant_caution || 0)
    cautionDepositMontant.value = Math.max(0, req - deja) || req
    showCautionDepositModal.value = true
}

function submitDepositCaution() {
    if (!cautionDepositMember.value || cautionDepositMontant.value <= 0) return
    cautionDepositLoading.value = true
    router.post(`/cycles/${props.cycle.id}/caution`, {
        member_id: cautionDepositMember.value.id,
        montant: cautionDepositMontant.value,
    }, {
        preserveScroll: true,
        onSuccess: () => { showCautionDepositModal.value = false },
        onFinish: () => { cautionDepositLoading.value = false },
    })
}

// Démarrage cycle avec vérification cautions depuis Tableau.vue
const cautionStartModal = ref({
    show: false,
    message: '',
    unpaidMembers: [],
})

async function askDemarrerCycle() {
    try {
        const res = await fetch(`/cycles/${props.cycle.id}/demarrer`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            },
            body: JSON.stringify({}),
        })
        const data = await res.json()
        if (data.requires_caution_confirmation) {
            cautionStartModal.value = {
                show: true,
                message: data.message,
                unpaidMembers: data.unpaid_members || [],
            }
        } else if (data.redirect) {
            router.visit(data.redirect)
        } else {
            router.reload()
        }
    } catch (e) {
        router.post(`/cycles/${props.cycle.id}/demarrer`)
    }
}

function confirmDemarrerAvecOption(actionCaution) {
    cautionStartModal.value.show = false
    router.post(`/cycles/${props.cycle.id}/demarrer`, {
        action_caution: actionCaution,
    })
}

const canCancel = computed(() => {
    if (page.props.auth?.user?.permissions) {
        return !!page.props.auth.user.permissions.annuler_paiement || !!page.props.auth.user.permissions.annuler_penalite
    }
    const role = page.props.auth?.user?.role
    return role === 'administrateur' || role === 'gestionnaire'
})

const canRecordPayment = computed(() => {
    if (page.props.auth?.user?.is_association_admin || page.props.auth?.user?.role === 'administrateur') return true
    if (page.props.auth?.user?.permissions) {
        return !!page.props.auth.user.permissions.enregistrer_paiement_manuel || !!page.props.auth.user.permissions.enregistrer_paiement
    }
    const role = page.props.auth?.user?.role
    return role === 'administrateur' || role === 'tresorier'
})

const canChangeBeneficiary = computed(() => {
    if (page.props.auth?.user?.permissions) {
        return !!page.props.auth.user.permissions.changer_beneficiaire
    }
    const role = page.props.auth?.user?.role
    return role === 'administrateur' || role === 'gestionnaire'
})

const canRemoveMember = computed(() => {
    if (page.props.auth?.user?.is_association_admin || page.props.auth?.user?.role === 'administrateur') return true
    if (page.props.auth?.user?.permissions) {
        return !!page.props.auth.user.permissions.modifier_membre
    }
    return page.props.auth?.user?.role === 'gestionnaire'
})

function isCautionPaid(memberId) {
    const req = Number(props.cycle?.montant_caution || 0)
    if (req <= 0) return true
    const paye = Number(props.cautions?.[memberId]?.montant_initial || 0)
    return paye >= req
}

function hasReceivedMoney(memberId) {
    return (props.tours || []).some(t =>
        t.beneficiaire &&
        t.beneficiaire.id === memberId &&
        (!!t.distribue_le || ['ferme', 'cloture', 'cloture_forcee', 'distribue'].includes(t.statut))
    )
}

function askRetirerMembre(membre) {
    confirmData.value = {
        show: true,
        title: 'Retirer le membre du cycle',
        message: `Voulez-vous vraiment retirer ${membre.nom} de ce cycle ? S'il dispose d'une caution restante, celle-ci sera automatiquement restituée.`,
        confirmText: 'Retirer du cycle',
        isDanger: true,
        action: () => {
            router.post(`/cycles/${props.cycle.id}/membres/${membre.id}/retirer`, {}, { preserveScroll: true })
        }
    }
}

function getActivePayments(membre, tour) {
    const c = getCotisation(membre, tour)
    if (!c || !c.paiements || c.paiements.length === 0) return []
    return c.paiements.filter(p => !p.annule)
}

function ouvrirRecuPaiement(membre, tour) {
    const list = getActivePayments(membre, tour)
    if (list.length === 0) return
    const dernier = list[list.length - 1]
    window.open(`/paiements/${dernier.id}/recu?print=1`, '_blank')
}

const cancelablePaymentsList = ref([])

function openCancelCellModal(membre, tour) {
    const list = getActivePayments(membre, tour)
    if (list.length === 0) return
    cancelTargetType.value = 'paiement'
    cancelablePaymentsList.value = list
    cancelTargetItem.value = list[list.length - 1]
    cancelReason.value = ''
    showCancelReasonModal.value = true
}

function getCotisation(membre, tour) {
    if (!tour.cotisations) return null
    return tour.cotisations.find(c => c.membre_id === membre.id)
}

function getCotisationStatusText(membre, tour) {
    const c = getCotisation(membre, tour)
    if (!c) {
        return (tour.is_retard_applicable && tour.statut === 'ouvert') ? 'En retard' : 'En attente'
    }
    if (c.statut === 'couverte_par_caution') return 'Couvert (Caution)'
    if (c.statut === 'paye' || c.statut === 'payee') return 'Payé'
    if (c.statut === 'partielle' || c.statut === 'partiel') return 'Partiel'
    if (c.reste_du > 0 && tour.statut === 'ouvert' && tour.is_retard_applicable) return 'En retard'
    return 'En attente'
}

function getCotisationReste(membre, tour) {
    const c = getCotisation(membre, tour)
    return c ? (c.reste_du ?? (c.montant_attendu - c.montant_paye)) : (props.cycle?.montant_cotisation || 0)
}

function getCotisationClass(membre, tour) {
    const c = getCotisation(membre, tour)
    if (c && c.statut === 'couverte_par_caution') {
        return 'bg-purple-50 text-purple-800 border border-purple-200'
    }
    if (c && (c.statut === 'paye' || c.statut === 'payee')) {
        return 'bg-[#E2F2E9] text-[#1B6B4A]'
    }
    if (c && (c.statut === 'partielle' || c.statut === 'partiel')) {
        return 'bg-blue-50 text-blue-700 border border-blue-200'
    }
    if (tour.statut === 'ouvert' && tour.is_retard_applicable && getCotisationReste(membre, tour) > 0) {
        return 'bg-red-50 text-red-700 border border-red-200 hover:bg-red-100 shadow-2xs'
    }
    if (tour.statut === 'ouvert') {
        return 'bg-amber-50 text-amber-800 border border-amber-200 hover:bg-amber-100 shadow-2xs'
    }
    return 'bg-[#F0F0EC] text-gray-600'
}

// Modal Paiement
const showPaymentModal = ref(false)
const activeModalMember = ref(null)
const activeModalTour = ref(null)
const activeCotisation = ref(null)
const paymentLoading = ref(false)

const paymentForm = ref({
    mode_anticipation: 'un_tour',
    tour_ids: [],
    montant: null,
    moyen_paiement_id: props.moyensPaiementManuel?.[0]?.id || null,
    mode: props.moyensPaiementManuel?.[0]?.nom_paiement || 'Espèces',
})

const memberUnpaidTours = computed(() => {
    if (!activeModalMember.value) return []
    const list = []
    for (const tour of props.tours || []) {
        const c = getCotisation(activeModalMember.value, tour)
        const reste = c ? (c.reste_du ?? (c.montant_attendu - c.montant_paye)) : (props.cycle?.montant_cotisation || 0)
        if (reste > 0 && (!c || !['payee', 'paye', 'couverte_par_caution'].includes(c.statut))) {
            list.push({
                tour_id: tour.id,
                numero: tour.numero,
                reste_du: Number(reste),
            })
        }
    }
    return list
})

const computedAnticipatedTotal = computed(() => {
    if (paymentForm.value.mode_anticipation === 'tout_cycle') {
        return memberUnpaidTours.value.reduce((acc, item) => acc + item.reste_du, 0)
    }
    if (paymentForm.value.mode_anticipation === 'plusieurs_tours') {
        return memberUnpaidTours.value
            .filter(item => paymentForm.value.tour_ids.includes(item.tour_id))
            .reduce((acc, item) => acc + item.reste_du, 0)
    }
    return Number(paymentForm.value.montant || 0)
})

function handleCellClick(membre, tour) {
    const c = getCotisation(membre, tour)
    activeModalMember.value = membre
    activeModalTour.value = tour
    activeCotisation.value = c
    paymentForm.value.mode_anticipation = 'un_tour'
    paymentForm.value.tour_ids = [tour.id]
    paymentForm.value.montant = c ? c.reste_du : props.cycle?.montant_cotisation
    paymentForm.value.moyen_paiement_id = moyensManuelList.value[0]?.id || null
    showPaymentModal.value = true
}

function submitPayment() {
    if (isCautionMode.value) {
        if (cautionDisponibleActive.value <= 0) {
            showAlert("Aucune caution disponible pour ce membre.", { title: 'Paiement impossible', isDanger: true })
            return
        }
        const tourIds = paymentForm.value.mode_anticipation === 'tout_cycle'
            ? memberUnpaidTours.value.map(t => t.tour_id)
            : (paymentForm.value.mode_anticipation === 'plusieurs_tours' ? paymentForm.value.tour_ids : [activeModalTour.value?.id].filter(Boolean))
        if (!tourIds.length) {
            showAlert("Sélectionnez au moins un tour à régler.", { title: 'Paiement impossible', isDanger: true })
            return
        }
        paymentLoading.value = true
        router.post('/paiements/caution', {
            member_id: activeModalMember.value.id,
            cycle_id: props.cycle.id,
            tour_ids: tourIds,
        }, {
            onSuccess: () => { showPaymentModal.value = false },
            onFinish: () => { paymentLoading.value = false }
        })
        return
    }

    if (paymentForm.value.mode_anticipation === 'un_tour') {
        if (!activeCotisation.value?.id) {
            showAlert("Cotisation introuvable pour ce membre sur ce tour.", { title: 'Paiement impossible', isDanger: true })
            return
        }

        paymentLoading.value = true
        router.post('/paiements', {
            cotisation_id: activeCotisation.value.id,
            montant: paymentForm.value.montant,
            moyen_paiement_id: paymentForm.value.moyen_paiement_id,
            mode: paymentForm.value.mode,
        }, {
            onSuccess: () => {
                showPaymentModal.value = false
            },
            onFinish: () => {
                paymentLoading.value = false
            }
        })
        return
    }

    // Paiement anticipé : plusieurs_tours ou tout_cycle
    paymentLoading.value = true
    router.post('/paiements/anticipe', {
        member_id: activeModalMember.value.id,
        cycle_id: props.cycle.id,
        mode_anticipation: paymentForm.value.mode_anticipation,
        tour_ids: paymentForm.value.tour_ids,
        moyen_paiement_id: paymentForm.value.moyen_paiement_id,
        mode: paymentForm.value.mode,
    }, {
        onSuccess: () => {
            showPaymentModal.value = false
        },
        onFinish: () => {
            paymentLoading.value = false
        }
    })
}

// Clôturer Tour avec Modal Card (Demande 4)
const alertState = ref({ show:false, title:'Information', message:'', isDanger:false })
function showAlert(message, {title='Information', isDanger=false}={}){ alertState.value={show:true,title,message,isDanger} }

const confirmData = ref({
    show: false,
    title: '',
    message: '',
    confirmText: 'Confirmer',
    isDanger: false,
    action: null,
})

function askCloturerTour() {
    if (!props.tourOuvert?.id) return
    confirmData.value = {
        show: true,
        title: `Clôturer le Tour ${props.tourOuvert.numero}`,
        message: `Êtes-vous sûr de vouloir clôturer le tour ${props.tourOuvert.numero} et ouvrir le suivant ?`,
        confirmText: 'Clôturer le tour',
        isDanger: false,
        action: () => {
            router.post(`/cycles/${props.cycle.id}/tours/${props.tourOuvert.id}/cloturer`)
        }
    }
}

function handleConfirmAction() {
    if (confirmData.value.action) {
        confirmData.value.action()
    }
    confirmData.value.show = false
}

// Annulation avec motif obligatoire (Demande 7)
const showCancelReasonModal = ref(false)
const cancelTargetType = ref('paiement')
const cancelTargetItem = ref(null)
const cancelReason = ref('')

function openCancelPaymentModal(paiement) {
    cancelTargetType.value = 'paiement'
    cancelTargetItem.value = paiement
    cancelReason.value = ''
    showCancelReasonModal.value = true
}

function openCancelPenaliteModal(penalite) {
    cancelTargetType.value = 'penalite'
    cancelTargetItem.value = penalite
    cancelReason.value = ''
    showCancelReasonModal.value = true
}

function submitCancelWithReason() {
    if (!cancelReason.value.trim()) return

    if (cancelTargetType.value === 'paiement') {
        router.post(`/paiements/${cancelTargetItem.value.id}/annuler`, {
            motif_annulation: cancelReason.value
        }, {
            onSuccess: () => {
                showCancelReasonModal.value = false
                showPaymentModal.value = false
            }
        })
    } else {
        router.post(`/penalites/${cancelTargetItem.value.id}/annuler`, {
            motif_annulation: cancelReason.value
        }, {
            onSuccess: () => {
                showCancelReasonModal.value = false
                showPaymentModal.value = false
            }
        })
    }
}

// Clôture forcée d'un tour avec motif obligatoire (Demande utilisateur)
const showClotureForceeModal = ref(false)
const clotureForceeMotif = ref('')
const clotureForceeLoading = ref(false)

function openClotureForceeModal() {
    clotureForceeMotif.value = ''
    showClotureForceeModal.value = true
}

function submitClotureForcee() {
    if (!props.tourOuvert?.id || !clotureForceeMotif.value.trim()) return
    clotureForceeLoading.value = true
    router.post(`/cycles/${props.cycle.id}/tours/${props.tourOuvert.id}/cloture-forcee`, {
        motif: clotureForceeMotif.value.trim()
    }, {
        onSuccess: () => {
            showClotureForceeModal.value = false
            clotureForceeMotif.value = ''
        },
        onFinish: () => {
            clotureForceeLoading.value = false
        }
    })
}

// Déplacement membre / changement ordre bénéficiaire par flèches (Demande utilisateur)
const swapLoading = ref(false)

function swapMemberRang(membre, direction) {
    if (swapLoading.value) return
    swapLoading.value = true
    router.post(`/cycles/${props.cycle.id}/membres/${membre.id}/swap-rang`, {
        direction: direction
    }, {
        preserveScroll: true,
        onFinish: () => {
            swapLoading.value = false
        }
    })
}

function relancerCycle() {
    confirmData.value = { show:true, title:'Relancer le cycle', message:"Relancer ce cycle terminé ? Vous pourrez vérifier les montants et la devise active avant de créer la nouvelle édition.", confirmText:'Relancer', isDanger:false, action: () => router.post(`/cycles/${props.cycle.id}/relancer`) }
}

function formatMoney(amount) {
    if (amount === undefined || amount === null) return '0'
    return amount.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ')
}

function formatDate(dateStr) {
    return formatDateFr(dateStr, '—')
}
</script>
