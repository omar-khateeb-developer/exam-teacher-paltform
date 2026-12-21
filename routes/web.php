<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function (Request $request) {
    if ($request->user()) {
        return Inertia::render('Dashboard');
    }

    return Inertia::render('Auth/Login');
})->name('home');

Route::middleware('auth')->group(function () {
    Route::get('/exam/{attemptId}', fn (int $attemptId) => Inertia::render('ExamRunner', ['attemptId' => $attemptId]))->name('exam.runner');
    Route::get('/monitor', fn () => Inertia::render('TeacherMonitor'))->name('teacher.monitor');
});

Route::post('/preferences/locale', function (Request $request) {
    $validated = $request->validate(['locale' => ['required', 'in:ar,en']]);
    $request->session()->put('locale', $validated['locale']);
    $request->user()?->update(['preferred_locale' => $validated['locale']]);

    return back();
})->name('preferences.locale');

Route::post('/preferences/theme', function (Request $request) {
    $validated = $request->validate(['theme' => ['required', 'in:light,dark']]);
    $request->session()->put('theme', $validated['theme']);
    $request->user()?->update(['preferred_theme' => $validated['theme']]);

    return back();
})->name('preferences.theme');
