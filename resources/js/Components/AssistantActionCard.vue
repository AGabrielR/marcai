<script setup>
import { computed, ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import ColorPicker from '@/Components/ColorPicker.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import PhoneInput from '@/Components/PhoneInput.vue'
import TextInput from '@/Components/TextInput.vue'
import { formatDate, formatPrice } from '@/format'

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
const needsInput = computed(() => props.action.type === 'appointments' && (form.fields.items || []).some((item) => !item.customer_phone || !item.service_id))
const editing = ref(pending.value && needsInput.value)

const count = (list) => (list || []).length

const title = computed(() => {
    const data = form.fields

    return {
        examples: `Tirar ${count(data.items) === 1 ? '1 exemplo' : `${count(data.items)} exemplos`} da demonstração`,
        services: `${count(data.items)} ${count(data.items) === 1 ? (props.isOrders ? 'produto' : 'serviço') : props.itemsLabel}`,
        hours: 'Horário de atendimento',
        contact: 'Telefone e endereço',
        rules: 'Regras de agendamento',
        team: count(data.people) === 1 ? '1 pessoa na equipe' : `${count(data.people)} pessoas na equipe`,
        colors: 'Cores da sua página',
        appointments: count(data.items) === 1 ? '1 atendimento para importar' : `${count(data.items)} atendimentos para importar`,
    }[props.action.type] || 'Proposta'
})

const serviceName = (id) => props.services.find((service) => service.id === id)?.name

const lines = computed(() => {
    const data = form.fields

    switch (props.action.type) {
        case 'examples':
            return (data.items || []).map((item) => item.name)
        case 'services':
            return (data.items || []).map((item) => [item.name, formatPrice(item.price), !props.isOrders && item.minutes ? `${item.minutes} min` : null].filter(Boolean).join(' · '))
        case 'hours':
            return (data.days || []).map((day) => `${day.label}: ${day.ranges.map((range) => `${range.opens_at} às ${range.closes_at}`).join(' e ')}`)
        case 'contact':
            return [data.phone, data.address].filter(Boolean)
        case 'rules':
            return [
                data.slot_interval_minutes ? `Agenda de ${data.slot_interval_minutes} em ${data.slot_interval_minutes} minutos` : null,
                data.min_notice_minutes != null && data.min_notice_minutes !== '' ? `Agendar com pelo menos ${data.min_notice_minutes} minutos de antecedência` : null,
                data.max_advance_days ? `Agendar até ${data.max_advance_days} dias à frente` : null,
            ].filter(Boolean)
        case 'team':
            return (data.people || []).map((person) => [person.name, person.role, person.services?.length ? person.services.join(', ') : null].filter(Boolean).join(' · '))
        case 'appointments':
            return (data.items || []).map((item) => [`${formatDate(item.date)} ${item.time}`, item.customer_name, serviceName(item.service_id) || item.service_label].filter(Boolean).join(' · '))
        default:
            return []
    }
})

const errors = computed(() => [...new Set(Object.values(form.errors))].slice(0, 3))
const empty = computed(() => ['examples', 'services', 'appointments'].includes(props.action.type) ? !count(form.fields.items) : props.action.type === 'team' ? !count(form.fields.people) : false)

function confirm() {
    form.transform((values) => ({ data: values.fields })).post(url.value, {
        preserveScroll: true,
        onError: () => {
            editing.value = true
        },
    })
}

function discard() {
    router.delete(url.value, { preserveScroll: true })
}

function remove(list, position) {
    form.fields[list].splice(position, 1)
}
</script>

<template>
    <div class="self-stretch sm:self-start sm:w-[88%] surface rounded-2xl p-4 space-y-3" :data-assistant-action="action.type">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm font-bold text-zinc-800 break-words">{{ title }}</p>
            <span v-if="action.status === 'applied'" class="px-2 py-0.5 rounded-md text-xs font-semibold bg-emerald-100 text-emerald-700">Salvo</span>
            <span v-else-if="action.status === 'discarded'" class="px-2 py-0.5 rounded-md text-xs font-semibold bg-zinc-200 text-zinc-500">Descartado</span>
        </div>

        <ul v-if="!editing" class="space-y-1">
            <li v-for="(line, position) in lines" :key="position" class="text-sm text-zinc-700 break-words">{{ line }}</li>
            <li v-if="action.type === 'colors'" class="flex items-center gap-2">
                <span class="w-7 h-7 rounded-full" :style="{ backgroundColor: form.fields.primary_color }" :title="form.fields.primary_color" />
                <span v-if="form.fields.secondary_color" class="w-7 h-7 rounded-full" :style="{ backgroundColor: form.fields.secondary_color }" :title="form.fields.secondary_color" />
            </li>
            <li v-if="action.type === 'hours' && pending" class="text-xs text-zinc-500 pt-1">Substitui o horário atual. Dia fora da lista fica fechado.</li>
        </ul>

        <div v-else class="space-y-3" data-assistant-editing>
            <template v-if="action.type === 'examples'">
                <div v-for="(item, position) in form.fields.items" :key="item.id" class="flex items-center justify-between gap-2">
                    <p class="text-sm text-zinc-700 min-w-0 break-words">{{ item.name }}</p>
                    <button type="button" class="px-3 py-2.5 sm:py-1.5 rounded-xl bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50 shrink-0" @click="remove('items', position)">Manter</button>
                </div>
            </template>

            <template v-else-if="action.type === 'services'">
                <div v-for="(item, position) in form.fields.items" :key="position" class="space-y-2">
                    <div class="flex items-start gap-2">
                        <div class="flex-1 min-w-0"><TextInput v-model="item.name" placeholder="Nome" maxlength="255" /></div>
                        <button type="button" class="px-3 py-2.5 rounded-xl bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50 shrink-0" @click="remove('items', position)">Tirar</button>
                    </div>
                    <div class="grid gap-2" :class="isOrders ? 'grid-cols-1' : 'grid-cols-2'">
                        <MoneyInput v-model="item.price" placeholder="Sob consulta" />
                        <NumberInput v-if="!isOrders" v-model="item.minutes" :placeholder="`${interval} min`" suffix="min" :max-digits="3" />
                    </div>
                </div>
            </template>

            <template v-else-if="action.type === 'hours'">
                <p v-for="line in lines" :key="line" class="text-sm text-zinc-700 break-words">{{ line }}</p>
                <p class="text-xs text-zinc-500">Para mudar o horário, escreva na conversa como ele é.</p>
            </template>

            <template v-else-if="action.type === 'contact'">
                <PhoneInput v-model="form.fields.phone" />
                <TextInput v-model="form.fields.address" placeholder="Rua, número, bairro e cidade" maxlength="255" />
            </template>

            <template v-else-if="action.type === 'rules'">
                <NumberInput v-if="'slot_interval_minutes' in form.fields" v-model="form.fields.slot_interval_minutes" placeholder="Agenda de quantos em quantos minutos" suffix="min" :max-digits="3" />
                <NumberInput v-if="'min_notice_minutes' in form.fields" v-model="form.fields.min_notice_minutes" placeholder="Antecedência mínima" suffix="min" :max-digits="5" />
                <NumberInput v-if="'max_advance_days' in form.fields" v-model="form.fields.max_advance_days" placeholder="Até quantos dias à frente" suffix="dias" :max-digits="3" />
            </template>

            <template v-else-if="action.type === 'team'">
                <div v-for="(person, position) in form.fields.people" :key="position" class="flex items-start gap-2">
                    <div class="flex-1 min-w-0 space-y-2">
                        <TextInput v-model="person.name" placeholder="Nome" maxlength="255" />
                        <TextInput v-model="person.role" placeholder="Função (opcional)" maxlength="100" />
                    </div>
                    <button type="button" class="px-3 py-2.5 rounded-xl bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50 shrink-0" @click="remove('people', position)">Tirar</button>
                </div>
            </template>

            <template v-else-if="action.type === 'colors'">
                <ColorPicker v-model="form.fields.primary_color" />
                <ColorPicker v-if="form.fields.secondary_color" v-model="form.fields.secondary_color" />
            </template>

            <template v-else-if="action.type === 'appointments'">
                <div v-for="(item, position) in form.fields.items" :key="position" class="space-y-2" data-assistant-appointment>
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-zinc-800 break-words">{{ formatDate(item.date) }} às {{ item.time }}</p>
                        <button type="button" class="px-3 py-2.5 sm:py-1.5 rounded-xl bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50 shrink-0" @click="remove('items', position)">Tirar</button>
                    </div>
                    <TextInput v-model="item.customer_name" placeholder="Nome do cliente" maxlength="255" />
                    <PhoneInput v-model="item.customer_phone" />
                    <select
                        v-model="item.service_id"
                        class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent"
                        :aria-label="`Serviço de ${item.customer_name}`"
                    >
                        <option :value="null">{{ item.service_label ? `Escolha o serviço (na foto: ${item.service_label})` : 'Escolha o serviço' }}</option>
                        <option v-for="service in services" :key="service.id" :value="service.id">{{ service.name }}</option>
                    </select>
                </div>
            </template>
        </div>

        <ul v-if="errors.length" class="text-sm text-red-600 space-y-0.5">
            <li v-for="error in errors" :key="error" class="break-words">{{ error }}</li>
        </ul>

        <p v-if="action.result && ['examples', 'services', 'team', 'appointments'].includes(action.type)" class="text-sm text-emerald-700 break-words">{{ action.result }}</p>
        <p v-else-if="pending && needsInput" class="text-xs text-zinc-500">Complete o telefone e o serviço de cada um para importar.</p>

        <div v-if="pending" class="flex flex-wrap gap-2">
            <button type="button" :disabled="form.processing || empty" class="px-5 py-2 brand-solid text-sm font-semibold rounded-full disabled:opacity-60" data-assistant-confirm @click="confirm">
                {{ form.processing ? 'Salvando...' : 'Confirmar' }}
            </button>
            <button type="button" class="px-4 py-2 rounded-full bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50" @click="editing = !editing">
                {{ editing ? 'Ver resumo' : 'Editar' }}
            </button>
            <button type="button" :disabled="form.processing" class="px-4 py-2 rounded-full bg-white border border-zinc-300 text-sm font-semibold text-zinc-500 hover:text-red-600 hover:border-red-200 hover:bg-red-50" data-assistant-discard @click="discard">
                Descartar
            </button>
        </div>
    </div>
</template>
