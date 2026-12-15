---
paths: ["resources/js/**/*.{ts,tsx}"]
---
# Frontend rules
- Do not hand-copy shadcn/ui components or build a competing component library. Use `@/components/ui`; add new ones with the shadcn CLI.
- Do not use hex colours or inline styles in components. Tailwind utility classes with theme tokens only.
- Do not ship a page without loading, empty and error states, and do not show form errors anywhere but inline from Inertia.
- Do not use clickable non-`<button>` elements, unlabeled inputs, hidden focus rings or touch targets under 44px.
- Do not use `any` or leave Inertia page props untyped. Types live in `resources/js/types`.
- No `dangerouslySetInnerHTML`. Dates shown in Africa/Dar_es_Salaam.
