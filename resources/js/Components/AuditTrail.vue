<script setup>
import { reactive, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'

const props = defineProps({
    entries: { type: Object, default: null },
    filters: { type: Object, required: true },
    options: { type: Object, required: true },
    url: { type: String, required: true },
    query: { type: Object, default: () => ({}) },
    tenants: { type: Array, default: null },
})

const form = reactive({ ...props.filters })
const open = ref(null)

function search() {
    const params = Object.fromEntries(Object.entries(form).filter(([, value]) => value !== '' && value !== null && value !== undefined))

    router.get(props.url, { ...props.query, ...params }, { preserveScroll: true, preserveState: true })
}

function summary(entry) {
    return `${entry.actor} ${entry.event} ${entry.type.toLowerCase()} ${entry.record || ''}`.trim()
}

const inputClass = 'w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition'
</script>

<template>
    <div data-audit-trail>
        <form class="surface p-4 sm:p-5 mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="search">
            <input v-model="form.quem" type="text" placeholder="Nome de quem fez" :class="inputClass" aria-label="Quem fez" />
            <select v-model="form.recurso" :class="inputClass" aria-label="O que" @change="search">
                <option value="">Tudo</option>
                <option v-for="item in options.types" :key="item.value" :value="item.value">{{ item.label }}</option>
            </select>
            <select v-model="form.acao" :class="inputClass" aria-label="Ação" @change="search">
                <option value="">Qualquer ação</option>
                <option v-for="item in options.events" :key="item.value" :value="String(item.value)">{{ item.label }}</option>
            </select>
            <select v-model="form.origem" :class="inputClass" aria-label="Origem" @change="search">
                <option value="">Pessoas, site e automático</option>
                <option v-for="item in options.origins" :key="item.value" :value="String(item.value)">{{ item.label }}</option>
            </select>
            <select v-if="tenants && options.scopes" v-model="form.escopo" :class="inputClass" aria-label="Quais negócios" @change="search">
                <option v-for="item in options.scopes" :key="item.value" :value="item.value">{{ item.label }}</option>
            </select>
            <select v-if="tenants && options.statuses" v-model="form.situacao" :class="inputClass" aria-label="Situação do negócio" @change="search">
                <option value="">Ativos e inativos</option>
                <option v-for="item in options.statuses" :key="item.value" :value="item.value">{{ item.label }}</option>
            </select>
            <select v-if="tenants" v-model="form.negocio" :class="inputClass" aria-label="Negócio" @change="search">
                <option value="">Todos os negócios</option>
                <option value="plataforma">Administração e vendedores</option>
                <option v-for="tenant in tenants" :key="tenant.id" :value="String(tenant.id)">{{ tenant.name }}</option>
            </select>
            <select v-model="form.periodo" :class="inputClass" aria-label="Período" @change="search">
                <option v-for="item in options.periods" :key="item.value" :value="item.value">{{ item.label }}</option>
            </select>
        </form>

        <div v-if="entries?.data?.length" class="space-y-2.5" data-audit-entries>
            <div v-for="entry in entries.data" :key="entry.id" class="surface-row px-4 sm:px-5 py-4">
                <div class="flex flex-wrap items-center gap-2">
                    <StatusBadge :label="entry.event" :color="entry.event_color" />
                    <p class="text-sm text-zinc-800 break-words min-w-0">
                        <strong>{{ entry.actor }}</strong> {{ entry.event }} {{ entry.type.toLowerCase() }}
                        <strong v-if="entry.record">{{ entry.record }}</strong>
                    </p>
                    <span class="sm:ml-auto text-xs text-zinc-600 w-full sm:w-auto">{{ entry.when }}</span>
                </div>
                <p class="text-xs text-zinc-500 mt-1 break-words">
                    <template v-if="entry.tenant">{{ entry.tenant }} · </template>
                    <template v-if="entry.source">{{ entry.source }}</template>
                    <template v-if="entry.ip"> · IP {{ entry.ip }}</template>
                </p>

                <template v-if="entry.changes.length">
                    <button
                        type="button"
                        @click="open = open === entry.id ? null : entry.id"
                        class="mt-2 px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                        :aria-label="`Ver o que mudou: ${summary(entry)}`"
                    >
                        {{ open === entry.id ? 'Fechar' : entry.event === 'criou' ? 'Ver os dados' : `Ver o que mudou (${entry.changes.length})` }}
                    </button>
                    <ul v-if="open === entry.id" class="mt-2 space-y-1.5" data-audit-changes>
                        <li v-for="change in entry.changes" :key="change.field" class="rounded-lg bg-zinc-50 px-3 py-2 text-xs text-zinc-700 break-words">
                            <span class="font-semibold mr-1">{{ change.field }}:</span>
                            <template v-if="change.masked"> alterado <span class="text-zinc-500">{{ change.new }}</span></template>
                            <template v-else-if="entry.event === 'criou'"> {{ change.new }}</template>
                            <template v-else> {{ change.old ?? '—' }} → {{ change.new ?? '—' }}</template>
                        </li>
                    </ul>
                </template>
            </div>

            <div v-if="entries.last_page > 1" class="flex items-center justify-between gap-3 pt-2">
                <Link v-if="entries.prev_page_url" :href="entries.prev_page_url" preserve-scroll class="px-4 py-2 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">
                    Mais recentes
                </Link>
                <span v-else />
                <p class="text-xs text-zinc-500">Página {{ entries.current_page }} de {{ entries.last_page }}</p>
                <Link v-if="entries.next_page_url" :href="entries.next_page_url" preserve-scroll class="px-4 py-2 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">
                    Mais antigos
                </Link>
                <span v-else />
            </div>
        </div>

        <EmptyState
            v-else
            title="Nenhuma alteração encontrada"
            :description="`Tudo o que é criado, alterado ou removido fica registrado aqui, com quem fez e quando, por ${options.retention_months} meses.`"
        />
    </div>
</template>
