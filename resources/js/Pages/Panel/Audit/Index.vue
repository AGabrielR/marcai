<script setup>
import { Head } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import AuditTrail from '@/Components/AuditTrail.vue'

defineProps({
    entries: { type: Object, required: true },
    filters: { type: Object, required: true },
    options: { type: Object, required: true },
})
</script>

<template>
    <Head title="Histórico" />

    <PanelLayout title="Histórico" subtitle="Quem criou, alterou ou removeu cada coisa no seu painel, e quando">
        <AuditTrail :entries="entries" :filters="filters" :options="options" url="/painel/historico" />
    </PanelLayout>
</template>
