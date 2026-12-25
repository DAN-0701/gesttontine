<template>
    <div v-if="spaces.length > 0" class="flex items-center gap-2">
        <select
            v-if="spaces.length > 1"
            :value="currentKey"
            @change="onSwitch($event.target.value)"
            class="max-w-[230px] px-2.5 py-1.5 rounded-xl border border-gray-200 bg-gray-50 hover:bg-white text-[11px] font-semibold text-gray-800 focus:outline-none focus:ring-2 focus:ring-[#1B6B4A] cursor-pointer truncate"
            title="Changer d'association ou d'espace sans déconnexion"
        >
            <option
                v-for="s in spaces"
                :key="`${s.association_id}:${s.space}`"
                :value="`${s.association_id}:${s.space}`"
            >
                {{ s.association_nom }} · {{ s.space === 'gestion' ? `Gestion (${s.role_label || 'Gestion'})` : 'Membre' }}
            </option>
        </select>

        <Link
            href="/mes-associations"
            class="hidden sm:inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border border-gray-200 bg-gray-50 hover:bg-[#E8F0EC] hover:border-[#1B6B4A]/40 text-[11px] font-bold text-[#1B6B4A] transition-colors whitespace-nowrap"
            title="Gérer mes associations, code de rattachement et fusion de comptes"
        >
            <span>Mes associations</span>
        </Link>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'

const page = usePage()

const spaces = computed(() => page.props.identitySpaces?.spaces || [])
const activeAssociationId = computed(() => page.props.identitySpaces?.active_association_id)
const activeSpace = computed(() => page.props.identitySpaces?.active_space)

const currentKey = computed(() => {
    if (activeAssociationId.value && activeSpace.value) {
        return `${activeAssociationId.value}:${activeSpace.value}`
    }
    const first = spaces.value[0]
    return first ? `${first.association_id}:${first.space}` : ''
})

function onSwitch(val) {
    if (!val || !val.includes(':')) return
    const [associationId, space] = val.split(':')
    router.post('/mes-associations/selectionner', {
        association_id: Number(associationId),
        space,
    })
}
</script>
