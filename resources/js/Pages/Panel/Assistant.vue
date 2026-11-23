<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import AssistantActionCard from '@/Components/AssistantActionCard.vue'

const props = defineProps({
    enabled: { type: Boolean, default: false },
    messages: { type: Array, default: () => [] },
    guide: { type: Array, default: () => [] },
    remaining: { type: Number, default: 0 },
    dailyLimit: { type: Number, default: 15 },
    retentionDays: { type: Number, default: 30 },
    interval: { type: Number, default: 30 },
    services: { type: Array, default: () => [] },
})

const page = usePage()
const labels = computed(() => page.props.tenant?.labels || {})
const isOrders = computed(() => page.props.tenant?.sells_products === true)
const itemsLabel = computed(() => (labels.value.catalog || 'Serviços').toLowerCase())

const form = useForm({ text: '', file: null })
const fileInput = ref(null)
const textInput = ref(null)
const showSteps = ref(false)

const pending = computed(() => props.guide.filter((step) => !step.done))
const doneCount = computed(() => props.guide.length - pending.value.length)
const lastAssistant = computed(() => [...props.messages].reverse().find((message) => message.role === 'assistant') || null)
const blocked = computed(() => props.remaining <= 0)
const chips = computed(() => {
    const fromReply = props.messages.length ? lastAssistant.value?.suggestions || [] : []

    return fromReply.length ? fromReply : pending.value.slice(0, 3).map((step) => step.prompt)
})

const topics = {
    examples: 'trocar os exemplos da demonstração pelos seus',
    services: isOrders.value ? 'os seus produtos e preços' : 'os seus serviços e preços',
    hours: 'os seus horários',
    contact: 'o seu telefone e endereço',
    team: 'a sua equipe',
    rules: 'as regras de agendamento',
    colors: 'as cores da sua página',
    appointments: 'trazer a agenda que você já tem',
}

const greeting = computed(() => pending.value.length
    ? `Oi! Me conte sobre o seu negócio ou mande uma foto da sua tabela de preços. Eu preencho tudo e você só confere. Vamos começar por ${topics[pending.value[0].key] || pending.value[0].label.toLowerCase()}?`
    : 'Oi! O básico já está pronto. Posso ajustar qualquer coisa ou trazer a agenda que você já tem.')

function pickFile(event) {
    form.file = event.target.files?.[0] || null
}

function clearFile() {
    form.file = null

    if (fileInput.value) {
        fileInput.value.value = ''
    }
}

function send() {
    if (form.processing || blocked.value || (!form.text.trim() && !form.file)) {
        return
    }

    form.post('/painel/assistente/mensagens', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset()
            clearFile()
        },
    })
}

function fill(text) {
    form.text = text
    showSteps.value = false
    nextTick(() => textInput.value?.focus())
}

function clearConversation() {
    if (confirm('Apagar a conversa? O que você já confirmou continua salvo.')) {
        router.delete('/painel/assistente', { preserveScroll: true })
    }
}

function scrollToEnd() {
    nextTick(() => {
        try {
            window.scrollTo({ top: document.documentElement.scrollHeight })
        } catch {
        }
    })
}

watch(() => props.messages.length, scrollToEnd)
onMounted(() => {
    if (props.messages.length) {
        scrollToEnd()
    }
})
</script>

<template>
    <Head title="Marcaí IA" />

    <PanelLayout title="Marcaí IA" subtitle="Configure o seu negócio conversando">
        <section v-if="!enabled" class="surface p-5 sm:p-6 max-w-2xl" data-assistant-off>
            <p class="text-sm text-zinc-600">A Marcaí IA não está disponível agora. Dá para configurar tudo pelo menu.</p>
            <Link href="/painel/servicos" class="inline-flex mt-4 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full">Ir para {{ itemsLabel }}</Link>
        </section>

        <div v-else class="max-w-2xl mx-auto flex flex-col gap-3" data-assistant>
            <div class="flex flex-wrap items-center justify-between gap-2" data-assistant-guide>
                <button
                    type="button"
                    class="px-3 py-2.5 sm:py-1.5 rounded-full bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50"
                    :aria-expanded="showSteps"
                    @click="showSteps = !showSteps"
                >
                    Sua configuração: {{ doneCount }} de {{ guide.length }}
                </button>
                <button
                    v-if="messages.length"
                    type="button"
                    class="px-3 py-2.5 sm:py-1.5 rounded-full bg-white border border-zinc-300 text-xs font-semibold text-zinc-500 hover:text-red-600 hover:border-red-200 hover:bg-red-50"
                    @click="clearConversation"
                >
                    Apagar conversa
                </button>
            </div>

            <ul v-if="showSteps" class="surface rounded-2xl p-2" data-assistant-steps>
                <li v-for="step in guide" :key="step.key">
                    <button
                        type="button"
                        class="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-left hover:bg-zinc-50"
                        @click="fill(step.prompt)"
                    >
                        <span
                            class="w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0"
                            :class="step.done ? 'brand-solid' : 'border-2 border-zinc-300'"
                            aria-hidden="true"
                        >{{ step.done ? '✓' : '' }}</span>
                        <span class="flex-1 min-w-0 text-sm text-zinc-700 break-words">{{ step.label }}</span>
                        <span class="px-2.5 py-1 rounded-full brand-soft text-xs font-semibold shrink-0">Fazer agora</span>
                    </button>
                </li>
            </ul>

            <div class="flex flex-col gap-3" data-assistant-chat>
                <p v-if="!messages.length" class="self-start bg-zinc-100 rounded-2xl rounded-tl-md px-4 py-3 text-sm text-zinc-700 max-w-[88%] break-words" data-assistant-intro>
                    {{ greeting }}
                </p>

                <template v-for="message in messages" :key="message.id">
                    <div v-if="message.role === 'user'" class="self-end brand-soft rounded-2xl rounded-tr-md px-4 py-3 max-w-[85%]">
                        <p class="text-sm whitespace-pre-line break-words">{{ message.bubbles[0] }}</p>
                        <p v-if="message.attachment" class="text-xs font-semibold mt-1 opacity-80">{{ message.attachment === 'pdf' ? 'PDF enviado' : 'Foto enviada' }}</p>
                    </div>

                    <template v-else>
                        <p
                            v-for="(bubble, position) in message.bubbles"
                            :key="`${message.id}-${position}`"
                            class="self-start bg-zinc-100 rounded-2xl rounded-tl-md px-4 py-3 text-sm text-zinc-700 max-w-[88%] whitespace-pre-line break-words"
                            data-assistant-reply
                        >
                            {{ bubble }}
                        </p>
                        <AssistantActionCard
                            v-for="(action, position) in message.actions"
                            :key="`${message.id}-${position}-${action.status}`"
                            :action="action"
                            :message-id="message.id"
                            :index="position"
                            :services="services"
                            :interval="interval"
                            :is-orders="isOrders"
                            :items-label="itemsLabel"
                        />
                    </template>
                </template>

                <p v-if="form.processing" class="self-start bg-zinc-100 rounded-2xl rounded-tl-md px-4 py-3 text-sm text-zinc-500" data-assistant-thinking>
                    {{ form.file ? 'Lendo o arquivo...' : 'Escrevendo...' }}
                </p>
            </div>

            <div class="sticky bottom-0 pt-2 pb-3 glass rounded-t-2xl" data-assistant-composer>
                <div v-if="chips.length && !blocked && !form.processing" class="flex flex-wrap gap-2 mb-2" data-assistant-suggestions>
                    <button
                        v-for="chip in chips"
                        :key="chip"
                        type="button"
                        class="px-3 py-2.5 sm:py-1.5 rounded-full bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50 text-left break-words"
                        @click="fill(chip)"
                    >
                        {{ chip }}
                    </button>
                </div>

                <p v-if="form.file" class="text-xs text-zinc-500 mb-2 flex items-center gap-2 min-w-0">
                    <span class="min-w-0 break-all">{{ form.file.name }}</span>
                    <button type="button" class="px-2 py-0.5 rounded-full bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50 shrink-0" @click="clearFile">Tirar</button>
                </p>

                <form class="flex items-end gap-2" @submit.prevent="send">
                    <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="hidden" @change="pickFile" />
                    <button
                        type="button"
                        :disabled="blocked"
                        class="w-11 h-11 rounded-full bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 flex items-center justify-center shrink-0 disabled:opacity-60"
                        aria-label="Mandar foto ou PDF"
                        title="Mandar foto ou PDF"
                        @click="fileInput?.click()"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m18.4 11.1-6.9 6.9a4.5 4.5 0 0 1-6.4-6.4l7.6-7.6a3 3 0 0 1 4.2 4.2l-7.6 7.6a1.5 1.5 0 0 1-2.1-2.1l6.9-6.9" />
                        </svg>
                    </button>
                    <label for="assistant-text" class="sr-only">Mensagem</label>
                    <textarea
                        id="assistant-text"
                        ref="textInput"
                        v-model="form.text"
                        rows="1"
                        maxlength="4000"
                        :disabled="blocked"
                        :placeholder="blocked ? 'Amanhã tem mais mensagens' : 'Escreva ou mande uma foto'"
                        class="flex-1 min-w-0 resize-none rounded-3xl border border-zinc-300 px-4 py-2.5 text-sm leading-6 focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition disabled:opacity-60"
                        data-assistant-text
                        @keydown.enter.exact.prevent="send"
                    />
                    <button
                        type="submit"
                        :disabled="form.processing || blocked || (!form.text.trim() && !form.file)"
                        class="w-11 h-11 rounded-full brand-solid flex items-center justify-center shrink-0 disabled:opacity-60"
                        aria-label="Enviar"
                        data-assistant-send
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h13m-5-6 6 6-6 6" />
                        </svg>
                    </button>
                </form>

                <p class="mt-1.5 text-[11px] text-zinc-500 text-center break-words" :title="`Fotos e PDFs contam como uma mensagem. Confirmar e descartar não contam. A conversa é apagada em ${retentionDays} dias.`" data-assistant-limit>
                    <span v-if="form.errors.text || form.errors.file" class="text-red-600">{{ form.errors.text || form.errors.file }}</span>
                    <template v-else-if="blocked">Você usou as {{ dailyLimit }} mensagens de hoje. Amanhã tem mais.</template>
                    <template v-else>{{ remaining }} de {{ dailyLimit }} mensagens hoje · nada é salvo sem você confirmar</template>
                </p>
            </div>
        </div>
    </PanelLayout>
</template>
