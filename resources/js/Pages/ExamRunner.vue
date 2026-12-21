<script setup>
import { computed, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';
import { useI18n } from '../composables/useI18n';
import { buildAttemptKey, clearOfflineAttemptState, loadOfflineAttemptState, saveOfflineAttemptState } from '../services/offlineExamStore';

const props = defineProps({
    attemptId: { type: Number, required: true },
});

const page = usePage();
const { t } = useI18n();
const orgId = computed(() => page.props.auth?.active_organization_id);
const userId = computed(() => page.props.auth?.user?.id);

const questions = ref([]);
const currentIndex = ref(0);
const pendingAnswers = ref({});
const pendingEvents = ref([]);
const syncStatus = ref('synced'); // synced|pending|offline|error
const submitted = ref(false);

const currentQuestion = computed(() => questions.value[currentIndex.value] || null);
const storageKey = computed(() => buildAttemptKey(orgId.value || 0, userId.value || 0, props.attemptId));

function headers() {
    return {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        ...(orgId.value ? { 'X-Organization-Id': String(orgId.value) } : {}),
    };
}

onMounted(async () => {
    const cached = await loadOfflineAttemptState(storageKey.value).catch(() => null);
    if (cached?.questions?.length) {
        questions.value = cached.questions;
        pendingAnswers.value = cached.pendingAnswers || {};
        pendingEvents.value = cached.pendingEvents || [];
        if (pendingEvents.value.length || Object.keys(pendingAnswers.value).length) {
            syncStatus.value = navigator.onLine ? 'pending' : 'offline';
        }
    }

    if (navigator.onLine) {
        const res = await fetch(`/api/v1/attempts/${props.attemptId}/offline-bundle`, { headers: headers() });
        if (res.ok) {
            const payload = await res.json();
            questions.value = payload.data.questions || [];
            await saveOfflineAttemptState(storageKey.value, {
                questions: questions.value,
                pendingAnswers: pendingAnswers.value,
                pendingEvents: pendingEvents.value,
            });
        }
    }

    window.addEventListener('online', syncNow);
    window.addEventListener('offline', () => { syncStatus.value = 'offline'; });
});

async function selectAnswer(questionVersionId, answerObj) {
    const key = crypto.randomUUID();
    pendingAnswers.value[questionVersionId] = { question_version_id: questionVersionId, answer: answerObj, idempotency_key: key };
    pendingEvents.value.push({
        idempotency_key: crypto.randomUUID(),
        event_type: 'answer_selected',
        question_id: currentQuestion.value?.question_id || null,
        client_timestamp: new Date().toISOString(),
    });
    syncStatus.value = navigator.onLine ? 'pending' : 'offline';

    await saveOfflineAttemptState(storageKey.value, {
        questions: questions.value,
        pendingAnswers: pendingAnswers.value,
        pendingEvents: pendingEvents.value,
    });

    if (navigator.onLine) {
        await syncNow();
    }
}

async function syncNow() {
    if (!navigator.onLine) {
        syncStatus.value = 'offline';
        return;
    }

    const answers = Object.values(pendingAnswers.value);
    const events = [...pendingEvents.value];
    if (!answers.length && !events.length) {
        syncStatus.value = 'synced';
        return;
    }

    const res = await fetch(`/api/v1/attempts/${props.attemptId}/offline-sync`, {
        method: 'POST',
        headers: headers(),
        body: JSON.stringify({ answers, events, submit: false }),
    });

    if (res.ok) {
        pendingAnswers.value = {};
        pendingEvents.value = [];
        syncStatus.value = 'synced';
        await saveOfflineAttemptState(storageKey.value, {
            questions: questions.value,
            pendingAnswers: {},
            pendingEvents: [],
        });
    } else {
        syncStatus.value = 'error';
    }
}

async function submitExam() {
    await syncNow();
    const res = await fetch(`/api/v1/attempts/${props.attemptId}/submit`, {
        method: 'POST',
        headers: headers(),
    });
    if (res.ok) {
        submitted.value = true;
        await clearOfflineAttemptState(storageKey.value).catch(() => {});
    }
}
</script>

<template>
    <AppLayout>
        <div class="max-w-3xl mx-auto space-y-6">
            <div class="flex items-center justify-between rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-4 py-3">
                <div class="text-sm font-medium">
                    {{ t('exam.progress') }}: {{ questions.length ? currentIndex + 1 : 0 }} / {{ questions.length }}
                </div>
                <span
                    role="status"
                    aria-live="polite"
                    class="rounded-full px-3 py-1 text-xs font-medium bg-slate-100 dark:bg-slate-800"
                >
                    {{ t(`exam.sync_${syncStatus}`) }}
                </span>
            </div>

            <div v-if="submitted" class="rounded-2xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/30 p-6 text-center">
                <h1 class="text-lg font-semibold">{{ t('exam.submitted_title') }}</h1>
            </div>

            <div v-else-if="currentQuestion" class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 space-y-4">
                <h2 class="text-base font-semibold">
                    <bdi>{{ currentQuestion.prompt?.text || currentQuestion.prompt?.incorrect_sentence }}</bdi>
                </h2>

                <div v-if="currentQuestion.question_type === 'mcq' && currentQuestion.options" class="space-y-2">
                    <button
                        v-for="opt in (currentQuestion.options.items || currentQuestion.options)"
                        :key="opt.id"
                        type="button"
                        class="w-full text-start rounded-lg border border-slate-300 dark:border-slate-700 px-4 py-2.5 text-sm hover:border-blue-500"
                        @click="selectAnswer(currentQuestion.question_version_id, { selected_option_id: opt.id })"
                    >
                        <bdi>{{ opt.text }}</bdi>
                    </button>
                </div>

                <div class="flex items-center justify-between pt-4 border-t border-slate-200 dark:border-slate-800">
                    <button
                        type="button"
                        :disabled="currentIndex === 0"
                        class="rounded-lg border border-slate-300 dark:border-slate-700 px-4 py-2 text-sm disabled:opacity-40"
                        @click="currentIndex--"
                    >
                        {{ t('exam.previous') }}
                    </button>

                    <button
                        v-if="currentIndex < questions.length - 1"
                        type="button"
                        class="rounded-lg bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900 px-4 py-2 text-sm"
                        @click="currentIndex++"
                    >
                        {{ t('exam.next') }}
                    </button>

                    <button
                        v-else
                        type="button"
                        class="rounded-lg bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 text-sm font-medium"
                        @click="submitExam"
                    >
                        {{ t('exam.submit') }}
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
