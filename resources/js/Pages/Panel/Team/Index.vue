<script setup>
import { computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import { readableOn } from '@/contrast'

const props = defineProps({
    members: { type: Array, default: () => [] },
    quota: { type: Object, default: null },
})

const full = computed(() => props.quota?.limit != null && props.quota.remaining === 0)

function toggle(member) {
    if (member.active && !confirm(`Desativar o acesso de "${member.name}"? A pessoa deixa de entrar no painel na hora.`)) {
        return
    }

    router.patch(`/painel/equipe/${member.id}/toggle`, {}, { preserveScroll: true })
}

function avatarColor(member) {
    return member.professional?.color || '#a1a1aa'
}
</script>

<template>
    <Head title="Equipe" />

    <PanelLayout title="Equipe" subtitle="Quem da sua equipe entra no painel">
        <template #actions>
            <Link
                href="/painel/equipe/novo"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors"
            >
                <span class="hidden sm:inline">Novo acesso</span>
                <span class="sm:hidden">Novo</span>
            </Link>
        </template>

        <div
            v-if="quota?.limit != null"
            class="surface-sunken border-0 px-4 sm:px-5 py-3 mb-4 flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-3"
        >
            <p class="text-sm font-bold text-zinc-800 shrink-0">{{ quota.used }} de {{ quota.limit }} pessoas do plano</p>
            <p class="text-xs text-zinc-500 min-w-0">
                {{ quota.professionals }} profissional(is) e {{ quota.reception }} acesso(s) sem profissional.
                {{ full
                    ? 'Limite atingido: ligue o novo acesso a um profissional, que já tem vaga, ou fale com o administrador sobre a troca de plano.'
                    : 'O acesso de um profissional usa a vaga dele; só o acesso sem profissional ocupa vaga própria.' }}
            </p>
        </div>

        <div v-if="members.length" class="space-y-2.5">
            <div
                v-for="member in members"
                :key="member.id"
                class="flex flex-wrap sm:flex-nowrap items-start sm:items-center gap-x-3 gap-y-2 sm:gap-4 surface-row px-4 sm:px-5 py-4"
            >
                <div
                    class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl flex items-center justify-center font-bold shrink-0"
                    :style="{ backgroundColor: avatarColor(member), color: readableOn(avatarColor(member)) }"
                >
                    {{ member.name.charAt(0).toUpperCase() }}
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-x-2 gap-y-1 flex-wrap">
                        <p class="font-semibold text-zinc-800 break-words min-w-0">{{ member.name }}</p>
                        <StatusBadge :label="member.active ? 'Ativo' : 'Desativado'" :color="member.active ? 'green' : 'zinc'" />
                    </div>
                    <p v-if="member.email" class="text-xs text-zinc-500 break-all mt-0.5">{{ member.email }}</p>
                    <p v-if="member.phone" class="text-xs text-zinc-500">{{ member.phone }}</p>
                    <p class="text-xs text-zinc-400 break-words">
                        <template v-if="member.professional">
                            Vê só a agenda de {{ member.professional.name }}
                            <span v-if="member.professional.removed"> (profissional removido)</span>
                        </template>
                        <template v-else>Vê a agenda inteira</template>
                    </p>
                </div>

                <div class="w-full sm:w-auto flex items-center justify-end gap-1 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                    <button
                        type="button"
                        @click="toggle(member)"
                        :title="member.active ? 'Desativar acesso' : 'Reativar acesso'"
                        class="p-2 rounded-lg text-zinc-400 brand-hover transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18.36 6.64A9 9 0 1 1 5.64 6.64M12 2v10" />
                        </svg>
                    </button>
                    <Link
                        :href="`/painel/equipe/${member.id}/editar`"
                        title="Editar acesso"
                        class="p-2 rounded-lg text-zinc-400 brand-hover transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m16.9 3.9 3.2 3.2L8 19.2l-4.2 1 1-4.2L16.9 3.9Z" />
                        </svg>
                    </Link>
                </div>
            </div>
        </div>

        <EmptyState
            v-else
            title="Ninguém da equipe tem acesso ainda"
            description="Crie um login para cada pessoa. Quem estiver ligado a um profissional vê só a própria agenda."
        >
            <template #action>
                <Link
                    href="/painel/equipe/novo"
                    class="inline-flex items-center gap-2 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors"
                >
                    Criar Primeiro Acesso
                </Link>
            </template>
        </EmptyState>
    </PanelLayout>
</template>
