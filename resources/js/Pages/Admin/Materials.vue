<script setup>
import { ref } from 'vue'
import { Head } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'

defineProps({
    materials: { type: Array, default: () => [] },
})

const copied = ref(null)

async function copy(material) {
    try {
        await navigator.clipboard.writeText(material.public_url)
        copied.value = material.key
        setTimeout(() => {
            copied.value = null
        }, 2500)
    } catch {
        copied.value = null
    }
}
</script>

<template>
    <Head title="Materiais" />

    <AdminLayout title="Materiais" subtitle="Cartilhas e apresentações sempre na última versão">
        <p class="text-sm text-zinc-500 mb-6 max-w-2xl">
            Baixe daqui na hora de usar: quando um material muda, a versão nova aparece aqui sozinha. Para o cliente,
            mande o link das cartilhas "Conheça", que abre sempre a versão mais nova.
        </p>

        <div v-if="materials.length" class="grid gap-3 lg:grid-cols-2">
            <div v-for="material in materials" :key="material.key" class="surface-row px-4 sm:px-5 py-4 flex flex-col gap-3" data-material>
                <div class="min-w-0">
                    <p class="font-semibold text-zinc-800 break-words">{{ material.title }}</p>
                    <p class="text-sm text-zinc-500 mt-0.5 break-words">{{ material.description }}</p>
                    <p class="text-xs text-zinc-400 mt-1">Atualizado em {{ material.files[0].updated }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-zinc-100">
                    <a
                        v-for="file in material.files"
                        :key="file.type"
                        :href="file.url"
                        class="px-3 py-2 rounded-xl text-xs font-semibold bg-teal-600 hover:bg-teal-700 text-white transition-colors"
                    >
                        Baixar {{ file.label }} · {{ file.size }}
                    </a>
                    <button
                        v-if="material.public_url"
                        type="button"
                        @click="copy(material)"
                        class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                        data-material-share
                    >
                        {{ copied === material.key ? 'Link copiado!' : 'Copiar link para o cliente' }}
                    </button>
                </div>
            </div>
        </div>

        <EmptyState v-else title="Nenhum material ainda" description="Os materiais aparecem aqui assim que forem publicados." />
    </AdminLayout>
</template>
