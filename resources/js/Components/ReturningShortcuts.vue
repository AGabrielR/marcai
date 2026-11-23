<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { formatPrice } from '@/format'
import { clearContact } from '@/remembered'

const props = defineProps({
    returning: { type: Object, required: true },
})

const emit = defineEmits(['apply'])

const forgetting = ref(false)

const titles = {
    last: 'Repetir o da última vez',
    usual: 'O de sempre',
}

function summary(shortcut) {
    if (shortcut.items) {
        return shortcut.items.map((item) => `${item.quantity}× ${item.name}`).join(', ')
    }

    return [
        shortcut.service.name,
        shortcut.professional ? `com ${shortcut.professional.name}` : null,
        shortcut.location?.name,
    ].filter(Boolean).join(' · ')
}

function price(shortcut) {
    if (shortcut.items) {
        return shortcut.items.reduce((sum, item) => sum + Number(item.price || 0) * item.quantity, 0)
    }

    return shortcut.service.price
}

function forget() {
    forgetting.value = true
    clearContact()

    router.post('/este-aparelho/esquecer', {}, {
        preserveScroll: true,
        onFinish: () => {
            forgetting.value = false
        },
    })
}
</script>

<template>
    <section class="pt-5" data-returning>
        <p class="text-sm text-zinc-500">
            <span v-if="returning.first_name">Oi, {{ returning.first_name }}! </span>Quer agilizar?
        </p>

        <div class="mt-3 space-y-2.5">
            <button
                v-for="shortcut in returning.shortcuts"
                :key="shortcut.kind"
                type="button"
                @click="emit('apply', shortcut)"
                :data-shortcut="shortcut.kind"
                class="w-full flex items-center gap-4 rounded-3xl surface-sunken px-5 py-4 text-left active:scale-[0.98] transition-transform"
            >
                <span class="w-11 h-11 rounded-2xl brand-soft flex items-center justify-center shrink-0">
                    <svg v-if="shortcut.kind === 'last'" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 12a8 8 0 1 0 2.3-5.7M4 4v4h4" />
                    </svg>
                    <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m12 3 2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.6 6.6 19.5l1.2-6-4.5-4.2 6.1-.7L12 3Z" />
                    </svg>
                </span>

                <span class="min-w-0 flex-1">
                    <span class="block font-semibold text-zinc-900 text-[15px]">{{ titles[shortcut.kind] }}</span>
                    <span class="block text-xs text-zinc-500 break-words">{{ summary(shortcut) }}</span>
                    <span class="block text-xs font-semibold text-zinc-600 mt-0.5">{{ formatPrice(price(shortcut)) }}</span>
                    <span
                        v-for="warning in shortcut.warnings"
                        :key="warning"
                        class="block text-[11px] text-zinc-600 mt-0.5"
                    >
                        {{ warning }}
                    </span>
                </span>

                <svg class="w-5 h-5 text-zinc-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
                </svg>
            </button>
        </div>

        <div class="flex items-center justify-between gap-3 mt-3">
            <p class="text-xs text-zinc-600">Ou escolha abaixo.</p>
            <button
                type="button"
                @click="forget"
                :disabled="forgetting"
                class="px-3 py-1.5 rounded-full bg-zinc-100 text-xs font-semibold text-zinc-600 active:opacity-70 disabled:opacity-50"
                data-forget-device
            >
                Não é você?
            </button>
        </div>
    </section>
</template>
