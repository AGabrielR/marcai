<script setup>
import { computed } from 'vue'
import { Head, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import GuideArticle from '@/Components/Guide/GuideArticle.vue'
import { ownerGuide } from '@/guides/owner'

const page = usePage()
const mode = computed(() => (page.props.tenant?.sells_products ? 'p' : 's'))
</script>

<template>
    <Head title="Ajuda" />

    <PanelLayout title="Ajuda">
        <GuideArticle :guide="ownerGuide" :mode="mode" embedded />
    </PanelLayout>
</template>
