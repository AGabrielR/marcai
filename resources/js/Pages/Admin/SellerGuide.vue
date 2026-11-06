<script setup>
import { Head } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import GuideArticle from '@/Components/Guide/GuideArticle.vue'
import { sellerGuide } from '@/guides/seller'
</script>

<template>
    <Head title="Guia do vendedor" />

    <AdminLayout title="Guia do vendedor" subtitle="Uso interno: tem comissão e processo de venda">
        <p class="text-sm text-zinc-600 mb-6 max-w-3xl">
            {{ sellerGuide.intro }}
            Para explicar as funções do sistema ao cliente, use o
            <a href="/guia/servicos" target="_blank" rel="noopener" class="font-semibold text-teal-700 underline underline-offset-2">Guia do Marcaí</a>.
        </p>

        <GuideArticle :guide="sellerGuide" />
    </AdminLayout>
</template>
