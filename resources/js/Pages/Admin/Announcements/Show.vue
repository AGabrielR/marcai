<script setup>
import { Head, Link } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import AnnouncementAttachments from '@/Components/AnnouncementAttachments.vue'
import StatusBadge from '@/Components/StatusBadge.vue'

defineProps({
    announcement: { type: Object, required: true },
    readers: { type: Array, default: () => [] },
})
</script>

<template>
    <Head :title="announcement.title" />

    <AdminLayout :title="announcement.title" :subtitle="`${announcement.audience} · ${announcement.published_at}`">
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="lg:col-span-2 surface p-5 sm:p-6">
                <p class="text-sm text-zinc-700 leading-relaxed whitespace-pre-line break-words">{{ announcement.body }}</p>
                <p v-if="announcement.link_url" class="text-xs text-zinc-500 mt-4 break-all">
                    Botão "{{ announcement.link_label || 'Abrir' }}" → {{ announcement.link_url }}
                </p>
                <AnnouncementAttachments :attachments="announcement.attachments" class="mt-5" />
            </section>

            <section class="space-y-2.5">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-sm font-bold text-zinc-800">Quem leu</h2>
                    <p class="text-xs text-zinc-500">{{ announcement.read }} de {{ announcement.recipients }}</p>
                </div>
                <p v-if="announcement.mode" class="text-xs text-zinc-500">Enviado só para quem vende {{ announcement.mode.toLowerCase() }}.</p>
                <div v-for="reader in readers" :key="reader.id" class="surface-row px-4 py-3 flex flex-wrap items-center gap-x-3 gap-y-1.5">
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-semibold text-zinc-800 break-words">{{ reader.name }}</p>
                        <p v-if="reader.business" class="text-xs text-zinc-500 break-words">{{ reader.business }}</p>
                    </div>
                    <StatusBadge
                        :label="reader.read_at ? `Leu ${reader.read_at}` : 'Ainda não leu'"
                        :color="reader.read_at ? 'green' : 'zinc'"
                    />
                </div>
                <Link href="/admin/comunicados" class="inline-block mt-2 px-4 py-2 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">Voltar</Link>
            </section>
        </div>
    </AdminLayout>
</template>
