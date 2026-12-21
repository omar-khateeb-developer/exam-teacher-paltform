<script setup>
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';
import { useI18n } from '../composables/useI18n';

const page = usePage();
const { t } = useI18n();
const memberships = computed(() => page.props.auth?.memberships || []);
const orgName = ref('');

async function createOrg() {
    if (!orgName.value.trim()) return;
    const res = await fetch('/api/v1/organizations', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        body: JSON.stringify({ name: orgName.value }),
    });
    if (res.ok) {
        orgName.value = '';
        router.reload();
    }
}
</script>

<template>
    <AppLayout>
        <section class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 space-y-4">
            <h1 class="text-xl font-semibold">{{ t('dashboard.welcome') }}</h1>
            <p class="text-sm text-slate-600 dark:text-slate-400">{{ t('dashboard.foundation_ready') }}</p>

            <div v-if="!memberships.length" class="pt-4 border-t border-slate-200 dark:border-slate-800 space-y-3">
                <p class="text-sm font-medium">{{ t('org.create_prompt') }}</p>
                <form class="flex gap-2 max-w-md" @submit.prevent="createOrg">
                    <input
                        v-model="orgName"
                        type="text"
                        required
                        :placeholder="t('org.name')"
                        class="flex-1 rounded-lg border border-slate-300 dark:border-slate-700 bg-transparent px-3 py-2 text-sm"
                    >
                    <button
                        type="submit"
                        class="rounded-lg bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 text-sm font-medium"
                    >
                        {{ t('org.create') }}
                    </button>
                </form>
            </div>
        </section>
    </AppLayout>
</template>
