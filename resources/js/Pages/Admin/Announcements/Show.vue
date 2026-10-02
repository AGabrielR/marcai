<script setup>
import { Head, Link } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import AnnouncementAttachments from '@/Components/AnnouncementAttachments.vue'

defineProps({
    announcement: { type: Object, required: true },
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

            <section class="surface p-5 sm:p-6 h-fit">
                <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Leitura</p>
                <p class="text-2xl font-bold text-zinc-900 mt-1">{{ announcement.read }} de {{ announcement.recipients }}</p>
                <p class="text-xs text-zinc-500 mt-1">
                    Pessoas que abriram o comunicado. Os nomes ficam com cada negócio.
                </p>
                <p v-if="announcement.mode" class="text-xs text-zinc-500 mt-3">Enviado só para quem vende {{ announcement.mode.toLowerCase() }}.</p>
                <Link href="/admin/comunicados" class="inline-block mt-4 px-4 py-2 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">Voltar</Link>
            </section>
        </div>
    </AdminLayout>
</template>
