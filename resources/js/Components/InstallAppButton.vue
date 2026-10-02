<script setup>
import { computed, ref } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { installPrompt, isIos, isStandalone, promptInstall } from '@/pwa'
import IosInstallGuide from '@/Components/IosInstallGuide.vue'

defineProps({
    variant: { type: String, default: 'panel' },
})

const showHelp = ref(false)
const page = usePage()
const appName = computed(() => page.props.tenant?.name || 'Marcaí')

const visible = computed(() => !isStandalone.value && (installPrompt.value || isIos.value))

async function click() {
    if (installPrompt.value) {
        await promptInstall()

        return
    }

    showHelp.value = true
}
</script>

<template>
    <button
        v-if="visible"
        type="button"
        title="Instalar como aplicativo"
        aria-label="Instalar como aplicativo"
        class="inline-flex items-center gap-2 rounded-xl transition-colors shrink-0"
        :class="{
            'p-2 sm:px-3 sm:py-1.5 text-xs font-semibold text-zinc-400 hover:text-zinc-700 hover:bg-zinc-100': variant === 'public',
            'px-2 py-2 text-xs font-semibold opacity-70 hover:opacity-100 dock-item': variant === 'dock',
            'p-2 text-zinc-400 hover:text-zinc-700 hover:bg-zinc-100': variant === 'panel',
        }"
        @click="click"
    >
        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" />
        </svg>
        <span v-if="variant === 'public'" class="hidden sm:inline">Instalar</span>
        <span v-else-if="variant === 'dock'">Instalar app</span>
    </button>

    <Teleport to="body">
        <div v-if="showHelp" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center px-4 pb-5 sm:pb-0">
            <div class="absolute inset-0 bg-black/50" @click="showHelp = false" />

            <div class="relative surface w-full max-w-sm p-5 sm:p-6 max-h-[92vh] overflow-y-auto" data-install-help>
                <h2 class="text-base font-bold text-zinc-900">Instalar no iPhone</h2>
                <p class="text-sm text-zinc-500 mt-1 mb-4">
                    Fica um ícone na tela de início, abre em tela cheia e recebe os avisos no celular.
                </p>

                <IosInstallGuide :name="appName" />

                <button
                    type="button"
                    class="mt-5 w-full px-4 py-2.5 rounded-xl brand-solid text-sm font-semibold transition-colors"
                    @click="showHelp = false"
                >
                    Entendi
                </button>
            </div>
        </div>
    </Teleport>
</template>
