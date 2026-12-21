<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import { useI18n } from '../../composables/useI18n';

const { t } = useI18n();
const login = ref('');
const password = ref('');
const errorMsg = ref('');
const loading = ref(false);

async function submit() {
    errorMsg.value = '';
    loading.value = true;
    try {
        const res = await fetch('/api/v1/auth/login', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({ login: login.value, password: password.value, issue_token: false }),
        });

        if (!res.ok) {
            const payload = await res.json();
            errorMsg.value = payload?.error?.message || 'Error';
            return;
        }

        router.visit('/');
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <AppLayout>
        <div class="max-w-md mx-auto mt-8 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-sm">
            <h1 class="text-xl font-semibold mb-1">{{ t('auth.login_title') }}</h1>
            <p class="text-sm text-slate-600 dark:text-slate-400 mb-6">{{ t('app.tagline') }}</p>

            <p v-if="errorMsg" role="alert" class="mb-4 rounded-lg bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 px-3 py-2 text-sm">
                {{ errorMsg }}
            </p>

            <form class="space-y-4" @submit.prevent="submit">
                <div>
                    <label for="login-input" class="block text-sm font-medium mb-1">
                        {{ t('auth.email_or_phone') }}
                    </label>
                    <input
                        id="login-input"
                        v-model="login"
                        type="text"
                        required
                        class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-transparent px-3 py-2 text-sm"
                    >
                </div>

                <div>
                    <label for="password-input" class="block text-sm font-medium mb-1">
                        {{ t('auth.password') }}
                    </label>
                    <input
                        id="password-input"
                        v-model="password"
                        type="password"
                        required
                        class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-transparent px-3 py-2 text-sm"
                    >
                </div>

                <button
                    type="submit"
                    :disabled="loading"
                    class="w-full rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-medium py-2.5 text-sm disabled:opacity-50"
                >
                    {{ t('auth.sign_in') }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
