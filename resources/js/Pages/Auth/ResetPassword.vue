<template>
  <div class="min-h-screen bg-gradient-to-br from-[#F4F8F6] via-white to-[#E8F5F1] flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-xl border border-gray-100 p-8">
      <div class="text-center mb-6">
        <div class="w-14 h-14 mx-auto rounded-2xl bg-[#1B6B4A] text-white flex items-center justify-center font-bold text-xl mb-3">
          GT
        </div>
        <h1 class="text-xl font-bold text-gray-900">Nouveau mot de passe</h1>
        <p class="text-sm text-gray-500 mt-1">
          Choisissez un mot de passe sécurisé pour réinitialiser l’accès à votre compte.
        </p>
      </div>

      <form @submit.prevent="submit" class="space-y-4">
        <div>
          <label class="block text-xs font-semibold text-gray-700 mb-1">Adresse e-mail</label>
          <input
            v-model="form.email"
            type="email"
            required
            autocomplete="email"
            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
          />
          <p v-if="form.errors.email" class="text-xs text-red-600 mt-1">{{ form.errors.email }}</p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-gray-700 mb-1">Nouveau mot de passe</label>
          <input
            v-model="form.password"
            type="password"
            required
            autocomplete="new-password"
            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
          />
          <p class="text-[11px] text-gray-500 mt-1">
            Minimum 10 caractères, majuscule, minuscule, chiffre et caractère spécial.
          </p>
          <p v-if="form.errors.password" class="text-xs text-red-600 mt-1">{{ form.errors.password }}</p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-gray-700 mb-1">Confirmer le mot de passe</label>
          <input
            v-model="form.password_confirmation"
            type="password"
            required
            autocomplete="new-password"
            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#1B6B4A]"
          />
        </div>

        <p v-if="form.errors.token" class="text-xs text-red-600 bg-red-50 border border-red-200 rounded-lg p-2.5">
          {{ form.errors.token }}
        </p>

        <button
          type="submit"
          :disabled="form.processing"
          class="w-full py-2.5 rounded-xl bg-[#1B6B4A] hover:bg-[#145238] text-white font-semibold text-sm transition disabled:opacity-60"
        >
          {{ form.processing ? 'Réinitialisation...' : 'Réinitialiser le mot de passe' }}
        </button>
      </form>

      <div class="mt-6 text-center">
        <a href="/login" class="text-xs font-semibold text-[#1B6B4A] hover:underline">
          Retour à la connexion
        </a>
      </div>
    </div>
  </div>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3'

const props = defineProps({
  token: {
    type: String,
    required: true,
  },
  email: {
    type: String,
    default: '',
  },
})

const form = useForm({
  token: props.token,
  email: props.email,
  password: '',
  password_confirmation: '',
})

function submit() {
  form.post('/reinitialiser-mot-de-passe')
}
</script>
