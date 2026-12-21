<script setup>
import { computed, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';
import { useI18n } from '../composables/useI18n';

const page = usePage();
const { t } = useI18n();
const orgId = computed(() => page.props.auth?.active_organization_id);
const pendingReviews = ref([]);
const exams = ref([]);

function headers() {
    return {
        'Content-Type': 'application/json',
        ...(orgId.value ? { 'X-Organization-Id': String(orgId.value) } : {}),
    };
}

onMounted(async () => {
    if (!orgId.value) return;
    const [exRes, revRes] = await Promise.all([
        fetch('/api/v1/examinations', { headers: headers() }),
        fetch('/api/v1/grading/pending', { headers: headers() }),
    ]);
    if (exRes.ok) exams.value = (await exRes.json()).data || [];
    if (revRes.ok) pendingReviews.value = (await revRes.json()).data || [];
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <section class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6">
                <h1 class="text-lg font-semibold mb-3">{{ t('monitor.title') }}</h1>
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    {{ t('monitor.exams_count') }}: {{ exams.length }} | {{ t('monitor.pending_reviews') }}: {{ pendingReviews.length }}
                </p>
            </section>
        </div>
    </AppLayout>
</template>
