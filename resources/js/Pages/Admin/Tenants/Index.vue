<script setup>
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import { ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import axios from 'axios'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import { readableOn } from '@/contrast'

const props = defineProps({
    tenants: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    metrics: { type: Object, default: null },
    isSeller: { type: Boolean, default: false },
})

const search = ref(props.filters.search || '')
const status = ref(props.filters.status || '')

let timer = null

watch([search, status], () => {
    clearTimeout(timer)
    timer = setTimeout(() => {
        router.get('/admin/tenants', { search: search.value || undefined, status: status.value || undefined }, {
            preserveState: true,
            replace: true,
        })
    }, 300)
})

const tabs = [
    { value: '', label: 'Todos', key: 'tenants' },
    { value: 'ativos', label: 'Ativos', key: 'active' },
    { value: 'inativos', label: 'Inativos', key: 'inactive' },
]

async function enterPanel(tenant) {
    if (!confirm(`Entrar no painel de "${tenant.name}"? Você vai agir no nome do cliente, e isso fica registrado.`)) {
        return
    }

    // Pede o link por axios, que manda o X-XSRF-TOKEN lido do cookie — sempre atual,
    // ao contrário da <meta> da página, que não acompanha navegação de SPA. E navega
    // na mão, porque a resposta leva para outra origem e XHR nao atravessa origem.
    try {
        const { data } = await axios.post(`/admin/clientes/${tenant.id}/entrar`)
        window.location.assign(data.url)
    } catch (error) {
        alert(error?.response?.data?.error || 'Não deu para entrar no painel deste cliente.')
    }
}

function toggle(tenant) {
    const acao = tenant.active ? 'inativar' : 'ativar'

    if (props.isSeller && !confirm(`Pedir para ${acao} o cliente "${tenant.name}"? A mudança só acontece depois da aprovação.`)) {
        return
    }

    router.patch(`/admin/tenants/${tenant.id}/toggle`, {}, { preserveScroll: true })
}

function destroy(tenant) {
    const pergunta = props.isSeller
        ? `Pedir a exclusão do cliente "${tenant.name}"? Nada é removido até a aprovação.`
        : `Remover o cliente "${tenant.name}"? Os agendamentos dele deixarão de ser acessíveis.`

    if (!confirm(pergunta)) {
        return
    }

    router.delete(`/admin/tenants/${tenant.id}`, { preserveScroll: true })
}
</script>

<template>
    <Head title="Clientes" />

    <AdminLayout title="Clientes" subtitle="Cadastre, edite e inative as agendas da plataforma">
        <template #actions>
            <Link
                href="/admin/tenants/create"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-full transition-colors"
            >
                <span class="hidden sm:inline">Novo cliente</span>
                <span class="sm:hidden">Novo</span>
            </Link>
        </template>

        <div class="flex flex-col sm:flex-row gap-3 mb-6">
            <HorizontalScroll class="w-full sm:w-fit" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
                <button
                    v-for="tab in tabs"
                    :key="tab.value"
                    type="button"
                    @click="status = tab.value"
                    class="shrink-0 flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-full transition-all"
                    :class="status === tab.value ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                >
                    {{ tab.label }}
                    <span
                        v-if="metrics"
                        class="px-1.5 py-0.5 rounded-md text-xs font-bold"
                        :class="status === tab.value ? 'bg-teal-100 text-teal-700' : 'bg-zinc-200 text-zinc-500'"
                    >
                        {{ metrics[tab.key] ?? 0 }}
                    </span>
                </button>
            </HorizontalScroll>

            <input
                v-model="search"
                type="search"
                aria-label="Buscar por nome, subdomínio ou e-mail"
                placeholder="Buscar por nome, subdomínio ou e-mail"
                class="sm:ml-auto sm:w-80 rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
            />
        </div>

        <div v-if="tenants.length" class="space-y-2.5">
            <div
                v-for="tenant in tenants"
                :key="tenant.id"
                class="flex items-start sm:items-center gap-3 sm:gap-4 surface-row px-4 sm:px-5 py-4"
            >
                <div
                    v-if="!tenant.logo_url"
                    class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl flex items-center justify-center font-bold shrink-0"
                    :style="{ backgroundColor: tenant.primary_color, color: readableOn(tenant.primary_color) }"
                >
                    {{ tenant.name.charAt(0).toUpperCase() }}
                </div>
                <img v-else :src="tenant.logo_url" :alt="tenant.name" class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl object-cover shrink-0" />

                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <p class="font-semibold text-zinc-800 break-words">{{ tenant.name }}</p>
                        <StatusBadge :label="tenant.active ? 'Ativo' : 'Inativo'" :color="tenant.active ? 'green' : 'zinc'" />
                        <StatusBadge v-if="tenant.is_demo" label="Demonstração" color="blue" />
                        <span v-if="tenant.segment" class="px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700">
                            {{ tenant.segment }}
                        </span>
                    </div>
                    <a :href="tenant.url" target="_blank" class="text-xs text-zinc-500 hover:text-teal-600 transition-colors">
                        {{ tenant.url }}
                    </a>
                    <p v-if="!isSeller" class="text-xs text-zinc-600 mt-0.5 break-words" data-last-seen>
                        {{ tenant.last_seen ? `Último acesso da equipe: ${tenant.last_seen}` : 'Ninguém da equipe entrou ainda' }}
                    </p>
                </div>

                <div class="hidden lg:flex flex-col items-end shrink-0 mr-2">
                    <p class="text-sm font-bold text-zinc-700">{{ tenant.appointments_count }}</p>
                    <p class="text-xs text-zinc-600">agendamentos</p>
                </div>

                <div class="flex items-center gap-1 shrink-0">
                    <button
                        type="button"
                        @click="toggle(tenant)"
                        :title="isSeller
                            ? (tenant.active ? 'Pedir inativação do cliente' : 'Pedir ativação do cliente')
                            : (tenant.active ? 'Inativar cliente' : 'Ativar cliente')"
                        class="p-2 rounded-lg text-zinc-500 hover:text-teal-600 hover:bg-teal-50 transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18.36 6.64A9 9 0 1 1 5.64 6.64M12 2v10" />
                        </svg>
                    </button>
                    <button
                        v-if="!isSeller"
                        type="button"
                        @click="enterPanel(tenant)"
                        title="Entrar no painel deste cliente"
                        class="p-2 rounded-lg text-zinc-500 hover:text-teal-600 hover:bg-teal-50 transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3" />
                        </svg>
                    </button>
                    <Link
                        :href="`/admin/tenants/${tenant.id}/edit`"
                        title="Editar cliente"
                        class="p-2 rounded-lg text-zinc-500 hover:text-teal-600 hover:bg-teal-50 transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m16.9 3.9 3.2 3.2L8 19.2l-4.2 1 1-4.2L16.9 3.9Z" />
                        </svg>
                    </Link>
                    <button
                        type="button"
                        @click="destroy(tenant)"
                        :title="isSeller ? 'Pedir exclusão do cliente' : 'Remover cliente'"
                        class="p-2 rounded-lg text-zinc-500 hover:text-red-500 hover:bg-red-50 transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m2 0v12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V7" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <EmptyState
            v-else
            title="Nenhum cliente cadastrado"
            description="Crie o primeiro cliente para publicar uma agenda em um subdomínio."
        >
            <template #action>
                <Link
                    href="/admin/tenants/create"
                    class="inline-flex items-center gap-2 px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-full transition-colors"
                >
                    Criar Primeiro Cliente
                </Link>
            </template>
        </EmptyState>
    </AdminLayout>
</template>
