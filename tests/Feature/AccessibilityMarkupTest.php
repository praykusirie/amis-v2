<?php

// Source-file checks guard against regressions where accessibility markup is
// accidentally removed.  Component rendering is client-side (Inertia/React),
// so we inspect the TypeScript source rather than the HTTP response.

function tsxSource(string $relativePath): string
{
    return file_get_contents(base_path($relativePath));
}

test('auth layout has skip link pointing to main-content', function () {
    $src = tsxSource('resources/js/layouts/auth/auth-simple-layout.tsx');

    expect($src)
        ->toContain('href="#main-content"')
        ->toContain('Skip to main content')
        ->toContain('sr-only');
});

test('auth layout main-content anchor has tabIndex for focus receipt', function () {
    $src = tsxSource('resources/js/layouts/auth/auth-simple-layout.tsx');

    expect($src)
        ->toContain('id="main-content"')
        ->toContain('tabIndex={-1}');
});

test('app layout skip link is present in sidebar header', function () {
    $src = tsxSource('resources/js/components/app-sidebar-header.tsx');

    expect($src)
        ->toContain('href="#main-content"')
        ->toContain('Skip to main content')
        ->toContain('sr-only');
});

test('app-content main-content anchor has tabIndex for focus receipt', function () {
    $src = tsxSource('resources/js/components/app-content.tsx');

    expect($src)
        ->toContain('id="main-content"')
        ->toContain('tabIndex={-1}');
});

test('sidebar trigger has coarse-pointer size class', function () {
    $src = tsxSource('resources/js/components/ui/sidebar.tsx');

    expect($src)->toContain('[@media(pointer:coarse)]:size-11');
});

test('sidebar trigger wires triggerRef for focus return on drawer close', function () {
    $src = tsxSource('resources/js/components/ui/sidebar.tsx');

    expect($src)
        ->toContain('triggerRef')
        ->toContain('onCloseAutoFocus');
});

test('appearance tabs have coarse-pointer min-height', function () {
    $src = tsxSource('resources/js/components/appearance-tabs.tsx');

    expect($src)->toContain('[@media(pointer:coarse)]:min-h-11');
});

test('settings nav buttons have coarse-pointer min-height', function () {
    $src = tsxSource('resources/js/layouts/settings/layout.tsx');

    expect($src)->toContain('[@media(pointer:coarse)]:min-h-11');
});
