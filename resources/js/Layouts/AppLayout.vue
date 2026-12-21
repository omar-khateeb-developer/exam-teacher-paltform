<script setup>
import { computed, watchEffect } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useI18n } from '../composables/useI18n';

const page = usePage();
const { locale, dir, t } = useI18n();

const theme = computed(() => page.props.theme || 'light');
const user = computed(() => page.props.auth?.user);
const memberships = computed(() => page.props.auth?.memberships || []);
const activeOrgId = computed(() => page.props.auth?.active_organization_id);

watchEffect(() => {
    document.documentElement.lang = locale.value;
    document.documentElement.dir = dir.value;
    document.documentElement.classList.toggle('dark', theme.value === 'dark');
});

function toggleLocale() {
    const next = locale.value === 'ar' ? 'en' : 'ar';
    router.post('/preferences/locale', { locale: next }, { preserveScroll: true });
}

function toggleTheme() {
    const next = theme.value === 'dark' ? 'light' : 'dark';
    router.post('/preferences/theme', { theme: next }, { preserveScroll: true });
}

async function switchOrganization(event) {
    const organizationId = Number(event.target.value);
    if (!organizationId) return;

    await fetch('/api/v1/context/organization', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        body: JSON.stringify({ organization_id: organizationId }),
    });
    router.reload();
}

async function logout() {
    await fetch('/api/v1/auth/logout', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
    });
    router.visit('/');
}
</script>

<template>
    <div class="min-h-screen flex flex-col">
        <header class="border-b border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900">
            <div class="max-w-6xl mx-auto px-4 py-3 flex items-center justify-between gap-4">
                <div class="font-semibold text-base tracking-tight">
                    {{ t('app.name') }}
                </div>

                <div class="flex items-center gap-3">
                    <select
                        v-if="user && memberships.length"
                        :value="activeOrgId || ''"
                        :aria-label="t('org.active')"
                        class="rounded-lg border border-slate-300 dark:border-slate-700 bg-transparent px-3 py-1.5 text-sm"
                        @change="switchOrganization"
                    >
                        <option value="" disabled>{{ t('org.select') }}</option>
                        <option
                            v-for="m in memberships"
                            :key="m.organization_id"
                            :value="m.organization_id"
                        >
                            {{ m.organization_name }} ({{ m.role_name }})
                        </option>
                    </select>

                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 dark:border-slate-700 px-3 py-1.5 text-sm"
                        @click="toggleLocale"
                    >
                        {{ t('ui.language') }}
                    </button>

                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 dark:border-slate-700 px-3 py-1.5 text-sm"
                        @click="toggleTheme"
                    >
                        {{ theme === 'dark' ? t('ui.theme_light') : t('ui.theme_dark') }}
                    </button>

                    <button
                        v-if="user"
                        type="button"
                        class="rounded-lg bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900 px-3 py-1.5 text-sm"
                        @click="logout"
                    >
                        {{ t('auth.sign_out') }}
                    </button>
                </div>
            </div>
        </header>

        <main class="flex-1 max-w-6xl w-full mx-auto px-4 py-8">
            <slot />
        </main>
    </div>
</template>
