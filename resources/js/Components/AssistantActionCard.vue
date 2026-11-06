<script setup>
import { computed } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import ColorPicker from '@/Components/ColorPicker.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import PhoneInput from '@/Components/PhoneInput.vue'
import TextInput from '@/Components/TextInput.vue'
import { formatDate } from '@/format'

const props = defineProps({
    action: { type: Object, required: true },
    messageId: { type: Number, required: true },
    index: { type: Number, required: true },
    services: { type: Array, default: () => [] },
    interval: { type: Number, default: 30 },
    isOrders: { type: Boolean, default: false },
    itemsLabel: { type: String, default: 'serviços' },
})

const form = useForm({ fields: JSON.parse(JSON.stringify(props.action.data || {})) })
const pending = computed(() => props.action.status === 'pending')
const url = computed(() => `/painel/assistente/mensagens/${props.messageId}/acoes/${props.index}`)

const title = computed(() => {
    const data = form.fields
    const count = (list) => (list || []).length

    return {
        examples: `Tirar ${count(data.items)} ${count(data.items) === 1 ? 'exemplo' : 'exemplos'} da demonstração`,
        services: `Cadastrar ${count(data.items)} ${count(data.items) === 1 ? (props.isOrders ? 'produto' : 'serviço') : props.itemsLabel}`,
        hours: 'Horário de atendimento',
        contact: 'Telefone e endereço',
        rules: 'Regras de agendamento',
        team: `Cadastrar ${count(data.people)} ${count(data.people) === 1 ? 'pessoa' : 'pessoas'} na equipe`,
        colors: 'Cores da sua página',
        appointments: `Importar ${count(data.items)} ${count(data.items) === 1 ? 'atendimento' : 'atendimentos'}`,
    }[props.action.type] || 'Proposta'
})

const errors = computed(() => [...new Set(Object.values(form.errors))].slice(0, 4))
const empty = computed(() => ['examples', 'services', 'appointments'].includes(props.action.type) ? !(form.fields.items || []).length : props.action.type === 'team' ? !(form.fields.people || []).length : false)

function confirm() {
    form.transform((values) => ({ data: values.fields })).post(url.value, { preserveScroll: true })
}

function discard() {
    router.delete(url.value, { preserveScroll: true })
}

function remove(list, position) {
    form.fields[list].splice(position, 1)
}

function ranges(day) {
    return day.ranges.map((range) => `${range.opens_at} às ${range.closes_at}`).join(' e ')
}
</script>

<template>
    <div class="surface-quiet rounded-2xl p-4 space-y-3" :data-assistant-action="action.type">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm font-bold text-zinc-800">{{ title }}</p>
            <span v-if="action.status === 'applied'" class="px-2 py-0.5 rounded-md text-xs font-semibold bg-emerald-100 text-emerald-700">Confirmado</span>
            <span v-else-if="action.status === 'discarded'" class="px-2 py-0.5 rounded-md text-xs font-semibold bg-zinc-200 text-zinc-500">Descartado</span>
            <span v-else class="px-2 py-0.5 rounded-md text-xs font-semibold brand-soft">Confira antes de confirmar</span>
        </div>

        <fieldset :disabled="!pending" class="space-y-2.5 disabled:opacity-80">
            <template v-if="action.type === 'examples'">
                <p class="text-xs text-zinc-500">Saem da sua página. O que já tiver agendamento fica desativado, para não sumir do histórico.</p>
                <div v-for="(item, position) in form.fields.items" :key="item.id" class="flex items-center justify-between gap-2">
                    <p class="text-sm text-zinc-700 min-w-0 break-words">{{ item.name }}</p>
                    <button v-if="pending" type="button" class="px-3 py-1.5 rounded-xl bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50 shrink-0" @click="remove('items', position)">Manter</button>
                </div>
            </template>

            <template v-else-if="action.type === 'services'">
                <div v-for="(item, position) in form.fields.items" :key="position" class="space-y-2 pb-2.5 border-b border-zinc-200 last:border-0 last:pb-0">
                    <div class="flex items-start gap-2">
                        <div class="flex-1 min-w-0"><TextInput v-model="item.name" placeholder="Nome" maxlength="255" /></div>
                        <button v-if="pending" type="button" class="px-3 py-2.5 rounded-xl bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50 shrink-0" @click="remove('items', position)">Tirar</button>
                    </div>
                    <div class="grid gap-2" :class="isOrders ? 'grid-cols-1' : 'grid-cols-1 sm:grid-cols-2'">
                        <MoneyInput v-model="item.price" placeholder="Sem preço: sob consulta" />
                        <NumberInput v-if="!isOrders" v-model="item.minutes" :placeholder="`Duração (${interval} min se vazio)`" suffix="min" :max-digits="3" />
                    </div>
                </div>
            </template>

            <template v-else-if="action.type === 'hours'">
                <p v-for="day in form.fields.days" :key="day.weekday" class="text-sm text-zinc-700 break-words">
                    <span class="font-semibold">{{ day.label }}:</span> {{ ranges(day) }}
                </p>
                <p class="text-xs text-zinc-500">Substitui o horário atual. Os dias que não aparecem aqui ficam fechados.</p>
            </template>

            <template v-else-if="action.type === 'contact'">
                <div>
                    <p class="text-xs font-semibold text-zinc-500 mb-1">Telefone do negócio</p>
                    <PhoneInput v-model="form.fields.phone" />
                </div>
                <div>
                    <p class="text-xs font-semibold text-zinc-500 mb-1">Endereço</p>
                    <TextInput v-model="form.fields.address" placeholder="Rua, número, bairro e cidade" maxlength="255" />
                </div>
            </template>

            <template v-else-if="action.type === 'rules'">
                <div v-if="'slot_interval_minutes' in form.data">
                    <p class="text-xs font-semibold text-zinc-500 mb-1">A agenda anda de quantos em quantos minutos</p>
                    <NumberInput v-model="form.fields.slot_interval_minutes" placeholder="30" suffix="min" :max-digits="3" />
                </div>
                <div v-if="'min_notice_minutes' in form.data">
                    <p class="text-xs font-semibold text-zinc-500 mb-1">Antecedência mínima para o cliente agendar</p>
                    <NumberInput v-model="form.fields.min_notice_minutes" placeholder="60" suffix="min" :max-digits="5" />
                </div>
                <div v-if="'max_advance_days' in form.data">
                    <p class="text-xs font-semibold text-zinc-500 mb-1">Dá para agendar até quantos dias à frente</p>
                    <NumberInput v-model="form.fields.max_advance_days" placeholder="30" suffix="dias" :max-digits="3" />
                </div>
            </template>

            <template v-else-if="action.type === 'team'">
                <div v-for="(person, position) in form.fields.people" :key="position" class="space-y-2 pb-2.5 border-b border-zinc-200 last:border-0 last:pb-0">
                    <div class="flex items-start gap-2">
                        <div class="flex-1 min-w-0"><TextInput v-model="person.name" placeholder="Nome" maxlength="255" /></div>
                        <button v-if="pending" type="button" class="px-3 py-2.5 rounded-xl bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50 shrink-0" @click="remove('people', position)">Tirar</button>
                    </div>
                    <TextInput v-model="person.role" placeholder="Função (opcional)" maxlength="100" />
                    <p v-if="person.services?.length" class="text-xs text-zinc-500 break-words">Faz: {{ person.services.join(', ') }}</p>
                </div>
            </template>

            <template v-else-if="action.type === 'colors'">
                <div>
                    <p class="text-xs font-semibold text-zinc-500 mb-1">Cor principal (botões e destaques)</p>
                    <ColorPicker v-model="form.fields.primary_color" />
                </div>
                <div v-if="form.fields.secondary_color">
                    <p class="text-xs font-semibold text-zinc-500 mb-1">Cor do menu</p>
                    <ColorPicker v-model="form.fields.secondary_color" />
                </div>
            </template>

            <template v-else-if="action.type === 'appointments'">
                <p class="text-xs text-zinc-500">Confira cada atendimento. Sem telefone não dá para importar, e horário ocupado ou fora do expediente fica de fora.</p>
                <div v-for="(item, position) in form.fields.items" :key="position" class="space-y-2 pb-2.5 border-b border-zinc-200 last:border-0 last:pb-0" data-assistant-appointment>
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-sm font-semibold text-zinc-800 break-words">{{ formatDate(item.date) }} às {{ item.time }}</p>
                        <button v-if="pending" type="button" class="px-3 py-1.5 rounded-xl bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50 shrink-0" @click="remove('items', position)">Tirar</button>
                    </div>
                    <TextInput v-model="item.customer_name" placeholder="Nome do cliente" maxlength="255" />
                    <PhoneInput v-model="item.customer_phone" />
                    <select
                        v-model="item.service_id"
                        class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent"
                    >
                        <option :value="null">{{ item.service_label ? `Escolha o serviço (na foto: ${item.service_label})` : 'Escolha o serviço' }}</option>
                        <option v-for="service in services" :key="service.id" :value="service.id">{{ service.name }}</option>
                    </select>
                </div>
            </template>
        </fieldset>

        <ul v-if="errors.length" class="text-sm text-red-600 space-y-0.5">
            <li v-for="error in errors" :key="error" class="break-words">{{ error }}</li>
        </ul>

        <p v-if="action.result" class="text-sm text-emerald-700 break-words">{{ action.result }}</p>

        <div v-if="pending" class="flex flex-wrap gap-2">
            <button type="button" :disabled="form.processing || empty" class="px-4 py-2 brand-solid text-sm font-semibold rounded-full disabled:opacity-60" data-assistant-confirm @click="confirm">
                {{ form.processing ? 'Salvando...' : 'Confirmar' }}
            </button>
            <button type="button" :disabled="form.processing" class="px-4 py-2 rounded-full bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50" data-assistant-discard @click="discard">
                Descartar
            </button>
        </div>
    </div>
</template>
