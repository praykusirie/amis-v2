---
paths: ["resources/js/**/*.{ts,tsx}"]
---
# Frontend rules
- Use shadcn/ui components from `@/components/ui`; add new ones with the shadcn CLI, don't hand-copy.
- Tailwind utility classes only; colours from theme tokens, never hex in components.
- Every page handles loading, empty and error states. Forms show inline errors from Inertia.
- Accessible: labels on inputs, focus visible, buttons are `<button>`, 44px minimum touch targets.
- Types for all Inertia page props in `resources/js/types`. No `any`.
- No `dangerouslySetInnerHTML`. Dates shown in Africa/Dar_es_Salaam.
