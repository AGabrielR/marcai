<script setup>
import ThemeToggle from '@/Components/ThemeToggle.vue'
import InstallAppButton from '@/Components/InstallAppButton.vue'
import { computed, onMounted, ref } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { isRobot } from '@/presence'
import { readableOn, readableMuted, readableInk, readableInkDark } from '@/contrast'

defineProps({
    showBack: { type: Boolean, default: false },
})

defineEmits(['back'])

const page = usePage()
const tenant = computed(() => page.props.tenant)
const user = computed(() => page.props.auth?.user)

const belongsHere = computed(
    () => Boolean(user.value) && user.value.tenant_id === page.props.tenant?.id
)

const isStaff = computed(() => Boolean(user.value) && !user.value.tenant_id)

const centralUrl = computed(() => page.props.centralUrl || '/')

function logout() {
    router.post('/logout')
}

const pitchOpen = ref(false)

onMounted(() => {
    if (!tenant.value?.demo_page || user.value || isRobot()) {
        return
    }

    axios.post('/demonstracao/visita').catch(() => {})
})

const brandStyle = computed(() => ({
    '--brand': tenant.value?.primary_color || '#0D9488',
    '--brand-dark': tenant.value?.secondary_color || '#18181B',
    '--brand-contrast': readableOn(tenant.value?.primary_color || '#0D9488'),
    '--brand-dark-contrast': readableOn(tenant.value?.secondary_color || '#18181B'),
    '--brand-dark-muted': readableMuted(tenant.value?.secondary_color || '#18181B'),
    '--brand-ink': readableInk(tenant.value?.primary_color || '#0D9488'),
    '--brand-ink-dark': readableInkDark(tenant.value?.primary_color || '#0D9488'),
}))
</script>

<template>
    <div class="min-h-screen bg-zinc-100 sm:py-8" :style="brandStyle">
        <div class="mx-auto w-full max-w-md bg-white min-h-screen sm:min-h-[44rem] sm:rounded-[32px] sm:shadow-xl sm:shadow-zinc-300/50 sm:overflow-hidden flex flex-col">
            <header class="sticky top-0 z-20 glass px-5 pt-5 pb-3">
                <div class="flex flex-wrap min-[360px]:flex-nowrap items-center gap-x-3 gap-y-2">
                    <button
                        v-if="showBack"
                        type="button"
                        @click="$emit('back')"
                        class="-ml-2 p-2 rounded-full text-zinc-500 active:bg-zinc-100 transition-colors"
                        aria-label="Voltar"
                    >
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m15 19-7-7 7-7" />
                        </svg>
                    </button>

                    <div
                        v-if="!tenant?.logo_url"
                        class="w-10 h-10 rounded-2xl flex items-center justify-center text-base font-bold shrink-0"
                        :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                    >
                        {{ tenant?.name?.charAt(0)?.toUpperCase() }}
                    </div>
                    <img v-else :src="tenant.logo_url" :alt="tenant.name" class="w-10 h-10 rounded-2xl object-cover shrink-0" />

                    <div class="flex-1 min-[360px]:hidden" />

                    <div class="min-w-0 order-last basis-full min-[360px]:order-none min-[360px]:basis-auto min-[360px]:flex-1">
                        <p class="text-[15px] font-bold text-zinc-900 break-words leading-tight line-clamp-2" :title="tenant?.name" data-truncate-ok>{{ tenant?.name }}</p>
                        <p v-if="tenant?.segment" class="text-xs text-zinc-600 break-words">{{ tenant.segment }}</p>
                    </div>

                    <InstallAppButton variant="public" />
                    <ThemeToggle />

                    <Link
                        v-if="!user"
                        href="/login"
                        class="shrink-0 px-3 py-2.5 sm:py-1.5 rounded-full bg-zinc-100 text-xs font-semibold text-zinc-600 hover:text-zinc-800 hover:bg-zinc-200 transition-colors"
                    >
                        Entrar
                    </Link>
                    <Link
                        v-else-if="belongsHere"
                        href="/painel/dashboard"
                        class="shrink-0 px-3 py-2.5 sm:py-1.5 rounded-full bg-zinc-100 text-xs font-semibold brand-text hover:bg-zinc-200 transition-colors"
                    >
                        Meu painel
                    </Link>
                    <a
                        v-else-if="isStaff"
                        :href="centralUrl"
                        class="shrink-0 px-3 py-2.5 sm:py-1.5 rounded-full bg-zinc-100 text-xs font-semibold brand-text hover:bg-zinc-200 transition-colors"
                    >
                        Voltar ao admin
                    </a>
                    <button
                        v-else
                        type="button"
                        @click="logout"
                        class="shrink-0 px-3 py-2.5 sm:py-1.5 rounded-full bg-zinc-100 text-xs font-semibold text-zinc-600 hover:text-zinc-800 hover:bg-zinc-200 transition-colors"
                    >
                        Sair
                    </button>
                </div>

                <slot name="progress" />
            </header>

            <main class="flex-1 px-5 pb-8">
                <div v-if="tenant?.demo_page" class="mt-3 rounded-2xl bg-zinc-100 px-4 py-3 text-xs text-zinc-600" data-demo-banner>
                    <p class="break-words">
                        Esta é uma página de demonstração, feita pelo Marcaí para {{ tenant.name }} ver como ficaria. Os serviços, preços e horários são de exemplo.
                    </p>
                    <button v-if="tenant.demo?.pitch" type="button" @click="pitchOpen = !pitchOpen" class="mt-2 px-3 py-1.5 rounded-xl bg-white border border-zinc-300 font-semibold brand-text hover:bg-zinc-50" data-demo-pitch-toggle>
                        {{ pitchOpen ? 'Fechar' : 'O que muda para o seu negócio' }}
                    </button>
                    <div v-if="pitchOpen" class="mt-2 space-y-2">
                        <ul class="space-y-1.5">
                            <li v-for="line in tenant.demo.pitch" :key="line" class="flex gap-2 text-[13px] text-zinc-700">
                                <span class="brand-text font-bold">✓</span>
                                <span class="break-words">{{ line.charAt(0).toUpperCase() + line.slice(1) }}</span>
                            </li>
                        </ul>
                        <a
                            v-if="tenant.demo.contact_url"
                            :href="tenant.demo.contact_url"
                            target="_blank"
                            rel="noopener"
                            class="inline-block mt-1 px-4 py-2.5 rounded-full text-sm font-semibold brand-solid"
                        >
                            Quero assim no meu negócio
                        </a>
                    </div>
                </div>
                <slot />
            </main>

            <slot name="footer" />
        </div>
    </div>
</template>
