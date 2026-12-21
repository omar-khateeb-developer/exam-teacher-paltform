<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();
        $locale = $user?->preferred_locale
            ?? $request->session()->get('locale', 'ar');

        if (! in_array($locale, ['ar', 'en'], true)) {
            $locale = 'ar';
        }

        app()->setLocale($locale);

        $theme = $user?->preferred_theme
            ?? $request->session()->get('theme', 'light');

        $translationsPath = lang_path("{$locale}.json");
        $translations = file_exists($translationsPath)
            ? json_decode((string) file_get_contents($translationsPath), true) ?? []
            : [];

        $memberships = $user
            ? $user->organizationMemberships()
                ->where('status', 'active')
                ->with(['organization:id,name,slug', 'role:id,code,name_ar,name_en'])
                ->get()
                ->map(fn ($m) => [
                    'organization_id' => $m->organization_id,
                    'organization_name' => $m->organization?->name,
                    'role_code' => $m->role?->code,
                    'role_name' => $locale === 'ar' ? $m->role?->name_ar : $m->role?->name_en,
                ])
            : [];

        return [
            ...parent::share($request),
            'locale' => $locale,
            'dir' => $locale === 'ar' ? 'rtl' : 'ltr',
            'theme' => $theme === 'dark' ? 'dark' : 'light',
            'translations' => $translations,
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'preferred_locale' => $user->preferred_locale,
                    'preferred_theme' => $user->preferred_theme,
                ] : null,
                'active_organization_id' => $request->session()->get('active_organization_id'),
                'memberships' => $memberships,
            ],
        ];
    }
}
