import { router } from '@inertiajs/react';

/** Runs an Inertia write and resolves when it finishes, so ConfirmDialog can show its pending state. */
export function inertiaAction(method: 'post' | 'patch' | 'put' | 'delete', url: string, data: Record<string, unknown> = {}): Promise<void> {
    return new Promise((resolve) => {
        router.visit(url, { method, data: data as never, preserveScroll: true, onFinish: () => resolve() });
    });
}
