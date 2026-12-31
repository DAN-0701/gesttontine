<template>
    <div class="min-h-screen bg-[#F5F5F0] text-gray-900 font-sans flex flex-col selection:bg-[#1B6B4A] selection:text-white">
        <!-- Barre de progression de lecture -->
        <div class="fixed top-0 left-0 right-0 h-1 z-[60] bg-transparent pointer-events-none">
            <div
                class="h-full bg-gradient-to-r from-[#1B6B4A] via-emerald-400 to-[#1B6B4A] transition-all duration-150"
                :style="{ width: `${scrollProgress}%` }"
            ></div>
        </div>

        <!-- 1. Navbar -->
        <header
            :class="[
                'sticky top-0 z-50 transition-all duration-300 border-b',
                isScrolled
                    ? 'bg-white/95 backdrop-blur-md border-gray-200 shadow-md'
                    : 'bg-white/85 backdrop-blur-md border-gray-200/70'
            ]"
        >
            <div class="max-w-7xl mx-auto px-6 h-20 flex items-center justify-between">
                <!-- Logo -->
                <a href="#accueil" @click.prevent="scrollToSection('accueil')" class="flex items-center gap-3 group">
                    <img
                        v-if="appLogo"
                        :src="appLogo"
                        :alt="appName"
                        class="w-10 h-10 rounded-xl object-contain bg-white border border-gray-100 shadow-md group-hover:scale-105 transition-transform"
                    />
                    <div v-else class="w-10 h-10 rounded-xl bg-[#1B6B4A] flex items-center justify-center text-white shadow-md group-hover:scale-105 transition-transform">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <span class="text-2xl font-black text-[#1B6B4A] tracking-tight">{{ appName }}</span>
                        <span class="text-xs text-gray-500 block font-medium">Plateforme Multi-Associations</span>
                    </div>
                </a>

                <!-- Navigation Links (Desktop) -->
                <nav class="hidden md:flex items-center gap-2 text-sm font-semibold text-gray-700">
                    <a
                        v-for="nav in navItems"
                        :key="nav.id"
                        :href="`#${nav.id}`"
                        @click.prevent="scrollToSection(nav.id)"
                        :class="[
                            'px-3.5 py-2 rounded-xl transition-all duration-200',
                            activeSection === nav.id
                                ? 'bg-[#1B6B4A]/10 text-[#1B6B4A] font-bold'
                                : 'hover:text-[#1B6B4A] hover:bg-gray-100/70'
                        ]"
                    >
                        {{ nav.label }}
                    </a>
                </nav>

                <!-- Action Buttons + Mobile toggle -->
                <div class="flex items-center gap-3">
                    <Link
                        href="/login"
                        class="hidden sm:inline-flex px-4 py-2.5 rounded-xl border border-gray-300 bg-white hover:bg-gray-50 text-gray-800 font-semibold text-sm transition-all shadow-xs"
                    >
                        Connexion
                    </Link>
                    <Link
                        href="/demarrer"
                        class="hidden sm:inline-flex px-5 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-semibold text-sm transition-all shadow-md shadow-[#1B6B4A]/20 hover:-translate-y-0.5"
                    >
                        Créer une association
                    </Link>

                    <button
                        type="button"
                        @click="mobileMenuOpen = !mobileMenuOpen"
                        class="md:hidden p-2 rounded-xl border border-gray-200 bg-white text-gray-700 hover:text-[#1B6B4A] cursor-pointer"
                        aria-label="Menu"
                    >
                        <Menu v-if="!mobileMenuOpen" class="w-5 h-5" />
                        <X v-else class="w-5 h-5" />
                    </button>
                </div>
            </div>

            <!-- Mobile Drawer -->
            <Transition name="slide-down">
                <div v-if="mobileMenuOpen" class="md:hidden bg-white border-t border-gray-100 px-6 py-4 space-y-2 shadow-lg">
                    <a
                        v-for="nav in navItems"
                        :key="nav.id"
                        :href="`#${nav.id}`"
                        @click.prevent="scrollToSection(nav.id); mobileMenuOpen = false"
                        :class="[
                            'block px-3.5 py-2.5 rounded-xl text-sm font-semibold transition-colors',
                            activeSection === nav.id ? 'bg-[#1B6B4A]/10 text-[#1B6B4A]' : 'text-gray-700 hover:bg-gray-50'
                        ]"
                    >
                        {{ nav.label }}
                    </a>
                    <div class="pt-3 border-t border-gray-100 flex flex-col gap-2">
                        <Link href="/login" class="w-full text-center px-4 py-2.5 rounded-xl border border-gray-300 text-sm font-semibold text-gray-800">
                            Connexion
                        </Link>
                        <Link href="/demarrer" class="w-full text-center px-4 py-2.5 rounded-xl bg-[#1B6B4A] text-white text-sm font-semibold">
                            Créer une association
                        </Link>
                    </div>
                </div>
            </Transition>
        </header>

        <!-- 2. Hero Section -->
        <section id="accueil" class="relative pt-14 pb-24 overflow-hidden">
            <!-- Décors animés d'arrière-plan -->
            <div class="absolute -top-24 -right-24 w-96 h-96 bg-[#1B6B4A]/10 rounded-full blur-3xl pointer-events-none animate-pulse-slow"></div>
            <div class="absolute bottom-0 -left-24 w-80 h-80 bg-emerald-400/10 rounded-full blur-3xl pointer-events-none"></div>

            <div class="max-w-7xl mx-auto px-6 relative z-10">
                <div class="grid lg:grid-cols-2 gap-12 items-center">
                    <div class="reveal-item is-visible">
                        <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold uppercase tracking-wider mb-6">
                            <Sparkles class="w-3.5 h-3.5" />
                            <span>Plateforme Multi-Associations</span>
                            <span class="w-1.5 h-1.5 rounded-full bg-[#1B6B4A] animate-ping"></span>
                        </div>
                        <h1 class="text-4xl sm:text-5xl lg:text-6xl font-black text-gray-900 leading-tight mb-6">
                            Gérez vos tontines et associations <span class="text-[#1B6B4A]">en toute sérénité</span>.
                        </h1>
                        <p class="text-lg text-gray-600 mb-8 leading-relaxed">
                            Fini les cahiers et les calculs manuels. GestTontine offre à chaque association son espace privatif sécurisé avec vérification documentaire OCR, gestion multi-associations par compte unique, MFA, paiements en ligne et suivi des cautions.
                        </p>
                        <div class="flex flex-wrap gap-4 mb-10">
                            <Link
                                href="/demarrer"
                                class="px-7 py-3.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-base transition-all shadow-lg shadow-[#1B6B4A]/30 flex items-center gap-2 hover:-translate-y-0.5"
                            >
                                <span>Démarrer maintenant</span>
                                <ArrowRight class="w-5 h-5" />
                            </Link>
                            <a
                                href="#fonctionnalites"
                                @click.prevent="scrollToSection('fonctionnalites')"
                                class="px-7 py-3.5 rounded-xl border border-gray-300 bg-white hover:bg-gray-50 text-gray-800 font-bold text-base transition-all shadow-sm flex items-center gap-2 cursor-pointer"
                            >
                                <PlayCircle class="w-5 h-5 text-[#1B6B4A]" />
                                <span>Découvrir la plateforme</span>
                            </a>
                        </div>

                        <!-- Chiffres clés animés -->
                        <div class="grid grid-cols-3 gap-4 pt-6 border-t border-gray-200/80">
                            <div>
                                <p class="text-2xl sm:text-3xl font-black text-[#1B6B4A]">{{ animatedStats.isolation }}%</p>
                                <p class="text-xs text-gray-600 font-medium mt-0.5">Données isolées par association</p>
                            </div>
                            <div>
                                <p class="text-2xl sm:text-3xl font-black text-[#1B6B4A]">{{ animatedStats.steps }} min</p>
                                <p class="text-xs text-gray-600 font-medium mt-0.5">Pour lancer votre espace</p>
                            </div>
                            <div>
                                <p class="text-2xl sm:text-3xl font-black text-[#1B6B4A]">24/7</p>
                                <p class="text-xs text-gray-600 font-medium mt-0.5">Portail membre & paiements</p>
                            </div>
                        </div>
                    </div>

                    <!-- Visuel Hero avec image + carte flottante interactive -->
                    <div class="relative reveal-item is-visible">
                        <div class="relative rounded-3xl overflow-hidden shadow-2xl border-4 border-white bg-white group">
                            <img
                                src="/images/landing/hero-tontine.jpg"
                                alt="Collaboration et gestion digitale de tontine sur GestTontine"
                                class="w-full h-[420px] sm:h-[460px] object-cover transition-transform duration-700 group-hover:scale-105"
                            />
                            <div class="absolute inset-0 bg-gradient-to-t from-black/55 via-transparent to-transparent"></div>

                            <!-- Carte flottante en bas de l'image -->
                            <div class="absolute bottom-4 left-4 right-4 bg-white/95 backdrop-blur-md rounded-2xl p-4 shadow-xl border border-white/60 flex items-center justify-between gap-4 animate-float">
                                <div class="flex items-center gap-3">
                                    <div class="w-11 h-11 rounded-xl bg-[#1B6B4A] text-white flex items-center justify-center shrink-0 shadow-sm">
                                        <TrendingUp class="w-5 h-5" />
                                    </div>
                                    <div>
                                        <p class="text-xs text-gray-500 font-semibold">Cycle Tontine Mensuel</p>
                                        <p class="text-sm sm:text-base font-black text-gray-900">500 000 FCFA · 10/10 à jour</p>
                                    </div>
                                </div>
                                <span class="px-3 py-1 rounded-full bg-emerald-100 text-[#1B6B4A] text-xs font-bold shrink-0">
                                    En cours
                                </span>
                            </div>
                        </div>

                        <!-- Badge flottant en haut à droite -->
                        <div class="hidden sm:flex items-center gap-2.5 absolute -top-4 -right-4 bg-white rounded-2xl px-4 py-3 shadow-xl border border-gray-100">
                            <span class="w-3 h-3 rounded-full bg-emerald-500 animate-pulse"></span>
                            <div class="text-xs">
                                <p class="font-black text-gray-900">Cautions & Tours</p>
                                <p class="text-gray-500">Suivi en temps réel</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- 3. Fonctionnalités Section (Interactive Tabs + Visuels) -->
        <section id="fonctionnalites" class="py-24 bg-white border-y border-gray-200">
            <div class="max-w-7xl mx-auto px-6">
                <div class="text-center max-w-2xl mx-auto mb-12 reveal-on-scroll">
                    <span class="inline-block px-3 py-1 rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold uppercase tracking-wider mb-3">
                        Fonctionnalités clés
                    </span>
                    <h2 class="text-3xl sm:text-4xl font-black text-gray-900 mb-4">
                        Une suite complète taillée pour les tontines modernes
                    </h2>
                    <p class="text-gray-600">
                        Explorez nos modules interactifs conçus pour simplifier la vie des gestionnaires, trésoriers et membres.
                    </p>
                </div>

                <!-- Sélecteur d'onglets interactif -->
                <div class="flex flex-wrap justify-center gap-3 mb-12 reveal-on-scroll">
                    <button
                        v-for="(tab, idx) in featureTabs"
                        :key="tab.id"
                        type="button"
                        @click="activeFeatureIndex = idx"
                        :class="[
                            'px-5 py-3 rounded-2xl text-sm font-bold transition-all flex items-center gap-2 cursor-pointer border',
                            activeFeatureIndex === idx
                                ? 'bg-[#1B6B4A] text-white border-[#1B6B4A] shadow-lg shadow-[#1B6B4A]/20 -translate-y-0.5'
                                : 'bg-[#F5F5F0] text-gray-700 border-gray-200 hover:border-[#1B6B4A]/40 hover:text-[#1B6B4A]'
                        ]"
                    >
                        <component :is="tab.icon" class="w-4 h-4" />
                        <span>{{ tab.title }}</span>
                    </button>
                </div>

                <!-- Panneau interactif avec transition fluide -->
                <div class="bg-[#F5F5F0] rounded-3xl border border-gray-200 p-6 sm:p-10 mb-14 reveal-on-scroll">
                    <Transition name="fade-slide" mode="out-in">
                        <div :key="activeFeature.id" class="grid lg:grid-cols-2 gap-10 items-center">
                            <div class="rounded-2xl overflow-hidden shadow-xl border-2 border-white bg-white">
                                <img
                                    :src="activeFeature.image"
                                    :alt="activeFeature.title"
                                    class="w-full h-72 sm:h-80 object-cover"
                                />
                            </div>

                            <div class="space-y-5">
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold">
                                    {{ activeFeature.badge }}
                                </span>
                                <h3 class="text-2xl sm:text-3xl font-black text-gray-900">
                                    {{ activeFeature.heading }}
                                </h3>
                                <p class="text-gray-600 leading-relaxed">
                                    {{ activeFeature.description }}
                                </p>
                                <ul class="space-y-3">
                                    <li
                                        v-for="(point, pIdx) in activeFeature.points"
                                        :key="pIdx"
                                        class="flex items-start gap-3 text-sm text-gray-800"
                                    >
                                        <CheckCircle2 class="w-5 h-5 text-[#1B6B4A] shrink-0 mt-0.5" />
                                        <span>{{ point }}</span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </Transition>
                </div>

                <!-- 3 Cartes synthétiques -->
                <div class="grid md:grid-cols-3 gap-8">
                    <div
                        v-for="(card, cIdx) in featureCards"
                        :key="cIdx"
                        class="reveal-on-scroll p-8 rounded-2xl bg-[#F5F5F0] border border-gray-200 hover:border-[#1B6B4A]/50 hover:shadow-lg hover:-translate-y-1 transition-all duration-300"
                        :style="{ transitionDelay: `${cIdx * 90}ms` }"
                    >
                        <div class="w-12 h-12 rounded-xl bg-[#1B6B4A] text-white flex items-center justify-center mb-6 shadow-sm">
                            <component :is="card.icon" class="w-6 h-6" />
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 mb-2">{{ card.title }}</h3>
                        <p class="text-gray-600 text-sm leading-relaxed">{{ card.description }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- 4. Nos Abonnements -->
        <section id="abonnements" class="py-24 bg-[#F5F5F0]">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center max-w-2xl mx-auto mb-14 reveal-on-scroll">
                    <span class="inline-block px-3 py-1 rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold uppercase tracking-wider mb-3">Tarifs</span>
                    <h2 class="text-3xl sm:text-4xl font-black text-gray-900 mb-4">Nos abonnements</h2>
                    <p class="text-gray-600 text-base">Choisissez votre formule, réglez en ligne et recevez immédiatement votre clé d'accès par email pour créer votre association.</p>
                </div>

                <div v-if="abonnements && abonnements.length" class="grid grid-cols-1 md:grid-cols-3 gap-8">
                    <div
                        v-for="(pack, idx) in abonnements"
                        :key="pack.id"
                        :class="[
                            'reveal-on-scroll bg-white rounded-3xl border shadow-sm hover:shadow-2xl hover:-translate-y-1.5 transition-all duration-300 p-8 flex flex-col justify-between relative',
                            idx === 1 ? 'border-[#1B6B4A] ring-2 ring-[#1B6B4A]/15' : 'border-gray-200'
                        ]"
                        :style="{ transitionDelay: `${idx * 100}ms` }"
                    >
                        <span
                            v-if="idx === 1"
                            class="absolute -top-3.5 left-1/2 -translate-x-1/2 px-4 py-1 rounded-full bg-[#1B6B4A] text-white text-xs font-bold shadow-md"
                        >
                            Le plus populaire
                        </span>

                        <div>
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-xl font-extrabold text-gray-900">{{ pack.nom }}</h3>
                                <span class="px-3 py-1 rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold">
                                    {{ pack.duree_mois }} mois
                                </span>
                            </div>
                            <p class="text-sm text-gray-600 mb-6 min-h-[3rem]">{{ pack.description }}</p>

                            <div class="mb-6 pb-6 border-b border-gray-100">
                                <div class="flex items-baseline gap-1">
                                    <span class="text-4xl font-extrabold text-[#1B6B4A]">{{ formatMontant(pack.montant) }}</span>
                                    <span class="text-sm font-semibold text-gray-500">FCFA</span>
                                </div>
                                <p class="text-xs text-gray-500 mt-1">Pour {{ pack.duree_mois }} mois d'accès complet</p>
                            </div>

                            <ul class="space-y-3 text-sm text-gray-700 mb-8">
                                <li class="flex items-center gap-2.5">
                                    <Check class="w-4 h-4 text-[#1B6B4A] shrink-0" />
                                    <span>Frais de gestion : <strong>{{ formatMontant(pack.frais_gestion_cycle) }} FCFA</strong> / cycle</span>
                                </li>
                                <li class="flex items-center gap-2.5">
                                    <Check class="w-4 h-4 text-[#1B6B4A] shrink-0" />
                                    <span>Clé d'accès envoyée par email</span>
                                </li>
                                <li class="flex items-center gap-2.5">
                                    <Check class="w-4 h-4 text-[#1B6B4A] shrink-0" />
                                    <span>Cycles, cautions & paiements illimités</span>
                                </li>
                            </ul>
                        </div>

                        <button
                            type="button"
                            @click="openSubscribeModal(pack)"
                            class="w-full py-3.5 px-4 rounded-xl bg-[#1B6B4A] hover:bg-[#145238] text-white font-bold text-sm transition-colors shadow-sm cursor-pointer"
                        >
                            Souscrire
                        </button>
                    </div>
                </div>
                <div v-else class="text-center text-gray-500 py-8">
                    Aucun abonnement disponible pour le moment.
                </div>
            </div>
        </section>

        <!-- 5. Comment ça marche (Stepper interactif 4 étapes) -->
        <section id="comment-ca-marche" class="py-24 bg-white border-t border-gray-200">
            <div class="max-w-7xl mx-auto px-6">
                <div class="text-center max-w-2xl mx-auto mb-14 reveal-on-scroll">
                    <span class="inline-block px-3 py-1 rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold uppercase tracking-wider mb-3">
                        Démarrage rapide
                    </span>
                    <h2 class="text-3xl sm:text-4xl font-black text-gray-900 mb-4">
                        Créer votre tontine en 4 étapes simples
                    </h2>
                    <p class="text-gray-600">
                        Cliquez sur chaque étape pour découvrir comment lancer votre association en quelques minutes.
                    </p>
                </div>

                <div class="grid md:grid-cols-4 gap-5 mb-8 reveal-on-scroll">
                    <button
                        v-for="(step, sIdx) in workflowSteps"
                        :key="step.num"
                        type="button"
                        @click="activeStep = sIdx"
                        :class="[
                            'text-left p-6 rounded-2xl border relative transition-all duration-300 cursor-pointer',
                            activeStep === sIdx
                                ? 'bg-[#1B6B4A] text-white border-[#1B6B4A] shadow-xl -translate-y-1'
                                : 'bg-[#F5F5F0] text-gray-900 border-gray-200 hover:border-[#1B6B4A]/50'
                        ]"
                    >
                        <span
                            :class="[
                                'text-4xl font-black absolute top-5 right-5 transition-colors',
                                activeStep === sIdx ? 'text-white/20' : 'text-[#1B6B4A]/20'
                            ]"
                        >
                            {{ step.num }}
                        </span>
                        <h4 class="text-base font-bold mb-2 pr-8">{{ step.title }}</h4>
                        <p :class="['text-xs leading-relaxed', activeStep === sIdx ? 'text-white/90' : 'text-gray-600']">
                            {{ step.summary }}
                        </p>
                    </button>
                </div>

                <!-- Détail dynamique de l'étape active -->
                <div class="bg-[#F5F5F0] rounded-2xl border border-gray-200 p-6 sm:p-8 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 reveal-on-scroll">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-[#1B6B4A]">
                            Étape {{ workflowSteps[activeStep].num }} · Aperçu
                        </p>
                        <p class="text-base font-bold text-gray-900 mt-1">{{ workflowSteps[activeStep].detail }}</p>
                    </div>
                    <Link
                        href="/demarrer"
                        class="px-5 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white text-sm font-bold transition-colors shrink-0 inline-flex items-center gap-2"
                    >
                        <span>Lancer maintenant</span>
                        <ArrowRight class="w-4 h-4" />
                    </Link>
                </div>
            </div>
        </section>

        <!-- 6. FAQ Interactive -->
        <section class="py-20 bg-[#F5F5F0] border-t border-gray-200">
            <div class="max-w-4xl mx-auto px-6">
                <div class="text-center mb-12 reveal-on-scroll">
                    <h2 class="text-3xl font-black text-gray-900 mb-3">Questions fréquentes</h2>
                    <p class="text-gray-600 text-sm">Tout ce que vous devez savoir avant de créer votre espace association.</p>
                </div>

                <div class="space-y-3 reveal-on-scroll">
                    <div
                        v-for="(faq, fIdx) in faqs"
                        :key="fIdx"
                        class="bg-white rounded-2xl border border-gray-200 overflow-hidden transition-all"
                    >
                        <button
                            type="button"
                            @click="openFaq = openFaq === fIdx ? null : fIdx"
                            class="w-full px-6 py-4 text-left flex items-center justify-between gap-4 cursor-pointer hover:bg-gray-50/70 transition-colors"
                        >
                            <span class="font-bold text-sm sm:text-base text-gray-900">{{ faq.question }}</span>
                            <ChevronDown
                                :class="['w-5 h-5 text-[#1B6B4A] shrink-0 transition-transform duration-200', openFaq === fIdx ? 'rotate-180' : '']"
                            />
                        </button>
                        <div v-if="openFaq === fIdx" class="px-6 pb-5 text-sm text-gray-600 leading-relaxed border-t border-gray-100 pt-3">
                            {{ faq.answer }}
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Modal Souscription -->
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
            <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-6 sm:p-8 relative">
                <button
                    type="button"
                    @click="closeModal"
                    class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 cursor-pointer"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>

                <div class="mb-6">
                    <span class="inline-block px-2.5 py-0.5 rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold mb-2">Souscription</span>
                    <h3 class="text-xl font-extrabold text-gray-900">{{ selectedPack?.nom }}</h3>
                    <p class="text-sm text-gray-600 mt-1">
                        Montant à payer : <strong class="text-[#1B6B4A]">{{ formatMontant(selectedPack?.montant) }} FCFA</strong>
                        ({{ selectedPack?.duree_mois }} mois)
                    </p>
                </div>

                <div v-if="subscribeError" class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">
                    {{ subscribeError }}
                </div>

                <form @submit.prevent="submitSubscription" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Nom *</label>
                            <input v-model="form.nom" type="text" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" placeholder="Ex: Dupont" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Prénom *</label>
                            <input v-model="form.prenom" type="text" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" placeholder="Ex: Jean" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Email *</label>
                        <input v-model="form.email" type="email" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" placeholder="jean.dupont@email.com" />
                        <p class="text-[11px] text-gray-500 mt-1">Votre clé d'accès sera envoyée à cette adresse.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Téléphone *</label>
                        <input v-model="form.telephone" type="text" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]" placeholder="+237 6XX XXX XXX" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Moyen de paiement *</label>
                        <select
                            v-model="form.moyen_paiement_id"
                            required
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-[#1B6B4A] focus:ring-1 focus:ring-[#1B6B4A]"
                        >
                            <option v-if="!moyensPaiement.length" value="" disabled>S&eacute;lectionner un moyen de paiement</option>
                            <option v-for="moyen in moyensPaiement" :key="moyen.id" :value="moyen.id">
                                {{ moyen.nom_paiement }}
                            </option>
                        </select>
                        <p class="text-[11px] text-gray-500 mt-1">Choisissez le moyen avec lequel vous allez payer votre abonnement.</p>
                    </div>

                    <div class="pt-2 flex items-center justify-end gap-3">
                        <button type="button" @click="closeModal" class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">
                            Annuler
                        </button>
                        <button type="submit" :disabled="submitting" class="px-5 py-2.5 rounded-lg bg-[#1B6B4A] hover:bg-[#145238] text-white text-sm font-bold disabled:opacity-50 cursor-pointer">
                            {{ submitting ? 'Redirection...' : 'Procéder au paiement' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 7. Contact Section -->
        <section id="contact" class="py-20 bg-gray-900 text-white">
            <div class="max-w-7xl mx-auto px-6 text-center reveal-on-scroll">
                <h2 class="text-3xl font-black mb-4">Besoin d'une clé d'accès ou d'un accompagnement ?</h2>
                <p class="text-gray-400 max-w-xl mx-auto mb-8">
                    Contactez notre équipe pour obtenir votre clé d'accès entreprise ou pour toute question relative à l'intégration de votre association.
                </p>
                <div class="inline-flex items-center gap-3 px-6 py-3 rounded-xl bg-white/10 text-white text-sm font-semibold">
                    <span>Email support :</span>
                    <a href="mailto:contact@gesttontine.com" class="text-[#3edc99] hover:underline">contact@gesttontine.com</a>
                </div>
            </div>
        </section>

        <!-- Footer -->
        <footer class="mt-auto py-8 bg-black text-gray-500 text-xs text-center border-t border-gray-800">
            <p>© 2026 GestTontine Platform. Tous droits réservés.</p>
        </footer>

        <!-- Bouton retour en haut -->
        <Transition name="fade-slide">
            <button
                v-if="showScrollTop"
                type="button"
                @click="scrollToSection('accueil')"
                class="fixed bottom-6 right-6 z-40 w-11 h-11 rounded-full bg-[#1B6B4A] hover:bg-[#145338] text-white shadow-xl flex items-center justify-center transition-transform hover:scale-110 cursor-pointer"
                title="Retour en haut"
            >
                <ArrowUp class="w-5 h-5" />
            </button>
        </Transition>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import {
    ArrowRight,
    ArrowUp,
    Building2,
    Check,
    CheckCircle2,
    ChevronDown,
    Menu,
    PlayCircle,
    ShieldCheck,
    Sparkles,
    TrendingUp,
    Users,
    Wallet,
    X,
} from 'lucide-vue-next'

const props = defineProps({
    stats: Object,
    abonnements: {
        type: Array,
        default: () => [],
    },
    moyensPaiement: {
        type: Array,
        default: () => [],
    },
})

const page = usePage()
const appName = computed(() => page.props.appName || 'GestTontine')
const appLogo = computed(() => page.props.appLogo || null)

const navItems = [
    { id: 'accueil', label: 'Accueil' },
    { id: 'fonctionnalites', label: 'Fonctionnalités' },
    { id: 'abonnements', label: 'Abonnements' },
    { id: 'comment-ca-marche', label: 'Comment ça marche' },
    { id: 'contact', label: 'Contact' },
]

const activeSection = ref('accueil')
const isScrolled = ref(false)
const scrollProgress = ref(0)
const showScrollTop = ref(false)
const mobileMenuOpen = ref(false)

const animatedStats = ref({
    isolation: 0,
    steps: 0,
})

const activeFeatureIndex = ref(0)
const featureTabs = [
    {
        id: 'cycles',
        title: 'Cycles & Cautions',
        icon: Wallet,
        image: '/images/landing/feature-cycles.jpg',
        badge: 'Automatisation & Sécurité',
        heading: 'Des cycles fiables protégés par des cautions',
        description: 'Planifiez vos tours automatiquement selon votre périodicité, suivez les cotisations à la trace et sécurisez chaque tour grâce au fonds de garantie caution.',
        points: [
            'Paiements en espèces ou en ligne (CinetPay), sur 1 tour, plusieurs tours ou tout le cycle',
            'Relance rapide des cycles terminés avec conservation de l\'historique',
            'Restitution automatique des soldes de caution en fin de cycle ou retrait',
        ],
    },
    {
        id: 'portal',
        title: 'Portail & Multi-Associations',
        icon: Users,
        image: '/images/landing/feature-portal.jpg',
        badge: 'Compte Unique & Transparence',
        heading: 'Un seul compte pour toutes vos associations',
        description: 'Chaque membre rattache volontairement ses différentes associations grâce à un code dynamique temporaire, choisit son espace à la connexion et suit ses cotisations et reçus en direct.',
        points: [
            'Rattachement sécurisé par code à usage unique et bascule sans déconnexion',
            'Fiches membres indépendantes par association avec téléphones internationaux et pays',
            'Consultation des reçus, pénalités, cautions et de la charte en toute transparence',
        ],
    },
    {
        id: 'isolation',
        title: 'Sécurité & Vérification OCR',
        icon: ShieldCheck,
        image: '/images/landing/hero-tontine.jpg',
        badge: 'Sécurité Renforcée',
        heading: 'Identités vérifiées, accès MFA et rôles granulaires',
        description: 'Contrôlez les pièces d\'identité (recto/verso) par OCR avant l\'inscription d\'un membre, protégez les comptes par double validation e-mail et déléguez précisément les droits.',
        points: [
            'Vérification documentaire OCR multilingue (CNI, passeport, permis, carte de résident)',
            'Authentification sécurisée avec mot de passe temporaire et confirmation MFA par e-mail',
            'Gouvernance hiérarchique claire : Gestionnaire local, Administrateur Plateforme et Super Admin',
        ],
    },
]

const activeFeature = computed(() => featureTabs[activeFeatureIndex.value])

const featureCards = [
    {
        icon: Building2,
        title: 'Multi-Associations & Isolation',
        description: 'Un même membre peut appartenir à plusieurs associations avec un seul compte, tout en gardant chaque fiche et donnée financière strictement isolée.',
    },
    {
        icon: ShieldCheck,
        title: 'OCR & Sécurité MFA',
        description: 'Vérification des pièces d\'identité par OCR à l\'inscription, mots de passe temporaires obligatoires et double validation par e-mail.',
    },
    {
        icon: Users,
        title: 'Rôles & Portail Membre',
        description: 'Gestion granulaire des droits par le gestionnaire et portail personnel clair pour suivre cycles, cotisations, pénalités et cautions.',
    },
]

const activeStep = ref(0)
const workflowSteps = [
    {
        num: '01',
        title: 'Abonnement',
        summary: 'Choisissez la formule adaptée à votre association et recevez votre clé d\'accès par email.',
        detail: 'La souscription en ligne génère et envoie automatiquement votre clé d\'activation.',
    },
    {
        num: '02',
        title: 'Clé & Association',
        summary: 'Entrez votre clé d\'accès et renseignez les informations de votre association.',
        detail: 'Votre espace privatif est créé et lié directement à votre abonnement actif.',
    },
    {
        num: '03',
        title: 'Gestionnaire',
        summary: 'Créez le compte du premier gestionnaire avec un mot de passe haute sécurité.',
        detail: 'Le rôle Gestionnaire est attribué automatiquement pour piloter votre association.',
    },
    {
        num: '04',
        title: 'Documents',
        summary: 'Ajoutez votre charte ou organigramme (optionnel) et démarrez immédiatement.',
        detail: 'Vos membres retrouvent ces documents officiels dès leur première connexion.',
    },
]

const openFaq = ref(0)
const faqs = [
    {
        question: 'Comment obtenir une clé d\'accès pour créer mon association ?',
        answer: 'Cliquez sur « Démarrer maintenant » pour choisir votre abonnement, réglez en ligne en toute sécurité et recevez immédiatement votre clé d\'activation par email.',
    },
    {
        question: 'Les données de mon association sont-elles visibles par d\'autres associations ?',
        answer: 'Non. Chaque association dispose d\'un espace strictement isolé : membres, utilisateurs, rôles, cycles, cautions et paiements sont cloisonnés par association.',
    },
    {
        question: 'Mes membres peuvent-ils payer aussi bien en espèces qu\'en ligne ?',
        answer: 'Oui. Les paiements en ligne (via CinetPay) sont disponibles depuis le portail membre, et les paiements manuels/en espèces peuvent être enregistrés par les gestionnaires et trésoriers.',
    },
    {
        question: 'Un membre peut-il appartenir à plusieurs associations avec un seul compte ?',
        answer: 'Oui. Chaque association conserve sa propre fiche membre indépendante, et le membre rattache volontairement ses associations via un code temporaire dans « Mes associations ».',
    },
]

const showModal = ref(false)
const selectedPack = ref(null)
const submitting = ref(false)
const subscribeError = ref('')

const form = ref({
    nom: '',
    prenom: '',
    email: '',
    telephone: '',
    moyen_paiement_id: null,
})
form.value.moyen_paiement_id = props.moyensPaiement?.[0]?.id ?? null

function formatMontant(val) {
    return Number(val || 0).toLocaleString('fr-FR')
}

function scrollToSection(id) {
    const el = document.getElementById(id)
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' })
    }
}

function openSubscribeModal(pack) {
    selectedPack.value = pack
    subscribeError.value = ''
    showModal.value = true
}

function closeModal() {
    showModal.value = false
    selectedPack.value = null
    subscribeError.value = ''
}

async function submitSubscription() {
    if (!selectedPack.value || submitting.value) return
    submitting.value = true
    subscribeError.value = ''

    try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        const response = await fetch('/abonnements/souscrire', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                abonnement_id: selectedPack.value.id,
                moyen_paiement_id: form.value.moyen_paiement_id,
                nom: form.value.nom,
                prenom: form.value.prenom,
                email: form.value.email,
                telephone: form.value.telephone,
            }),
        })

        const data = await response.json()
        if (!response.ok || !data.success) {
            subscribeError.value = data.message || 'Une erreur est survenue lors de la souscription.'
            return
        }

        if (data.main_en_main) {
            showModal.value = false
            window.location.href = `/abonnements/resultat/${data.reference}`
            return
        }
        if (data.payment_url) {
            window.location.href = data.payment_url
        } else {
            subscribeError.value = 'URL de paiement introuvable.'
        }
    } catch (err) {
        subscribeError.value = 'Erreur réseau lors de la connexion au service de paiement.'
    } finally {
        submitting.value = false
    }
}

let sectionObserver = null
let revealObserver = null
let stepTimer = null

function handleScroll() {
    const scrollTop = window.scrollY || document.documentElement.scrollTop
    const docHeight = document.documentElement.scrollHeight - document.documentElement.clientHeight
    isScrolled.value = scrollTop > 20
    showScrollTop.value = scrollTop > 450
    scrollProgress.value = docHeight > 0 ? Math.min(100, Math.round((scrollTop / docHeight) * 100)) : 0
}

function animateCounters() {
    const duration = 900
    const start = performance.now()
    function tick(now) {
        const progress = Math.min(1, (now - start) / duration)
        const eased = 1 - Math.pow(1 - progress, 3)
        animatedStats.value.isolation = Math.round(100 * eased)
        animatedStats.value.steps = Math.max(1, Math.round(3 * eased))
        if (progress < 1) {
            requestAnimationFrame(tick)
        }
    }
    requestAnimationFrame(tick)
}

onMounted(() => {
    window.addEventListener('scroll', handleScroll, { passive: true })
    handleScroll()
    animateCounters()

    sectionObserver = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    activeSection.value = entry.target.id
                }
            })
        },
        { rootMargin: '-35% 0px -50% 0px' }
    )
    navItems.forEach((item) => {
        const el = document.getElementById(item.id)
        if (el) sectionObserver.observe(el)
    })

    revealObserver = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible')
                    revealObserver.unobserve(entry.target)
                }
            })
        },
        { threshold: 0.12 }
    )
    document.querySelectorAll('.reveal-on-scroll').forEach((el) => revealObserver.observe(el))

    stepTimer = setInterval(() => {
        activeStep.value = (activeStep.value + 1) % workflowSteps.length
    }, 5500)
})

onUnmounted(() => {
    window.removeEventListener('scroll', handleScroll)
    if (sectionObserver) sectionObserver.disconnect()
    if (revealObserver) revealObserver.disconnect()
    if (stepTimer) clearInterval(stepTimer)
})
</script>

<style scoped>
.reveal-on-scroll {
    opacity: 0;
    transform: translateY(24px);
    transition: opacity 0.65s cubic-bezier(0.22, 1, 0.36, 1), transform 0.65s cubic-bezier(0.22, 1, 0.36, 1);
}

.reveal-on-scroll.is-visible {
    opacity: 1;
    transform: translateY(0);
}

.fade-slide-enter-active,
.fade-slide-leave-active {
    transition: opacity 0.28s ease, transform 0.28s ease;
}

.fade-slide-enter-from {
    opacity: 0;
    transform: translateY(10px);
}

.fade-slide-leave-to {
    opacity: 0;
    transform: translateY(-10px);
}

.slide-down-enter-active,
.slide-down-leave-active {
    transition: opacity 0.2s ease, transform 0.2s ease;
}

.slide-down-enter-from,
.slide-down-leave-to {
    opacity: 0;
    transform: translateY(-8px);
}

@keyframes floatSlow {
    0%, 100% {
        transform: translateY(0px);
    }
    50% {
        transform: translateY(-5px);
    }
}

.animate-float {
    animation: floatSlow 4s ease-in-out infinite;
}

@keyframes pulseSlow {
    0%, 100% {
        opacity: 0.6;
        transform: scale(1);
    }
    50% {
        opacity: 0.9;
        transform: scale(1.06);
    }
}

.animate-pulse-slow {
    animation: pulseSlow 6s ease-in-out infinite;
}
</style>
