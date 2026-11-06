<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import AssistantActionCard from '@/Components/AssistantActionCard.vue'
import InputError from '@/Components/InputError.vue'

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
const textArea = ref(null)

const pendingSteps = computed(() => props.guide.filter((step) => !step.done))
const nextStep = computed(() => pendingSteps.value.find((step) => !step.optional) || pendingSteps.value[0] || null)
const doneCount = computed(() => props.guide.filter((step) => step.done).length)
const lastAssistant = computed(() => [...props.messages].reverse().find((message) => message.role === 'assistant') || null)
const blocked = computed(() => props.remaining <= 0)

const hints = {
    examples: 'A sua página veio da demonstração, com itens de exemplo. Me conte o que você realmente oferece, ou mande a foto da sua tabela, que eu troco os exemplos pelos seus.',
    services: 'Mande uma foto da sua tabela de preços, do cardápio ou de um cartaz, ou escreva cada item com o preço e quanto tempo leva.',
    hours: 'Me diga os dias e horários em que você atende, com o intervalo de almoço se tiver.',
    contact: 'Me passe o telefone e o endereço que vão aparecer na sua página.',
    team: 'Se mais alguém atende com você, me diga o nome de cada pessoa e o que ela faz.',
    rules: 'Posso ajustar de quantos em quantos minutos a agenda anda, a antecedência mínima e até quando dá para agendar.',
    colors: 'Me mande o seu logo ou diga as cores da sua marca, que eu sugiro as cores da página.',
    appointments: 'Se você já tem uma agenda no papel, no caderno ou em outro aplicativo, mande uma foto ou PDF e eu trago os próximos atendimentos.',
}

const intro = computed(() => [
    'Oi! Eu sou o assistente do Marcaí. Eu monto a configuração do seu negócio a partir do que você me escrever ou mandar em foto ou PDF.',
    'Antes de salvar qualquer coisa, eu te mostro um cartão para você conferir, mudar o que quiser e confirmar. Nada entra sem o seu ok.',
    nextStep.value
        ? `Vamos começar por: ${nextStep.value.label.toLowerCase()}. ${hints[nextStep.value.key] || ''}`
        : 'O básico já está pronto. Se quiser, posso trazer a agenda que você já tem ou ajustar alguma coisa.',
])

const introSuggestions = computed(() => pendingSteps.value.slice(0, 4).map((step) => step.prompt))
const suggestions = computed(() => (props.messages.length ? lastAssistant.value?.suggestions || [] : introSuggestions.value))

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
    if (form.processing || blocked.value) {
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

function useSuggestion(text) {
    form.text = text
    nextTick(() => textArea.value?.focus())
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
    <Head title="Assistente com IA" />

    <PanelLayout title="Assistente com IA" subtitle="Configure o seu negócio conversando">
        <section v-if="!enabled" class="surface p-5 sm:p-6 max-w-2xl" data-assistant-off>
            <p class="text-sm text-zinc-600">O assistente não está disponível agora. Dá para configurar tudo pelo menu.</p>
            <Link href="/painel/servicos" class="inline-flex mt-4 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full">Ir para {{ itemsLabel }}</Link>
        </section>

        <div v-else class="max-w-3xl space-y-5">
            <div class="surface-sunken rounded-2xl px-4 py-3 flex flex-wrap items-center justify-between gap-3" data-assistant-limit>
                <div class="min-w-0">
                    <p class="text-sm font-bold text-zinc-800">
                        <template v-if="blocked">Você usou as {{ dailyLimit }} mensagens de hoje</template>
                        <template v-else>Restam {{ remaining }} de {{ dailyLimit }} mensagens hoje</template>
                    </p>
                    <p class="text-xs text-zinc-500">Cada mensagem que você envia conta uma, com ou sem foto. Confirmar e descartar não contam. A conversa some sozinha em {{ retentionDays }} dias.</p>
                </div>
                <button v-if="messages.length" type="button" class="px-3 py-1.5 rounded-full bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50" @click="clearConversation">
                    Apagar conversa
                </button>
            </div>

            <details class="surface rounded-2xl px-4 py-3" :open="!messages.length" data-assistant-guide>
                <summary class="cursor-pointer text-sm font-bold text-zinc-800">
                    O que dá para configurar por aqui
                    <span class="ml-1 text-xs font-semibold text-zinc-500">{{ doneCount }} de {{ guide.length }} prontos</span>
                </summary>
                <ul class="mt-3 space-y-2">
                    <li v-for="step in guide" :key="step.key" class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span
                            class="w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0"
                            :class="step.done ? 'brand-solid' : 'bg-zinc-200 text-zinc-500'"
                            aria-hidden="true"
                        >{{ step.done ? '✓' : '' }}</span>
                        <span class="text-sm text-zinc-700 min-w-0 flex-1 break-words">
                            {{ step.label }}
                            <span v-if="step.optional" class="text-xs text-zinc-400">(opcional)</span>
                        </span>
                        <button
                            type="button"
                            class="px-3 py-1 rounded-full bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50"
                            @click="useSuggestion(step.prompt)"
                        >
                            Fazer agora
                        </button>
                    </li>
                </ul>
            </details>

            <div class="space-y-4" data-assistant-chat>
                <div v-if="!messages.length" class="space-y-2" data-assistant-intro>
                    <p v-for="(bubble, position) in intro" :key="position" class="surface rounded-2xl rounded-tl-md px-4 py-3 text-sm text-zinc-700 max-w-[90%] break-words">
                        {{ bubble }}
                    </p>
                </div>

                <template v-for="message in messages" :key="message.id">
                    <div v-if="message.role === 'user'" class="flex justify-end">
                        <div class="brand-soft rounded-2xl rounded-tr-md px-4 py-3 max-w-[85%]">
                            <p class="text-sm whitespace-pre-line break-words">{{ message.bubbles[0] }}</p>
                            <p v-if="message.attachment" class="text-xs font-semibold mt-1 opacity-80">{{ message.attachment === 'pdf' ? 'PDF enviado' : 'Foto enviada' }}</p>
                        </div>
                    </div>

                    <div v-else class="space-y-2" data-assistant-reply>
                        <p v-for="(bubble, position) in message.bubbles" :key="position" class="surface rounded-2xl rounded-tl-md px-4 py-3 text-sm text-zinc-700 max-w-[90%] whitespace-pre-line break-words">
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
                    </div>
                </template>

                <p v-if="form.processing" class="surface rounded-2xl rounded-tl-md px-4 py-3 text-sm text-zinc-500 w-fit" data-assistant-thinking>
                    {{ form.file ? 'Lendo o arquivo, pode levar até um minuto...' : 'Pensando...' }}
                </p>
            </div>

            <div v-if="suggestions.length && !blocked" class="flex flex-wrap gap-2" data-assistant-suggestions>
                <button
                    v-for="suggestion in suggestions"
                    :key="suggestion"
                    type="button"
                    class="px-3 py-1.5 rounded-full bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50 text-left break-words"
                    @click="useSuggestion(suggestion)"
                >
                    {{ suggestion }}
                </button>
            </div>

            <form class="surface rounded-2xl p-3 sm:p-4 space-y-3 sm:sticky sm:bottom-3" data-assistant-composer @submit.prevent="send">
                <textarea
                    ref="textArea"
                    v-model="form.text"
                    rows="2"
                    maxlength="4000"
                    :disabled="blocked"
                    :placeholder="blocked ? 'Amanhã tem mais mensagens. Até lá, dá para seguir pelo menu.' : 'Escreva aqui. Ex.: atendo de segunda a sexta das 9h às 18h'"
                    class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition disabled:opacity-60"
                    data-assistant-text
                    @keydown.enter.exact.prevent="send"
                />
                <InputError :message="form.errors.text || form.errors.file" />
                <div class="flex flex-wrap items-center gap-2">
                    <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="hidden" @change="pickFile" />
                    <button type="button" :disabled="blocked" class="px-4 py-2 rounded-full bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50 disabled:opacity-60" @click="fileInput?.click()">
                        Foto ou PDF
                    </button>
                    <span v-if="form.file" class="text-xs text-zinc-500 min-w-0 break-all flex-1">
                        {{ form.file.name }}
                        <button type="button" class="ml-1 px-2 py-0.5 rounded-full bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50" @click="clearFile">Tirar</button>
                    </span>
                    <button type="submit" :disabled="form.processing || blocked" class="ml-auto px-5 py-2 brand-solid text-sm font-semibold rounded-full disabled:opacity-60" data-assistant-send>
                        {{ form.processing ? 'Enviando...' : 'Enviar' }}
                    </button>
                </div>
            </form>
        </div>
    </PanelLayout>
</template>
