<script setup>
import { Head, Link } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import AnnouncementAttachments from '@/Components/AnnouncementAttachments.vue'

defineProps({
    announcement: { type: Object, required: true },
    readers: { type: Array, default: () => [] },
})
</script>

<template>
    <Head :title="announcement.title" />

    <PanelLayout :title="announcement.title" :subtitle="`${announcement.audience} · ${announcement.published_at}`">
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="lg:col-span-2 surface p-5 sm:p-6">
                <p class="text-sm text-zinc-700 leading-relaxed whitespace-pre-line break-words">{{ announcement.body }}</p>
                <p v-if="announcement.link_url" class="text-xs text-zinc-500 mt-4 break-all">
                    Botão "{{ announcement.link_label || 'Abrir' }}" → {{ announcement.link_url }}
                </p>
                <AnnouncementAttachments :attachments="announcement.attachments" class="mt-5" />
            </section>

            <section class="space-y-2.5">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-zinc-800">Quem leu</h2>
                    <p class="text-xs text-zinc-500">{{ announcement.read }} de {{ announcement.recipients }}</p>
                </div>
                <div v-for="reader in readers" :key="reader.id" class="surface-row px-4 py-3 flex items-center gap-3">
                    <p class="text-sm font-semibold text-zinc-800 break-words flex-1 min-w-0">{{ reader.name }}</p>
                    <StatusBadge
                        :label="reader.read_at ? `Leu ${reader.read_at}` : 'Ainda não leu'"
                        :color="reader.read_at ? 'green' : 'zinc'"
                    />
                </div>
                <Link href="/painel/comunicados" class="inline-block mt-2 px-4 py-2 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50">Voltar</Link>
            </section>
        </div>
    </PanelLayout>
</template>
