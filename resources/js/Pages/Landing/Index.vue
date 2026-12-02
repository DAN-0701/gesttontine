<template>
    <div class="min-h-screen bg-[#F5F5F0] text-gray-900 font-sans flex flex-col">
        <!-- 1. Navbar -->
        <header class="sticky top-0 z-50 bg-white/90 backdrop-blur-md border-b border-gray-200">
            <div class="max-w-7xl mx-auto px-6 h-20 flex items-center justify-between">
                <!-- Logo -->
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-[#1B6B4A] flex items-center justify-center text-white shadow-md">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <span class="text-2xl font-black text-[#1B6B4A] tracking-tight">GestTontine</span>
                        <span class="text-xs text-gray-500 block font-medium">Plateforme Multi-Associations</span>
                    </div>
                </div>

                <!-- Navigation Links -->
                <nav class="hidden md:flex items-center gap-8 text-sm font-semibold text-gray-700">
                    <a href="#accueil" class="hover:text-[#1B6B4A] transition-colors">Accueil</a>
                    <a href="#fonctionnalites" class="hover:text-[#1B6B4A] transition-colors">Fonctionnalités</a>
                    <a href="#comment-ca-marche" class="hover:text-[#1B6B4A] transition-colors">Comment ça marche</a>
                    <a href="#contact" class="hover:text-[#1B6B4A] transition-colors">Contact</a>
                </nav>

                <!-- Action Buttons -->
                <div class="flex items-center gap-4">
                    <Link
                        href="/login"
                        class="px-5 py-2.5 rounded-xl border border-gray-300 bg-white hover:bg-gray-50 text-gray-800 font-semibold text-sm transition-all shadow-xs"
                    >
                        Connexion
                    </Link>
                    <Link
                        href="/creer-association"
                        class="px-5 py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-semibold text-sm transition-all shadow-md shadow-[#1B6B4A]/20"
                    >
                        Créer une association
                    </Link>
                </div>
            </div>
        </header>

        <!-- 2. Hero Section -->
        <section id="accueil" class="relative pt-16 pb-24 overflow-hidden">
            <div class="max-w-7xl mx-auto px-6">
                <div class="grid lg:grid-cols-2 gap-12 items-center">
                    <div>
                        <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-[#1B6B4A]/10 text-[#1B6B4A] text-xs font-bold uppercase tracking-wider mb-6">
                            <span>Plateforme SaaS v2.0</span>
                            <span class="w-1.5 h-1.5 rounded-full bg-[#1B6B4A]"></span>
                            <span>100% Autonome</span>
                        </div>
                        <h1 class="text-4xl sm:text-5xl lg:text-6xl font-black text-gray-900 leading-tight mb-6">
                            Gérez vos tontines et associations <span class="text-[#1B6B4A]">en toute sérénité</span>.
                        </h1>
                        <p class="text-lg text-gray-600 mb-8 leading-relaxed">
                            Fini les cahiers et les calculs manuels. GestTontine offre à chaque association son espace privatif sécurisé pour administrer ses membres, ses cycles de cotisation, ses paiements anticipés et ses garanties de caution.
                        </p>
                        <div class="flex flex-wrap gap-4">
                            <Link
                                href="/creer-association"
                                class="px-7 py-3.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145338] text-white font-bold text-base transition-all shadow-lg shadow-[#1B6B4A]/30 flex items-center gap-2"
                            >
                                <span>Démarrer maintenant</span>
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                </svg>
                            </Link>
                            <Link
                                href="/login"
                                class="px-7 py-3.5 rounded-xl border border-gray-300 bg-white hover:bg-gray-50 text-gray-800 font-bold text-base transition-all shadow-sm"
                            >
                                Accéder à mon espace
                            </Link>
                        </div>
                    </div>

                    <!-- Right Graphic / Card -->
                    <div class="relative">
                        <div class="bg-gradient-to-tr from-[#1B6B4A] to-[#258a60] rounded-3xl p-8 text-white shadow-2xl relative z-10">
                            <div class="flex items-center justify-between mb-8 pb-4 border-b border-white/20">
                                <div>
                                    <h3 class="text-xl font-bold">Cycle Tontine Mensuel</h3>
                                    <p class="text-white/70 text-xs">Association Les Amis Unis</p>
                                </div>
                                <span class="px-3 py-1 rounded-full bg-white/20 text-xs font-semibold">En cours</span>
                            </div>

                            <div class="grid grid-cols-2 gap-4 mb-6">
                                <div class="bg-white/10 rounded-2xl p-4">
                                    <p class="text-white/70 text-xs">Cotisation / Tour</p>
                                    <p class="text-2xl font-black mt-1">50 000 FCFA</p>
                                </div>
                                <div class="bg-white/10 rounded-2xl p-4">
                                    <p class="text-white/70 text-xs">Cagnotte Globale</p>
                                    <p class="text-2xl font-black mt-1">500 000 FCFA</p>
                                </div>
                            </div>

                            <div class="space-y-3">
                                <div class="flex items-center justify-between text-xs bg-white/10 rounded-xl p-3">
                                    <span>Membres à jour</span>
                                    <span class="font-bold text-emerald-300">9 / 10 membres</span>
                                </div>
                                <div class="flex items-center justify-between text-xs bg-white/10 rounded-xl p-3">
                                    <span>Paiements anticipés</span>
                                    <span class="font-bold text-emerald-300">Activé (1 tour / tout cycle)</span>
                                </div>
                            </div>
                        </div>

                        <!-- Background blur decorative -->
                        <div class="absolute -inset-4 bg-[#1B6B4A]/20 blur-3xl rounded-3xl -z-10"></div>
                    </div>
                </div>
            </div>
        </section>

        <!-- 3. Fonctionnalités Section -->
        <section id="fonctionnalites" class="py-24 bg-white border-y border-gray-200">
            <div class="max-w-7xl mx-auto px-6">
                <div class="text-center max-w-2xl mx-auto mb-16">
                    <h2 class="text-3xl sm:text-4xl font-black text-gray-900 mb-4">
                        Une suite complète taillée pour les tontines modernes
                    </h2>
                    <p class="text-gray-600">
                        Chaque association dispose d'une étanchéité totale de ses données et d'une autonomie de configuration complète.
                    </p>
                </div>

                <div class="grid md:grid-cols-3 gap-8">
                    <!-- Feature 1 -->
                    <div class="p-8 rounded-2xl bg-[#F5F5F0] border border-gray-200 hover:border-[#1B6B4A]/50 transition-all">
                        <div class="w-12 h-12 rounded-xl bg-[#1B6B4A] text-white flex items-center justify-center mb-6">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 mb-2">Isolation Multi-Associations</h3>
                        <p class="text-gray-600 text-sm leading-relaxed">
                            Vos rôles, devises, périodicités et membres sont strictement isolés. Vous gérez votre groupe sans aucune interférence.
                        </p>
                    </div>

                    <!-- Feature 2 -->
                    <div class="p-8 rounded-2xl bg-[#F5F5F0] border border-gray-200 hover:border-[#1B6B4A]/50 transition-all">
                        <div class="w-12 h-12 rounded-xl bg-[#1B6B4A] text-white flex items-center justify-center mb-6">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 mb-2">Paiements Anticipés & Cautions</h3>
                        <p class="text-gray-600 text-sm leading-relaxed">
                            Permettez aux membres de régler 1 tour, plusieurs tours ou tout le cycle d'un coup. Fonds de garantie caution pour sécuriser chaque cycle.
                        </p>
                    </div>

                    <!-- Feature 3 -->
                    <div class="p-8 rounded-2xl bg-[#F5F5F0] border border-gray-200 hover:border-[#1B6B4A]/50 transition-all">
                        <div class="w-12 h-12 rounded-xl bg-[#1B6B4A] text-white flex items-center justify-center mb-6">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 mb-2">Portail Membre Transparent</h3>
                        <p class="text-gray-600 text-sm leading-relaxed">
                            Chaque participant dispose de son espace personnel pour suivre sa position, régler ses cotisations et télécharger la charte.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- 4. Comment ça marche Section -->
        <section id="comment-ca-marche" class="py-24">
            <div class="max-w-7xl mx-auto px-6">
                <div class="text-center max-w-2xl mx-auto mb-16">
                    <h2 class="text-3xl sm:text-4xl font-black text-gray-900 mb-4">
                        Créer votre tontine en 3 étapes simples
                    </h2>
                    <p class="text-gray-600">
                        Munissez-vous de votre clé d'accès fournie par l'entreprise et lancez votre association en moins de 3 minutes.
                    </p>
                </div>

                <div class="grid md:grid-cols-3 gap-8">
                    <div class="bg-white p-8 rounded-2xl border border-gray-200 relative">
                        <span class="text-5xl font-black text-[#1B6B4A]/20 absolute top-6 right-6">01</span>
                        <h4 class="text-lg font-bold text-gray-900 mb-2">Informations Générales</h4>
                        <p class="text-sm text-gray-600">
                            Entrez le nom de votre association, son adresse et validez votre clé d'accès sécurisée.
                        </p>
                    </div>

                    <div class="bg-white p-8 rounded-2xl border border-gray-200 relative">
                        <span class="text-5xl font-black text-[#1B6B4A]/20 absolute top-6 right-6">02</span>
                        <h4 class="text-lg font-bold text-gray-900 mb-2">Compte Administrateur</h4>
                        <p class="text-sm text-gray-600">
                            Créez les identifiants du responsable de l'association avec un mot de passe haute sécurité.
                        </p>
                    </div>

                    <div class="bg-white p-8 rounded-2xl border border-gray-200 relative">
                        <span class="text-5xl font-black text-[#1B6B4A]/20 absolute top-6 right-6">03</span>
                        <h4 class="text-lg font-bold text-gray-900 mb-2">Charte & Documents</h4>
                        <p class="text-sm text-gray-600">
                            Téléversez votre charte ou votre organigramme (optionnel) et commencez à inviter vos membres.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- 5. Contact Section -->
        <section id="contact" class="py-20 bg-gray-900 text-white">
            <div class="max-w-7xl mx-auto px-6 text-center">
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
    </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3'

defineProps({
    stats: Object,
})
</script>
