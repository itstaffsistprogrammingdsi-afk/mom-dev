# Meet-Go: Handover UI/UX (Bagian 6 & 7)

Dokumen ini dibuat dari source code aktual di branch `main`.
Seluruh kode di bawah adalah versi lengkap yang siap dipakai (bukan potongan).

- Tanggal: 2026-11-13
- Stack: Laravel + Inertia + Vue 3 + Tailwind CSS
- Scope: design system, komponen dasar, layout, editor, dan halaman notulen/topik

## Daftar isi

1. [`resources/css/tokens.css`](#file-1)
2. [`resources/css/app.css`](#file-2)
3. [`tailwind.config.js`](#file-3)
4. [`resources/js/components/ui/button/Button.vue`](#file-4)
5. [`resources/js/components/ui/button/index.ts`](#file-5)
6. [`resources/js/components/ui/input/Input.vue`](#file-6)
7. [`resources/js/components/ui/select/Select.vue`](#file-7)
8. [`resources/js/components/ui/card/Card.vue`](#file-8)
9. [`resources/js/components/ui/card/CardTitle.vue`](#file-9)
10. [`resources/js/components/ui/dialog/DialogContent.vue`](#file-10)
11. [`resources/js/components/ui/dialog/DialogScrollContent.vue`](#file-11)
12. [`resources/js/components/ui/dropdown-menu/DropdownMenuContent.vue`](#file-12)
13. [`resources/js/components/ui/dropdown-menu/DropdownMenuItem.vue`](#file-13)
14. [`resources/js/components/ui/dropdown-menu/DropdownMenuSubContent.vue`](#file-14)
15. [`resources/js/components/ui/badge/Badge.vue`](#file-15)
16. [`resources/js/components/ui/badge/index.ts`](#file-16)
17. [`resources/js/components/TagChip.vue`](#file-17)
18. [`resources/js/components/AvatarGroup.vue`](#file-18)
19. [`resources/js/components/ui/avatar/index.ts`](#file-19)
20. [`resources/js/components/ui/toast/Toast.vue`](#file-20)
21. [`resources/js/components/ui/toast/ToastViewport.vue`](#file-21)
22. [`resources/js/components/ui/skeleton/Skeleton.vue`](#file-22)
23. [`resources/js/components/Pagination.vue`](#file-23)
24. [`resources/js/components/StatusBadge.vue`](#file-24)
25. [`resources/js/components/AttendanceBadge.vue`](#file-25)
26. [`resources/js/components/DocumentTypeBadge.vue`](#file-26)
27. [`resources/js/components/EmptyState.vue`](#file-27)
28. [`resources/js/components/ConfirmDialog.vue`](#file-28)
29. [`resources/js/components/FlashMessages.vue`](#file-29)
30. [`resources/js/composables/useToast.ts`](#file-30)
31. [`resources/js/components/AppLogo.vue`](#file-31)
32. [`resources/js/components/AppSidebar.vue`](#file-32)
33. [`resources/js/components/AppSidebarHeader.vue`](#file-33)
34. [`resources/js/components/NavMain.vue`](#file-34)
35. [`resources/js/components/NavUser.vue`](#file-35)
36. [`resources/js/components/UserInfo.vue`](#file-36)
37. [`resources/js/components/PageHeader.vue`](#file-37)
38. [`resources/js/components/KeyboardShortcutsDialog.vue`](#file-38)
39. [`resources/js/components/minutes/MinutesCanvas.vue`](#file-39)
40. [`resources/js/components/minutes/MinutesSheet.vue`](#file-40)
41. [`resources/js/components/QuickNoteComposer.vue`](#file-41)
42. [`resources/js/components/QuickNoteMentionChip.vue`](#file-42)
43. [`resources/js/components/QuickNoteResponseDialog.vue`](#file-43)
44. [`resources/js/lib/mentions.ts`](#file-44)
45. [`resources/js/lib/tiptap.ts`](#file-45)
46. [`resources/js/components/editor/slashCommand.ts`](#file-46)
47. [`resources/js/components/editor/EditorSkeleton.vue`](#file-47)
48. [`resources/js/components/MeetingEditor.vue`](#file-48)
49. [`resources/js/layouts/AppLayout.vue`](#file-49)
50. [`resources/js/lib/labels.ts`](#file-50)
51. [`resources/js/pages/Meetings/Index.vue`](#file-51)
52. [`resources/js/pages/Meetings/Create.vue`](#file-52)
53. [`resources/js/pages/Meetings/Edit.vue`](#file-53)
54. [`resources/js/pages/Meetings/Show.vue`](#file-54)
55. [`resources/js/pages/QuickNotes/Index.vue`](#file-55)
56. [`resources/js/pages/QuickNotes/Create.vue`](#file-56)
57. [`resources/js/pages/QuickNotes/Edit.vue`](#file-57)
58. [`resources/js/pages/QuickNotes/Show.vue`](#file-58)
59. [`resources/js/pages/Topics/Index.vue`](#file-59)
60. [`resources/js/pages/Topics/Show.vue`](#file-60)
61. [Bagian 7: Rekomendasi UX tambahan](#bagian-7)

---

## Bagian 6: Kode lengkap per file

<a id="file-1"></a>
### 1. `resources/css/tokens.css`

> Catatan: Sumber tunggal warna, radius, spacing, tipografi, motion, shadow, dan dark mode.

````css
/* -------------------------------------------------------------------------- */
/*  MoM design tokens                                                         */
/*  Sumber tunggal untuk warna, radius, shadow, spacing, tipografi, dan motion. */
/* -------------------------------------------------------------------------- */

:root {
    color-scheme: light;

    /* Surfaces ------------------------------------------------------------- */
    --background: 216 33% 97%;
    --foreground: 221 38% 15%;
    --surface: 0 0% 100%;
    --surface-foreground: 221 38% 15%;
    --card: 0 0% 100%;
    --card-foreground: 221 38% 15%;
    --popover: 0 0% 100%;
    --popover-foreground: 221 38% 15%;

    /* Text roles: primary, secondary, tertiary ---------------------------- */
    --muted-foreground: 219 19% 40%;
    --faint-foreground: 219 15% 45%;

    /* Brand --------------------------------------------------------------- */
    --primary: 222 69% 46%;
    --primary-foreground: 0 0% 100%;

    /* Neutral controls ---------------------------------------------------- */
    --secondary: 216 38% 95%;
    --secondary-foreground: 219 30% 22%;
    --muted: 217 40% 96%;
    --accent: 218 76% 95%;
    --accent-foreground: 221 63% 32%;

    /* Feedback ------------------------------------------------------------ */
    --destructive: 355 65% 47%;
    --destructive-foreground: 0 0% 100%;
    --destructive-soft: 355 100% 96%;
    --destructive-strong: 353 72% 38%;
    --success: 155 72% 29%;
    --success-soft: 150 47% 94%;
    --success-strong: 152 71% 23%;
    --warning: 36 100% 35%;
    --warning-soft: 37 100% 94%;
    --warning-strong: 33 100% 24%;
    --info: 208 73% 42%;
    --info-soft: 207 75% 95%;
    --info-strong: 208 75% 34%;

    /* AI summary: satu aksen khas, tanpa gradien --------------------------- */
    --ai: 249 47% 56%;
    --ai-foreground: 250 42% 40%;
    --ai-soft: 253 64% 96%;
    --ai-border: 254 68% 90%;

    /* Tag types ----------------------------------------------------------- */
    --tag-person: 219 69% 39%;
    --tag-person-soft: 218 92% 95%;
    --tag-person-border: 218 85% 90%;
    --tag-division: 175 80% 22%;
    --tag-division-soft: 167 47% 93%;
    --tag-division-border: 167 47% 85%;
    --tag-topic: 36 100% 24%;
    --tag-topic-soft: 39 100% 93%;
    --tag-topic-border: 40 74% 83%;

    /* Borders and focus --------------------------------------------------- */
    --border: 219 32% 91%;
    --input: 216 31% 87%;
    --ring: 222 69% 46%;

    /* Sidebar ------------------------------------------------------------- */
    --sidebar-background: 217 44% 96%;
    --sidebar-foreground: 218 22% 31%;
    --sidebar-primary: 222 69% 46%;
    --sidebar-primary-foreground: 0 0% 100%;
    --sidebar-accent: 218 47% 93%;
    --sidebar-accent-foreground: 218 43% 19%;
    --sidebar-border: 216 33% 91%;
    --sidebar-ring: 222 69% 46%;

    /* Charts -------------------------------------------------------------- */
    --chart-1: 222 69% 46%;
    --chart-2: 175 65% 32%;
    --chart-3: 36 100% 35%;
    --chart-4: 355 65% 47%;
    --chart-5: 249 47% 56%;

    /* Radius: 8 / 12 / 16 / 24 / pill ------------------------------------- */
    --radius: 0.75rem;
    --radius-xs: 0.5rem;
    --radius-sm: 0.5rem;
    --radius-md: 0.75rem;
    --radius-lg: 1rem;
    --radius-xl: 1rem;
    --radius-2xl: 1.5rem;
    --radius-3xl: 2rem;
    --radius-pill: 9999px;

    /* Layout rhythm ------------------------------------------------------- */
    --page-gutter: 1.5rem;
    --page-gutter-lg: 2rem;
    --section-gap: 1.5rem;
    --card-padding: 1.25rem;
    --card-padding-lg: 1.5rem;
    --reading-measure: 68ch;

    /* Typography ---------------------------------------------------------- */
    --font-sans: 'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
    --text-display: 2.25rem;
    --text-title: 1.875rem;
    --text-heading: 1.5rem;
    --text-subheading: 1.25rem;
    --text-body: 1rem;
    --text-small: 0.875rem;
    --text-meta: 0.75rem;
    --leading-tight: 1.2;
    --leading-snug: 1.45;
    --leading-body: 1.7;

    /* Motion -------------------------------------------------------------- */
    --duration-fast: 150ms;
    --duration-base: 200ms;
    --duration-slow: 250ms;
    --ease-out: cubic-bezier(0.22, 1, 0.36, 1);
    --ease-in-out: cubic-bezier(0.4, 0, 0.2, 1);

    /* Elevation ----------------------------------------------------------- */
    --shadow-color: 221 38% 15%;
}

.dark {
    color-scheme: dark;

    /* Surfaces ------------------------------------------------------------ */
    --background: 215 35% 7%;
    --foreground: 217 39% 94%;
    --surface: 217 35% 10%;
    --surface-foreground: 217 39% 94%;
    --card: 217 35% 10%;
    --card-foreground: 217 39% 94%;
    --popover: 215 35% 12%;
    --popover-foreground: 217 39% 94%;

    /* Text roles ---------------------------------------------------------- */
    --muted-foreground: 215 20% 67%;
    --faint-foreground: 216 18% 61%;

    /* Brand --------------------------------------------------------------- */
    --primary: 220 81% 69%;
    --primary-foreground: 219 51% 9%;

    /* Neutral controls ---------------------------------------------------- */
    --secondary: 215 32% 15%;
    --secondary-foreground: 217 43% 90%;
    --muted: 214 33% 12%;
    --accent: 216 43% 18%;
    --accent-foreground: 219 100% 91%;

    /* Feedback ------------------------------------------------------------ */
    --destructive: 355 80% 71%;
    --destructive-foreground: 349 44% 7%;
    --destructive-soft: 353 36% 13%;
    --destructive-strong: 355 100% 85%;
    --success: 151 50% 53%;
    --success-soft: 157 45% 11%;
    --success-strong: 152 58% 71%;
    --warning: 35 73% 59%;
    --warning-soft: 37 38% 12%;
    --warning-strong: 37 81% 75%;
    --info: 206 74% 63%;
    --info-soft: 208 51% 14%;
    --info-strong: 207 81% 79%;

    /* AI summary ---------------------------------------------------------- */
    --ai: 251 100% 83%;
    --ai-foreground: 251 100% 91%;
    --ai-soft: 252 35% 14%;
    --ai-border: 251 34% 30%;

    /* Tag types ----------------------------------------------------------- */
    --tag-person: 220 100% 83%;
    --tag-person-soft: 220 48% 17%;
    --tag-person-border: 220 45% 28%;
    --tag-division: 169 58% 68%;
    --tag-division-soft: 176 47% 11%;
    --tag-division-border: 173 38% 23%;
    --tag-topic: 39 82% 71%;
    --tag-topic-soft: 38 46% 12%;
    --tag-topic-border: 37 47% 24%;

    /* Borders and focus --------------------------------------------------- */
    --border: 215 33% 20%;
    --input: 215 30% 24%;
    --ring: 222 100% 78%;

    /* Sidebar ------------------------------------------------------------- */
    --sidebar-background: 215 40% 6%;
    --sidebar-foreground: 214 23% 74%;
    --sidebar-primary: 220 81% 69%;
    --sidebar-primary-foreground: 219 51% 9%;
    --sidebar-accent: 215 35% 13%;
    --sidebar-accent-foreground: 215 61% 94%;
    --sidebar-border: 215 33% 15%;
    --sidebar-ring: 222 100% 78%;

    /* Charts -------------------------------------------------------------- */
    --chart-1: 220 81% 69%;
    --chart-2: 169 58% 68%;
    --chart-3: 39 82% 71%;
    --chart-4: 355 80% 71%;
    --chart-5: 251 100% 83%;

    /* Elevation ----------------------------------------------------------- */
    --shadow-color: 0 0% 0%;
}
````

<a id="file-2"></a>
### 2. `resources/css/app.css`

> Catatan: Base layer, styling editor, popover mention, dan aturan reduced motion.

````css
@import './tokens.css';

@tailwind base;
@tailwind components;
@tailwind utilities;

@layer base {
    * {
        @apply border-border;
    }

    html {
        -webkit-text-size-adjust: 100%;
    }

    body {
        @apply bg-background font-sans text-foreground antialiased;
        font-feature-settings:
            'cv02' 1,
            'cv03' 1,
            'cv04' 1,
            'cv11' 1;
        text-rendering: optimizeLegibility;
    }

    ::selection {
        background-color: hsl(var(--primary) / 0.18);
        color: hsl(var(--foreground));
    }

    :focus-visible {
        outline: 2px solid hsl(var(--ring));
        outline-offset: 2px;
    }

    @media (prefers-reduced-motion: reduce) {
        *,
        *::before,
        *::after {
            animation-duration: 0.01ms !important;
            animation-iteration-count: 1 !important;
            transition-duration: 0.01ms !important;
        }
    }
}

@layer components {
    .meeting-editor .ProseMirror {
        width: 100%;
        max-width: var(--reading-measure);
        min-height: 32rem;
        margin-inline: auto;
        padding: 2rem clamp(1.25rem, 4vw, 3.5rem) 4rem;
        color: hsl(var(--foreground));
        font-size: var(--text-body);
        line-height: var(--leading-body);
        outline: none;
    }

    .meeting-editor[data-readonly='true'] .ProseMirror {
        min-height: 0;
    }

    .meeting-editor .ProseMirror:focus-visible {
        outline: 2px solid hsl(var(--ring));
        outline-offset: -2px;
        border-radius: var(--radius-sm);
    }

    .meeting-editor .ProseMirror > * + * {
        margin-top: 1rem;
    }

    .meeting-editor .ProseMirror h1,
    .meeting-editor .ProseMirror h2,
    .meeting-editor .ProseMirror h3 {
        color: hsl(var(--foreground));
        font-weight: 600;
        line-height: var(--leading-tight);
        letter-spacing: -0.01em;
    }

    .meeting-editor .ProseMirror h1 {
        margin-top: 2.25rem;
        font-size: 2rem;
    }

    .meeting-editor .ProseMirror h2 {
        margin-top: 2rem;
        font-size: 1.5rem;
    }

    .meeting-editor .ProseMirror h3 {
        margin-top: 1.5rem;
        font-size: 1.25rem;
    }

    .meeting-editor .ProseMirror h1:first-child,
    .meeting-editor .ProseMirror h2:first-child,
    .meeting-editor .ProseMirror h3:first-child {
        margin-top: 0;
    }

    .meeting-editor .ProseMirror p {
        margin: 0;
    }

    .meeting-editor .ProseMirror strong {
        font-weight: 600;
    }

    .meeting-editor .ProseMirror ul,
    .meeting-editor .ProseMirror ol {
        padding-left: 1.5rem;
    }

    .meeting-editor .ProseMirror li {
        margin-top: 0.35rem;
    }

    .meeting-editor .ProseMirror li > p {
        margin: 0;
    }

    .meeting-editor .ProseMirror ul {
        list-style: disc;
    }

    .meeting-editor .ProseMirror ol {
        list-style: decimal;
    }

    .meeting-editor .ProseMirror ul[data-type='taskList'] {
        list-style: none;
        padding-left: 0;
    }

    .meeting-editor .ProseMirror ul[data-type='taskList'] li {
        display: flex;
        gap: 0.625rem;
        align-items: flex-start;
    }

    .meeting-editor .ProseMirror ul[data-type='taskList'] li > label {
        margin-top: 0.2rem;
    }

    .meeting-editor .ProseMirror ul[data-type='taskList'] input[type='checkbox'] {
        accent-color: hsl(var(--primary));
    }

    .meeting-editor .ProseMirror blockquote {
        border-left: 2px solid hsl(var(--primary) / 0.35);
        padding-left: 1rem;
        color: hsl(var(--muted-foreground));
    }

    .meeting-editor .ProseMirror code {
        border-radius: var(--radius-sm);
        background: hsl(var(--muted));
        padding: 0.15rem 0.35rem;
        font-size: 0.9em;
    }

    .meeting-editor .ProseMirror pre {
        overflow-x: auto;
        border-radius: var(--radius-sm);
        background: hsl(var(--muted));
        padding: 1rem;
    }

    .meeting-editor .ProseMirror pre code {
        background: transparent;
        padding: 0;
    }

    .meeting-editor .ProseMirror hr {
        margin: 2rem 0;
        border: 0;
        border-top: 1px solid hsl(var(--border));
    }

    .meeting-editor .ProseMirror img {
        display: block;
        max-width: 100%;
        height: auto;
        margin: 1rem auto;
        border: 1px solid hsl(var(--border));
        border-radius: var(--radius-md);
    }

    .meeting-editor[data-readonly='false'] .ProseMirror img.ProseMirror-selectednode {
        outline: 2px solid hsl(var(--ring));
        outline-offset: 2px;
    }

    .meeting-editor[data-readonly='true'] .ProseMirror img.ProseMirror-selectednode {
        outline: none;
    }

    .meeting-editor .ProseMirror a {
        color: hsl(var(--primary));
        text-decoration: underline;
        text-underline-offset: 3px;
    }

    .meeting-editor .ProseMirror a:hover {
        color: hsl(var(--accent-foreground));
    }

    .meeting-editor .ProseMirror .tableWrapper {
        overflow-x: auto;
    }

    .meeting-editor .ProseMirror table:has(th:nth-child(8)) {
        min-width: 920px !important;
    }

    .meeting-editor .ProseMirror table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        margin: 1rem 0;
        font-size: var(--text-small);
    }

    .meeting-editor .ProseMirror th,
    .meeting-editor .ProseMirror td {
        border: 1px solid hsl(var(--border));
        padding: 0.625rem 0.75rem;
        vertical-align: top;
    }

    .meeting-editor .ProseMirror th {
        background: hsl(var(--muted));
        font-weight: 600;
        text-align: left;
    }

    .meeting-editor .ProseMirror p.is-editor-empty:first-child::before {
        content: attr(data-placeholder);
        float: left;
        height: 0;
        color: hsl(var(--faint-foreground));
        pointer-events: none;
    }

    .meeting-editor .mention {
        display: inline;
        border-radius: 9999px;
        border: 1px solid transparent;
        padding: 0.08rem 0.45rem;
        font-weight: 500;
        white-space: nowrap;
        -webkit-box-decoration-break: clone;
        box-decoration-break: clone;
    }

    .meeting-editor .mention[data-mention-type='person'] {
        border-color: hsl(var(--tag-person-border));
        background: hsl(var(--tag-person-soft));
        color: hsl(var(--tag-person));
    }

    .meeting-editor .mention[data-mention-type='division'] {
        border-color: hsl(var(--tag-division-border));
        background: hsl(var(--tag-division-soft));
        color: hsl(var(--tag-division));
    }

    .meeting-editor .mention[data-mention-type='topic'] {
        border-color: hsl(var(--tag-topic-border));
        background: hsl(var(--tag-topic-soft));
        color: hsl(var(--tag-topic));
    }

    .meeting-editor .mention[data-response-hours]::after {
        content: ' · maks ' attr(data-response-hours) ' jam';
        font-size: 0.85em;
        font-weight: 500;
        opacity: 0.75;
    }

    .meeting-editor .collaboration-cursor__caret {
        position: relative;
        margin-left: -1px;
        margin-right: -1px;
        border-left: 2px solid;
        pointer-events: none;
        word-break: normal;
    }

    .meeting-editor .collaboration-cursor__label {
        position: absolute;
        top: -0.9rem;
        left: -1px;
        border-radius: var(--radius-sm) var(--radius-sm) var(--radius-sm) 0;
        padding: 0.2rem 0.35rem;
        color: white;
        font-size: 10px;
        font-weight: 500;
        line-height: 1;
        white-space: nowrap;
        user-select: none;
    }
}

.mention-suggestion {
    position: absolute;
    z-index: 90;
    width: 20rem;
    max-height: 17rem;
    overflow-y: auto;
    padding: 0.375rem;
    border: 1px solid hsl(var(--border) / 0.8);
    border-radius: var(--radius-md);
    background: hsl(var(--popover));
    color: hsl(var(--popover-foreground));
    box-shadow:
        0 16px 40px -12px hsl(var(--shadow-color) / 0.2),
        0 4px 12px -4px hsl(var(--shadow-color) / 0.1);
    animation: mention-in var(--duration-fast) var(--ease-out);
}

@keyframes mention-in {
    from {
        opacity: 0;
        transform: translateY(-4px) scale(0.98);
    }

    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.mention-suggestion-item {
    display: flex;
    width: 100%;
    cursor: pointer;
    align-items: center;
    gap: 0.625rem;
    border: 0;
    border-radius: var(--radius-sm);
    background: transparent;
    padding: 0.5rem 0.625rem;
    color: hsl(var(--foreground));
    font-family: inherit;
    font-size: var(--text-small);
    text-align: left;
}

.mention-suggestion-item[data-selected='true'],
.mention-suggestion-item:hover {
    background: hsl(var(--accent));
}

.mention-suggestion-item:focus-visible {
    outline: 2px solid hsl(var(--ring));
    outline-offset: 1px;
}

.slash-suggestion-icon {
    display: inline-flex;
    width: 1.75rem;
    height: 1.75rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    background: hsl(var(--muted));
    color: hsl(var(--muted-foreground));
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 0.75rem;
    font-weight: 600;
}

.mention-suggestion-avatar {
    display: inline-flex;
    width: 1.75rem;
    height: 1.75rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    background: hsl(var(--tag-person-soft));
    color: hsl(var(--tag-person));
    font-size: 0.625rem;
    font-weight: 600;
}

.mention-suggestion-type {
    display: inline-flex;
    width: 1.75rem;
    height: 1.75rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    font-size: 0.75rem;
    font-weight: 600;
}

.mention-suggestion-type[data-type='division'] {
    background: hsl(var(--tag-division-soft));
    color: hsl(var(--tag-division));
}

.mention-suggestion-type[data-type='topic'] {
    background: hsl(var(--tag-topic-soft));
    color: hsl(var(--tag-topic));
}

.mention-suggestion-copy {
    display: flex;
    min-width: 0;
    flex: 1;
    flex-direction: column;
    gap: 0.125rem;
}

.mention-suggestion-label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-weight: 500;
}

.mention-suggestion-hint {
    color: hsl(var(--muted-foreground));
    font-size: var(--text-meta);
}

.mention-suggestion-empty {
    padding: 1rem;
    color: hsl(var(--muted-foreground));
    font-size: var(--text-small);
    text-align: center;
}

@keyframes page-enter {
    from {
        opacity: 0;
    }

    to {
        opacity: 1;
    }
}

.page-enter {
    animation: page-enter var(--duration-base) var(--ease-out);
}

@media (max-width: 640px) {
    .meeting-editor .ProseMirror {
        padding: 1.5rem 1rem 3rem;
    }

    .mention-suggestion {
        width: min(20rem, calc(100vw - 2rem));
    }
}
````

<a id="file-3"></a>
### 3. `tailwind.config.js`

> Catatan: Pemetaan design token ke utilitas Tailwind, termasuk alias untuk komponen lama.

````js
import defaultTheme from 'tailwindcss/defaultTheme';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: ['class'],
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.{vue,js,ts,jsx,tsx}',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
            },
            fontSize: {
                display: ['var(--text-display)', { lineHeight: 'var(--leading-tight)', letterSpacing: '-0.02em' }],
                title: ['var(--text-title)', { lineHeight: 'var(--leading-tight)', letterSpacing: '-0.015em' }],
                heading: ['var(--text-heading)', { lineHeight: 'var(--leading-snug)', letterSpacing: '-0.01em' }],
                subheading: ['var(--text-subheading)', { lineHeight: 'var(--leading-snug)', letterSpacing: '-0.005em' }],
                body: ['var(--text-body)', { lineHeight: 'var(--leading-body)' }],
                small: ['var(--text-small)', { lineHeight: 'var(--leading-snug)' }],
                meta: ['var(--text-meta)', { lineHeight: 'var(--leading-snug)' }],
            },
            borderRadius: {
                xs: 'var(--radius-xs)',
                sm: 'var(--radius-sm)',
                md: 'var(--radius-md)',
                lg: 'var(--radius-lg)',
                xl: 'var(--radius-xl)',
                '2xl': 'var(--radius-2xl)',
                '3xl': 'var(--radius-3xl)',
                pill: 'var(--radius-pill)',
                control: 'var(--radius-md)',
                panel: 'var(--radius-lg)',
                dialog: 'var(--radius-xl)',
            },
            spacing: {
                page: 'var(--page-gutter)',
                'page-lg': 'var(--page-gutter-lg)',
                section: 'var(--section-gap)',
                card: 'var(--card-padding)',
                'card-lg': 'var(--card-padding-lg)',
            },
            maxWidth: {
                reading: 'var(--reading-measure)',
            },
            boxShadow: {
                'soft-xs': '0 1px 2px 0 hsl(var(--shadow-color) / 0.04)',
                'soft-sm': '0 1px 3px 0 hsl(var(--shadow-color) / 0.05), 0 1px 2px -1px hsl(var(--shadow-color) / 0.05)',
                'soft-md': '0 4px 12px -2px hsl(var(--shadow-color) / 0.08), 0 2px 6px -2px hsl(var(--shadow-color) / 0.05)',
                'soft-lg': '0 12px 32px -8px hsl(var(--shadow-color) / 0.12), 0 4px 12px -4px hsl(var(--shadow-color) / 0.06)',
                'soft-xl': '0 24px 64px -16px hsl(var(--shadow-color) / 0.16), 0 8px 24px -12px hsl(var(--shadow-color) / 0.08)',
                popover: '0 12px 32px -8px hsl(var(--shadow-color) / 0.16), 0 4px 12px -4px hsl(var(--shadow-color) / 0.08)',
                modal: '0 32px 80px -24px hsl(var(--shadow-color) / 0.3), 0 12px 32px -12px hsl(var(--shadow-color) / 0.16)',
                focus: '0 0 0 4px hsl(var(--ring) / 0.18)',
                card: '0 1px 3px 0 hsl(var(--shadow-color) / 0.05), 0 1px 2px -1px hsl(var(--shadow-color) / 0.05)',
            },
            transitionDuration: {
                fast: 'var(--duration-fast)',
                base: 'var(--duration-base)',
                slow: 'var(--duration-slow)',
                popover: 'var(--duration-base)',
                dialog: 'var(--duration-slow)',
            },
            transitionTimingFunction: {
                'out-soft': 'var(--ease-out)',
                'in-out-soft': 'var(--ease-in-out)',
                ui: 'var(--ease-out)',
            },
            colors: {
                background: 'hsl(var(--background) / <alpha-value>)',
                foreground: 'hsl(var(--foreground) / <alpha-value>)',
                surface: {
                    DEFAULT: 'hsl(var(--surface) / <alpha-value>)',
                    foreground: 'hsl(var(--surface-foreground) / <alpha-value>)',
                },
                card: {
                    DEFAULT: 'hsl(var(--card) / <alpha-value>)',
                    foreground: 'hsl(var(--card-foreground) / <alpha-value>)',
                },
                popover: {
                    DEFAULT: 'hsl(var(--popover) / <alpha-value>)',
                    foreground: 'hsl(var(--popover-foreground) / <alpha-value>)',
                },
                primary: {
                    DEFAULT: 'hsl(var(--primary) / <alpha-value>)',
                    foreground: 'hsl(var(--primary-foreground) / <alpha-value>)',
                },
                secondary: {
                    DEFAULT: 'hsl(var(--secondary) / <alpha-value>)',
                    foreground: 'hsl(var(--secondary-foreground) / <alpha-value>)',
                },
                muted: {
                    DEFAULT: 'hsl(var(--muted) / <alpha-value>)',
                    foreground: 'hsl(var(--muted-foreground) / <alpha-value>)',
                },
                subtle: {
                    foreground: 'hsl(var(--faint-foreground) / <alpha-value>)',
                },
                accent: {
                    DEFAULT: 'hsl(var(--accent) / <alpha-value>)',
                    foreground: 'hsl(var(--accent-foreground) / <alpha-value>)',
                },
                destructive: {
                    DEFAULT: 'hsl(var(--destructive) / <alpha-value>)',
                    foreground: 'hsl(var(--destructive-foreground) / <alpha-value>)',
                    soft: 'hsl(var(--destructive-soft) / <alpha-value>)',
                    strong: 'hsl(var(--destructive-strong) / <alpha-value>)',
                },
                success: {
                    DEFAULT: 'hsl(var(--success) / <alpha-value>)',
                    soft: 'hsl(var(--success-soft) / <alpha-value>)',
                    strong: 'hsl(var(--success-strong) / <alpha-value>)',
                },
                warning: {
                    DEFAULT: 'hsl(var(--warning) / <alpha-value>)',
                    soft: 'hsl(var(--warning-soft) / <alpha-value>)',
                    strong: 'hsl(var(--warning-strong) / <alpha-value>)',
                },
                info: {
                    DEFAULT: 'hsl(var(--info) / <alpha-value>)',
                    soft: 'hsl(var(--info-soft) / <alpha-value>)',
                    strong: 'hsl(var(--info-strong) / <alpha-value>)',
                },
                ai: {
                    DEFAULT: 'hsl(var(--ai) / <alpha-value>)',
                    foreground: 'hsl(var(--ai-foreground) / <alpha-value>)',
                    soft: 'hsl(var(--ai-soft) / <alpha-value>)',
                    surface: 'hsl(var(--ai-soft) / <alpha-value>)',
                    border: 'hsl(var(--ai-border) / <alpha-value>)',
                },
                person: {
                    DEFAULT: 'hsl(var(--tag-person) / <alpha-value>)',
                    surface: 'hsl(var(--tag-person-soft) / <alpha-value>)',
                    border: 'hsl(var(--tag-person-border) / <alpha-value>)',
                },
                division: {
                    DEFAULT: 'hsl(var(--tag-division) / <alpha-value>)',
                    surface: 'hsl(var(--tag-division-soft) / <alpha-value>)',
                    border: 'hsl(var(--tag-division-border) / <alpha-value>)',
                },
                topic: {
                    DEFAULT: 'hsl(var(--tag-topic) / <alpha-value>)',
                    surface: 'hsl(var(--tag-topic-soft) / <alpha-value>)',
                    border: 'hsl(var(--tag-topic-border) / <alpha-value>)',
                },
                tag: {
                    person: 'hsl(var(--tag-person) / <alpha-value>)',
                    'person-soft': 'hsl(var(--tag-person-soft) / <alpha-value>)',
                    'person-border': 'hsl(var(--tag-person-border) / <alpha-value>)',
                    division: 'hsl(var(--tag-division) / <alpha-value>)',
                    'division-soft': 'hsl(var(--tag-division-soft) / <alpha-value>)',
                    'division-border': 'hsl(var(--tag-division-border) / <alpha-value>)',
                    topic: 'hsl(var(--tag-topic) / <alpha-value>)',
                    'topic-soft': 'hsl(var(--tag-topic-soft) / <alpha-value>)',
                    'topic-border': 'hsl(var(--tag-topic-border) / <alpha-value>)',
                },
                border: 'hsl(var(--border) / <alpha-value>)',
                input: 'hsl(var(--input) / <alpha-value>)',
                ring: 'hsl(var(--ring) / <alpha-value>)',
                chart: {
                    1: 'hsl(var(--chart-1) / <alpha-value>)',
                    2: 'hsl(var(--chart-2) / <alpha-value>)',
                    3: 'hsl(var(--chart-3) / <alpha-value>)',
                    4: 'hsl(var(--chart-4) / <alpha-value>)',
                    5: 'hsl(var(--chart-5) / <alpha-value>)',
                },
                sidebar: {
                    DEFAULT: 'hsl(var(--sidebar-background) / <alpha-value>)',
                    foreground: 'hsl(var(--sidebar-foreground) / <alpha-value>)',
                    primary: 'hsl(var(--sidebar-primary) / <alpha-value>)',
                    'primary-foreground': 'hsl(var(--sidebar-primary-foreground) / <alpha-value>)',
                    accent: 'hsl(var(--sidebar-accent) / <alpha-value>)',
                    'accent-foreground': 'hsl(var(--sidebar-accent-foreground) / <alpha-value>)',
                    border: 'hsl(var(--sidebar-border) / <alpha-value>)',
                    ring: 'hsl(var(--sidebar-ring) / <alpha-value>)',
                },
            },
        },
    },
    plugins: [require('tailwindcss-animate')],
};
````

<a id="file-4"></a>
### 4. `resources/js/components/ui/button/Button.vue`

> Catatan: Hierarki varian tombol, state loading/disabled, focus ring, dan target sentuh mobile.

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import { LoaderCircle } from 'lucide-vue-next';
import { Primitive, type PrimitiveProps } from 'radix-vue';
import type { HTMLAttributes } from 'vue';
import { buttonVariants, type ButtonVariants } from '.';

interface Props extends PrimitiveProps {
    variant?: ButtonVariants['variant'];
    size?: ButtonVariants['size'];
    loading?: boolean;
    disabled?: boolean;
    class?: HTMLAttributes['class'];
}

const props = withDefaults(defineProps<Props>(), {
    as: 'button',
    loading: false,
});
</script>

<template>
    <Primitive
        :as="as"
        :as-child="asChild"
        :disabled="!asChild && (disabled || loading) ? true : undefined"
        :aria-busy="loading || undefined"
        :data-loading="loading || undefined"
        :class="cn(buttonVariants({ variant, size }), loading && 'pointer-events-none opacity-70', props.class)"
    >
        <LoaderCircle v-if="loading && !asChild" class="animate-spin motion-reduce:animate-none" aria-hidden="true" />
        <slot />
    </Primitive>
</template>
````

<a id="file-5"></a>
### 5. `resources/js/components/ui/button/index.ts`

> Catatan: Hierarki varian tombol, state loading/disabled, focus ring, dan target sentuh mobile.

````ts
import { cva, type VariantProps } from 'class-variance-authority';

export { default as Button } from './Button.vue';

export const buttonVariants = cva(
    'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-semibold ring-offset-background max-sm:min-h-11 transition-[background-color,border-color,color,box-shadow,opacity,transform] duration-fast ease-ui hover:-translate-y-px active:translate-y-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/40 focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 motion-reduce:transform-none [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0',
    {
        variants: {
            variant: {
                default: 'bg-primary text-primary-foreground shadow-sm hover:bg-primary/90 hover:shadow-card',
                secondary: 'bg-secondary text-secondary-foreground hover:bg-secondary/75',
                outline: 'border border-input bg-card text-foreground shadow-sm hover:border-primary/30 hover:bg-accent',
                ghost: 'text-foreground hover:bg-accent hover:text-accent-foreground',
                destructive: 'bg-destructive text-destructive-foreground shadow-sm hover:bg-destructive/90 hover:shadow-card',
                danger: 'bg-destructive text-destructive-foreground shadow-sm hover:bg-destructive/90 hover:shadow-card',
                link: 'text-primary underline-offset-4 hover:underline',
            },
            size: {
                default: 'h-9 px-4 py-2',
                sm: 'h-8 rounded-md px-3 text-xs',
                lg: 'h-10 rounded-md px-8',
                icon: 'h-9 w-9 max-sm:min-w-11',
            },
        },
        defaultVariants: {
            variant: 'default',
            size: 'default',
        },
    },
);

export type ButtonVariants = VariantProps<typeof buttonVariants>;
````

<a id="file-6"></a>
### 6. `resources/js/components/ui/input/Input.vue`

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import { useVModel } from '@vueuse/core';
import type { HTMLAttributes } from 'vue';

const props = defineProps<{
    defaultValue?: string | number;
    modelValue?: string | number;
    class?: HTMLAttributes['class'];
}>();

const emits = defineEmits<{
    (e: 'update:modelValue', payload: string | number): void;
}>();

const modelValue = useVModel(props, 'modelValue', emits, {
    passive: true,
    defaultValue: props.defaultValue,
});
</script>

<template>
    <input
        v-model="modelValue"
        :class="
            cn(
                'flex h-10 max-sm:h-11 w-full rounded-md border border-input bg-card px-3 py-2 text-base text-foreground shadow-sm transition-[border-color,box-shadow] duration-fast ease-ui placeholder:text-muted-foreground hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:bg-muted disabled:opacity-60 aria-[invalid=true]:border-destructive aria-[invalid=true]:ring-destructive file:border-0 file:bg-transparent file:text-sm file:font-medium md:text-sm',
                props.class,
            )
        "
    />
</template>
````

<a id="file-7"></a>
### 7. `resources/js/components/ui/select/Select.vue`

> Catatan: Select native dengan chevron, wrapperClass, dan state validasi.

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import { useVModel } from '@vueuse/core';
import { ChevronDown } from 'lucide-vue-next';
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

const props = defineProps<{
    modelValue?: string | number;
    defaultValue?: string | number;
    class?: HTMLAttributes['class'];
    wrapperClass?: HTMLAttributes['class'];
}>();

const emits = defineEmits<{
    (event: 'update:modelValue', value: string | number): void;
}>();

const modelValue = useVModel(props, 'modelValue', emits, {
    passive: true,
    defaultValue: props.defaultValue,
});
</script>

<template>
    <div :class="cn('relative', props.wrapperClass)">
        <select
            v-model="modelValue"
            v-bind="$attrs"
            :class="
                cn(
                    'flex h-10 max-sm:h-11 w-full appearance-none rounded-md border border-input bg-card px-3 py-2 pr-9 text-sm text-foreground shadow-sm transition-[border-color,box-shadow] duration-fast ease-ui hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:bg-muted disabled:opacity-60 aria-[invalid=true]:border-destructive aria-[invalid=true]:ring-destructive',
                    props.class,
                )
            "
        >
            <slot />
        </select>
        <ChevronDown class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
    </div>
</template>
````

<a id="file-8"></a>
### 8. `resources/js/components/ui/card/Card.vue`

> Catatan: Surface hairline; shadow hanya untuk elemen mengambang atau interaktif.

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';

const props = defineProps<{
    class?: HTMLAttributes['class'];
    interactive?: boolean;
}>();
</script>

<template>
    <div
        :class="
            cn(
                'rounded-lg border border-border bg-card text-card-foreground',
                props.interactive &&
                    'transition-[border-color,box-shadow] duration-base ease-out-soft hover:border-primary/20 hover:shadow-soft-md',
                props.class,
            )
        "
    >
        <slot />
    </div>
</template>
````

<a id="file-9"></a>
### 9. `resources/js/components/ui/card/CardTitle.vue`

> Catatan: Surface hairline; shadow hanya untuk elemen mengambang atau interaktif.

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';

const props = withDefaults(
    defineProps<{
        class?: HTMLAttributes['class'];
        as?: string;
    }>(),
    {
        as: 'h3',
    },
);
</script>

<template>
    <component :is="props.as" :class="cn('text-base font-semibold leading-tight tracking-tight', props.class)">
        <slot />
    </component>
</template>
````

<a id="file-10"></a>
### 10. `resources/js/components/ui/dialog/DialogContent.vue`

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import { X } from 'lucide-vue-next';
import {
    DialogClose,
    DialogContent,
    DialogOverlay,
    DialogPortal,
    useForwardPropsEmits,
    type DialogContentEmits,
    type DialogContentProps,
} from 'radix-vue';
import { computed, type HTMLAttributes } from 'vue';

const props = defineProps<DialogContentProps & { class?: HTMLAttributes['class'] }>();
const emits = defineEmits<DialogContentEmits>();

const delegatedProps = computed(() => {
    const { class: _, ...delegated } = props;

    return delegated;
});

const forwarded = useForwardPropsEmits(delegatedProps, emits);
</script>

<template>
    <DialogPortal>
        <DialogOverlay
            class="fixed inset-0 z-50 bg-slate-950/55 backdrop-blur-[2px] duration-dialog data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 motion-reduce:animate-none"
        />
        <DialogContent
            v-bind="forwarded"
            :class="
                cn(
                    'fixed left-1/2 top-1/2 z-50 grid w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 gap-4 rounded-2xl border bg-card p-5 text-card-foreground shadow-popover duration-dialog ease-ui data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 data-[state=closed]:slide-out-to-left-1/2 data-[state=closed]:slide-out-to-top-[48%] data-[state=open]:slide-in-from-left-1/2 data-[state=open]:slide-in-from-top-[48%] motion-reduce:animate-none sm:p-6',
                    props.class,
                )
            "
        >
            <slot />

            <DialogClose
                class="absolute right-4 top-4 rounded-md p-1 opacity-70 ring-offset-background transition-[background-color,opacity] duration-fast hover:bg-accent hover:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none"
            >
                <X class="h-4 w-4" />
                <span class="sr-only">Tutup</span>
            </DialogClose>
        </DialogContent>
    </DialogPortal>
</template>
````

<a id="file-11"></a>
### 11. `resources/js/components/ui/dialog/DialogScrollContent.vue`

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import { X } from 'lucide-vue-next';
import {
    DialogClose,
    DialogContent,
    DialogOverlay,
    DialogPortal,
    useForwardPropsEmits,
    type DialogContentEmits,
    type DialogContentProps,
} from 'radix-vue';
import { computed, type HTMLAttributes } from 'vue';

const props = defineProps<DialogContentProps & { class?: HTMLAttributes['class'] }>();
const emits = defineEmits<DialogContentEmits>();

const delegatedProps = computed(() => {
    const { class: _, ...delegated } = props;

    return delegated;
});

const forwarded = useForwardPropsEmits(delegatedProps, emits);
</script>

<template>
    <DialogPortal>
        <DialogOverlay
            class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/55 backdrop-blur-[2px] duration-dialog data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 motion-reduce:animate-none"
        >
            <DialogContent
                :class="
                    cn(
                        'relative z-50 my-8 grid w-[calc(100%-2rem)] max-w-lg gap-4 rounded-2xl border border-border bg-card p-5 text-card-foreground shadow-popover duration-dialog ease-ui sm:p-6',
                        props.class,
                    )
                "
                v-bind="forwarded"
                @pointer-down-outside="
                    (event) => {
                        const originalEvent = event.detail.originalEvent;
                        const target = originalEvent.target as HTMLElement;
                        if (originalEvent.offsetX > target.clientWidth || originalEvent.offsetY > target.clientHeight) {
                            event.preventDefault();
                        }
                    }
                "
            >
                <slot />

                <DialogClose class="absolute right-3 top-3 rounded-md p-1 transition-colors duration-fast hover:bg-secondary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2">
                    <X class="h-4 w-4" />
                    <span class="sr-only">Tutup</span>
                </DialogClose>
            </DialogContent>
        </DialogOverlay>
    </DialogPortal>
</template>
````

<a id="file-12"></a>
### 12. `resources/js/components/ui/dropdown-menu/DropdownMenuContent.vue`

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import {
    DropdownMenuContent,
    DropdownMenuPortal,
    useForwardPropsEmits,
    type DropdownMenuContentEmits,
    type DropdownMenuContentProps,
} from 'radix-vue';
import { computed, type HTMLAttributes } from 'vue';

const props = withDefaults(defineProps<DropdownMenuContentProps & { class?: HTMLAttributes['class'] }>(), {
    sideOffset: 4,
});
const emits = defineEmits<DropdownMenuContentEmits>();

const delegatedProps = computed(() => {
    const { class: _, ...delegated } = props;

    return delegated;
});

const forwarded = useForwardPropsEmits(delegatedProps, emits);
</script>

<template>
    <DropdownMenuPortal>
        <DropdownMenuContent
            v-bind="forwarded"
            :class="
                cn(
                    'z-50 min-w-32 overflow-hidden rounded-lg border bg-popover p-1.5 text-popover-foreground shadow-popover duration-popover ease-ui data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 data-[side=bottom]:slide-in-from-top-2 data-[side=left]:slide-in-from-right-2 data-[side=right]:slide-in-from-left-2 data-[side=top]:slide-in-from-bottom-2 motion-reduce:animate-none',
                    props.class,
                )
            "
        >
            <slot />
        </DropdownMenuContent>
    </DropdownMenuPortal>
</template>
````

<a id="file-13"></a>
### 13. `resources/js/components/ui/dropdown-menu/DropdownMenuItem.vue`

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import { DropdownMenuItem, useForwardProps, type DropdownMenuItemProps } from 'radix-vue';
import { computed, type HTMLAttributes } from 'vue';

const props = defineProps<DropdownMenuItemProps & { class?: HTMLAttributes['class']; inset?: boolean }>();

const delegatedProps = computed(() => {
    const { class: _, ...delegated } = props;

    return delegated;
});

const forwardedProps = useForwardProps(delegatedProps);
</script>

<template>
    <DropdownMenuItem
        v-bind="forwardedProps"
        :class="
            cn(
                'relative flex cursor-default select-none items-center gap-2 rounded-md px-2.5 py-2 text-sm outline-none transition-colors duration-fast ease-ui hover:bg-accent focus:bg-accent focus:text-accent-foreground focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring data-[disabled]:pointer-events-none data-[disabled]:opacity-50 [&>svg]:size-4 [&>svg]:shrink-0',
                inset && 'pl-8',
                props.class,
            )
        "
    >
        <slot />
    </DropdownMenuItem>
</template>
````

<a id="file-14"></a>
### 14. `resources/js/components/ui/dropdown-menu/DropdownMenuSubContent.vue`

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import { DropdownMenuSubContent, useForwardPropsEmits, type DropdownMenuSubContentEmits, type DropdownMenuSubContentProps } from 'radix-vue';
import { computed, type HTMLAttributes } from 'vue';

const props = defineProps<DropdownMenuSubContentProps & { class?: HTMLAttributes['class'] }>();
const emits = defineEmits<DropdownMenuSubContentEmits>();

const delegatedProps = computed(() => {
    const { class: _, ...delegated } = props;

    return delegated;
});

const forwarded = useForwardPropsEmits(delegatedProps, emits);
</script>

<template>
    <DropdownMenuSubContent
        v-bind="forwarded"
        :class="
            cn(
                'z-50 min-w-32 overflow-hidden rounded-lg border bg-popover p-1.5 text-popover-foreground shadow-popover duration-popover ease-ui data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 data-[side=bottom]:slide-in-from-top-2 data-[side=left]:slide-in-from-right-2 data-[side=right]:slide-in-from-left-2 data-[side=top]:slide-in-from-bottom-2 motion-reduce:animate-none',
                props.class,
            )
        "
    >
        <slot />
    </DropdownMenuSubContent>
</template>
````

<a id="file-15"></a>
### 15. `resources/js/components/ui/badge/Badge.vue`

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';
import { badgeVariants, type BadgeVariants } from '.';

const props = withDefaults(
    defineProps<{
        variant?: BadgeVariants['variant'];
        class?: HTMLAttributes['class'];
    }>(),
    {
        variant: 'neutral',
    },
);
</script>

<template>
    <span :class="cn(badgeVariants({ variant }), props.class)">
        <slot />
    </span>
</template>
````

<a id="file-16"></a>
### 16. `resources/js/components/ui/badge/index.ts`

````ts
import { cva, type VariantProps } from 'class-variance-authority';

export { default as Badge } from './Badge.vue';

export const badgeVariants = cva('inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-xs font-medium', {
    variants: {
        variant: {
            neutral: 'border-border bg-muted text-secondary-foreground',
            outline: 'border-border bg-transparent text-muted-foreground',
            success: 'border-transparent bg-success-soft text-success-strong',
            warning: 'border-transparent bg-warning-soft text-warning-strong',
            danger: 'border-transparent bg-destructive-soft text-destructive-strong',
            info: 'border-transparent bg-info-soft text-info-strong',
            ai: 'border-ai-border bg-ai-soft text-ai-foreground',
            'tag-person': 'border-tag-person-border bg-tag-person-soft text-tag-person',
            'tag-division': 'border-tag-division-border bg-tag-division-soft text-tag-division',
            'tag-topic': 'border-tag-topic-border bg-tag-topic-soft text-tag-topic',
        },
    },
    defaultVariants: {
        variant: 'neutral',
    },
});

export type BadgeVariants = VariantProps<typeof badgeVariants>;
````

<a id="file-17"></a>
### 17. `resources/js/components/TagChip.vue`

> Catatan: Chip pill per jenis tag, mendukung kind/type dan tautan.

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/vue3';
import { computed, type HTMLAttributes } from 'vue';

type TagType = 'person' | 'division' | 'topic';

const props = defineProps<{
    kind?: TagType;
    type?: TagType;
    label: string;
    href?: string;
    class?: HTMLAttributes['class'];
}>();

const resolvedKind = computed<TagType>(() => props.kind ?? props.type ?? 'person');
const prefix = computed(() => (resolvedKind.value === 'topic' ? '#' : '@'));
const kindClass = computed(
    () =>
        ({
            person: 'bg-person-surface text-person hover:bg-person-surface/75',
            division: 'bg-division-surface text-division hover:bg-division-surface/75',
            topic: 'bg-topic-surface text-topic hover:bg-topic-surface/75',
        })[resolvedKind.value],
);
</script>

<template>
    <component
        :is="href ? Link : 'span'"
        :href="href"
        :class="
            cn(
                'inline-flex max-w-full items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium leading-5 transition-colors duration-fast ease-ui',
                href && 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2',
                kindClass,
                props.class,
            )
        "
    >
        <span aria-hidden="true">{{ prefix }}</span>
        <span class="truncate">{{ label }}</span>
    </component>
</template>
````

<a id="file-18"></a>
### 18. `resources/js/components/AvatarGroup.vue`

> Catatan: Avatar bertumpuk dengan batas jumlah dan ukuran responsif.

````vue
<script setup lang="ts">
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { cn } from '@/lib/utils';
import { computed, type HTMLAttributes } from 'vue';

type Person = { id: number | string; name: string; avatar?: string | null };
type AvatarSize = 'xs' | 'sm' | 'md';

const props = withDefaults(
    defineProps<{
        people?: Person[];
        users?: Person[];
        max?: number;
        size?: AvatarSize;
        class?: HTMLAttributes['class'];
    }>(),
    {
        max: 4,
        size: 'sm',
    },
);

const people = computed(() => props.people ?? props.users ?? []);
const visiblePeople = computed(() => people.value.slice(0, Math.max(0, props.max)));
const extraCount = computed(() => Math.max(0, people.value.length - visiblePeople.value.length));

const sizeClasses: Record<AvatarSize, string> = {
    xs: 'size-6 text-[11px]',
    sm: 'size-8 text-xs',
    md: 'size-10 text-sm',
};

const sizeClass = computed(() => sizeClasses[props.size]);

function initials(name: string): string {
    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}
</script>

<template>
    <div
        v-if="people.length"
        role="group"
        :class="cn('flex items-center -space-x-2', props.class)"
        :aria-label="`Peserta: ${people.map((person) => person.name).join(', ')}`"
    >
        <Avatar v-for="person in visiblePeople" :key="person.id" :size="size" class="ring-2 ring-card" :title="person.name">
            <AvatarImage v-if="person.avatar" :src="person.avatar" :alt="person.name" />
            <AvatarFallback class="bg-secondary font-semibold text-secondary-foreground">{{ initials(person.name) }}</AvatarFallback>
        </Avatar>
        <span
            v-if="extraCount"
            :class="
                cn(
                    sizeClass,
                    'relative inline-flex shrink-0 items-center justify-center rounded-full bg-secondary font-semibold text-secondary-foreground ring-2 ring-card',
                )
            "
            :title="`${extraCount} peserta lainnya`"
        >
            +{{ extraCount }}
        </span>
    </div>
</template>
````

<a id="file-19"></a>
### 19. `resources/js/components/ui/avatar/index.ts`

````ts
import { cva, type VariantProps } from 'class-variance-authority';

export { default as Avatar } from './Avatar.vue';
export { default as AvatarFallback } from './AvatarFallback.vue';
export { default as AvatarImage } from './AvatarImage.vue';

export const avatarVariant = cva(
    'inline-flex shrink-0 select-none items-center justify-center overflow-hidden rounded-full bg-secondary font-medium text-secondary-foreground',
    {
        variants: {
            size: {
                xs: 'h-6 w-6 text-[10px]',
                sm: 'h-8 w-8 text-xs',
                md: 'h-10 w-10 text-sm',
                base: 'h-16 w-16 text-2xl',
                lg: 'h-32 w-32 text-5xl',
            },
            shape: {
                circle: 'rounded-full',
                square: 'rounded-lg',
            },
        },
        defaultVariants: {
            size: 'sm',
            shape: 'circle',
        },
    },
);

export type AvatarVariants = VariantProps<typeof avatarVariant>;
````

<a id="file-20"></a>
### 20. `resources/js/components/ui/toast/Toast.vue`

````vue
<script setup lang="ts">
import type { ToastItem } from '@/composables/useToast';
import { cn } from '@/lib/utils';
import { CheckCircle2, Info, X, XCircle } from 'lucide-vue-next';
import type { Component } from 'vue';

const props = defineProps<{
    toast: ToastItem;
}>();

const emit = defineEmits<{
    close: [];
}>();

const icons: Record<ToastItem['variant'], Component> = {
    success: CheckCircle2,
    error: XCircle,
    info: Info,
    neutral: Info,
};

const variantClasses: Record<ToastItem['variant'], string> = {
    success: 'border-success/25 bg-success-soft text-success-strong',
    error: 'border-destructive/25 bg-destructive-soft text-destructive-strong',
    info: 'border-info/25 bg-info-soft text-info-strong',
    neutral: 'border-border bg-surface text-surface-foreground',
};

function runAction() {
    props.toast.onAction?.();
    emit('close');
}
</script>

<template>
    <div
        :role="props.toast.variant === 'error' ? 'alert' : 'status'"
        :class="
            cn(
                'pointer-events-auto flex w-full max-w-md items-start gap-3 rounded-lg border p-4 shadow-popover',
                variantClasses[props.toast.variant],
            )
        "
    >
        <component :is="icons[props.toast.variant]" class="mt-0.5 size-4 shrink-0" aria-hidden="true" />

        <div class="min-w-0 flex-1">
            <p class="text-sm font-medium leading-snug">{{ props.toast.title }}</p>
            <p v-if="props.toast.description" class="mt-1 text-sm leading-snug opacity-80">{{ props.toast.description }}</p>
        </div>

        <button
            v-if="props.toast.actionLabel && props.toast.onAction"
            type="button"
            class="shrink-0 self-center text-sm font-medium underline underline-offset-2 hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-current"
            @click="runAction"
        >
            {{ props.toast.actionLabel }}
        </button>

        <button
            type="button"
            class="rounded-md p-0.5 opacity-70 transition-opacity duration-fast ease-out-soft hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-current"
            aria-label="Tutup notifikasi"
            @click="emit('close')"
        >
            <X class="size-4" aria-hidden="true" />
        </button>
    </div>
</template>
````

<a id="file-21"></a>
### 21. `resources/js/components/ui/toast/ToastViewport.vue`

````vue
<script setup lang="ts">
import Toast from './Toast.vue';
import { useToast } from '@/composables/useToast';

const { toasts, dismiss } = useToast();
</script>

<template>
    <Teleport to="body">
        <div
            class="pointer-events-none fixed inset-x-0 top-4 z-[100] flex flex-col items-center gap-2 px-4 sm:inset-x-auto sm:right-4 sm:items-end"
            aria-live="polite"
            aria-atomic="false"
        >
            <TransitionGroup
                enter-active-class="transition duration-base ease-out-soft"
                enter-from-class="translate-y-2 opacity-0"
                enter-to-class="translate-y-0 opacity-100"
                leave-active-class="transition duration-fast ease-out-soft"
                leave-from-class="opacity-100"
                leave-to-class="translate-y-1 opacity-0"
                move-class="transition duration-fast ease-out-soft"
            >
                <Toast v-for="toast in toasts" :key="toast.id" :toast="toast" @close="dismiss(toast.id)" />
            </TransitionGroup>
        </div>
    </Teleport>
</template>
````

<a id="file-22"></a>
### 22. `resources/js/components/ui/skeleton/Skeleton.vue`

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';

interface SkeletonProps {
    class?: HTMLAttributes['class'];
}

const props = defineProps<SkeletonProps>();
</script>

<template>
    <div aria-hidden="true" :class="cn('animate-pulse rounded-md bg-muted motion-reduce:animate-none', props.class)" />
</template>
````

<a id="file-23"></a>
### 23. `resources/js/components/Pagination.vue`

````vue
<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

defineProps<{
    links: PaginationLink[];
}>();

function prettyLabel(label: string): string {
    return label
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/&amp;/g, '&')
        .replace(/Previous/g, 'Sebelumnya')
        .replace(/Next/g, 'Berikutnya');
}
</script>

<template>
    <nav v-if="links.length > 3" class="flex flex-wrap items-center gap-1" aria-label="Paginasi">
        <template v-for="(link, index) in links" :key="index">
            <Link
                v-if="link.url"
                :href="link.url"
                preserve-scroll
                :aria-current="link.active ? 'page' : undefined"
                class="inline-flex min-h-9 min-w-9 items-center justify-center rounded-md border px-3 py-1.5 text-sm transition-[background-color,border-color,color] duration-fast ease-ui focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                :class="
                    link.active
                        ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                        : 'border-border bg-card text-foreground hover:bg-muted'
                "
            >
                {{ prettyLabel(link.label) }}
            </Link>
            <span
                v-else
                aria-disabled="true"
                class="inline-flex min-h-9 min-w-9 items-center justify-center rounded-md border border-border bg-card px-3 py-1.5 text-sm text-muted-foreground opacity-60"
            >
                {{ prettyLabel(link.label) }}
            </span>
        </template>
    </nav>
</template>
````

<a id="file-24"></a>
### 24. `resources/js/components/StatusBadge.vue`

> Catatan: Warna status diambil dari labels.ts agar konsisten dan mendukung dark mode.

````vue
<script setup lang="ts">
import { actionStatusClasses, actionStatusLabels, confidentialityClasses, confidentialityLabels, statusClasses, statusLabels } from '@/lib/labels';
import { computed } from 'vue';

const props = defineProps<{
    kind: 'meeting' | 'confidentiality' | 'action';
    value: string;
}>();

const classes = computed(() => {
    if (props.kind === 'confidentiality') return confidentialityClasses[props.value] ?? '';
    if (props.kind === 'action') return actionStatusClasses[props.value] ?? '';
    return statusClasses[props.value] ?? '';
});

const label = computed(() => {
    if (props.kind === 'confidentiality') return confidentialityLabels[props.value] ?? props.value;
    if (props.kind === 'action') return actionStatusLabels[props.value] ?? props.value;
    return statusLabels[props.value] ?? props.value;
});
</script>

<template>
    <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium leading-5" :class="classes">{{ label }}</span>
</template>
````

<a id="file-25"></a>
### 25. `resources/js/components/AttendanceBadge.vue`

````vue
<script setup lang="ts">
import { Badge, type BadgeVariants } from '@/components/ui/badge';
import { attendanceLabels } from '@/lib/labels';

const props = defineProps<{
    value: string;
}>();

const variants: Record<string, BadgeVariants['variant']> = {
    invited: 'neutral',
    present: 'success',
    absent: 'danger',
    excused: 'warning',
};
</script>

<template>
    <Badge :variant="variants[props.value] ?? 'neutral'">
        {{ attendanceLabels[props.value] ?? props.value }}
    </Badge>
</template>
````

<a id="file-26"></a>
### 26. `resources/js/components/DocumentTypeBadge.vue`

````vue
<script setup lang="ts">
import { Badge, type BadgeVariants } from '@/components/ui/badge';
import { documentTypeLabels } from '@/lib/labels';
import type { HTMLAttributes } from 'vue';

const props = defineProps<{
    type: string;
    class?: HTMLAttributes['class'];
}>();

const variants: Record<string, BadgeVariants['variant']> = {
    meeting: 'info',
    proposal: 'outline',
    brochure: 'warning',
    report: 'success',
    other: 'neutral',
};
</script>

<template>
    <Badge :variant="variants[props.type] ?? 'neutral'" :class="props.class">
        {{ props.type ? (documentTypeLabels[props.type] ?? props.type) : 'Dokumen' }}
    </Badge>
</template>
````

<a id="file-27"></a>
### 27. `resources/js/components/EmptyState.vue`

````vue
<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { Component, HTMLAttributes } from 'vue';

interface Props {
    title: string;
    description?: string;
    icon?: Component;
    compact?: boolean;
    class?: HTMLAttributes['class'];
}

const props = withDefaults(defineProps<Props>(), {
    compact: false,
});
</script>

<template>
    <div
        :class="
            cn(
                'flex flex-col items-center justify-center gap-3 rounded-lg border border-dashed border-border bg-muted/20 px-6 text-center',
                compact ? 'py-8' : 'py-14',
                props.class,
            )
        "
    >
        <div
            v-if="icon"
            class="flex size-11 items-center justify-center rounded-full bg-surface text-muted-foreground shadow-soft-xs ring-1 ring-border/70"
        >
            <component :is="icon" class="size-5" aria-hidden="true" />
        </div>

        <div class="space-y-1">
            <p class="text-sm font-medium text-foreground">{{ title }}</p>
            <p v-if="description" class="mx-auto max-w-md text-sm leading-relaxed text-muted-foreground">{{ description }}</p>
        </div>

        <div v-if="$slots.default" class="pt-1">
            <slot />
        </div>
    </div>
</template>
````

<a id="file-28"></a>
### 28. `resources/js/components/ConfirmDialog.vue`

````vue
<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { AlertTriangle, Info } from 'lucide-vue-next';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        description?: string;
        confirmLabel?: string;
        cancelLabel?: string;
        variant?: 'danger' | 'default';
        loading?: boolean;
    }>(),
    {
        description: '',
        confirmLabel: 'Lanjutkan',
        cancelLabel: 'Batal',
        variant: 'danger',
        loading: false,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    confirm: [];
}>();

const icon = computed(() => (props.variant === 'danger' ? AlertTriangle : Info));
</script>

<template>
    <Dialog :open="props.open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md">
            <div class="flex items-start gap-4">
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-full"
                    :class="props.variant === 'danger' ? 'bg-destructive-soft text-destructive-strong' : 'bg-info-soft text-info-strong'"
                >
                    <component :is="icon" class="size-5" aria-hidden="true" />
                </div>
                <DialogHeader class="flex-1 pt-0.5">
                    <DialogTitle>{{ props.title }}</DialogTitle>
                    <DialogDescription v-if="props.description">{{ props.description }}</DialogDescription>
                </DialogHeader>
            </div>

            <DialogFooter>
                <Button type="button" variant="outline" :disabled="props.loading" @click="emit('update:open', false)">
                    {{ props.cancelLabel }}
                </Button>
                <Button
                    type="button"
                    :variant="props.variant === 'danger' ? 'destructive' : 'default'"
                    :loading="props.loading"
                    @click="emit('confirm')"
                >
                    {{ props.confirmLabel }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
````

<a id="file-29"></a>
### 29. `resources/js/components/FlashMessages.vue`

````vue
<script setup lang="ts">
import ToastViewport from '@/components/ui/toast/ToastViewport.vue';
import { useToast } from '@/composables/useToast';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const page = usePage<SharedData>();
const toast = useToast();

const success = computed(() => page.props.flash?.success);
const error = computed(() => page.props.flash?.error);

watch(
    [success, error],
    ([successMessage, errorMessage]) => {
        if (successMessage) {
            toast.success('Berhasil', successMessage);
        }

        if (errorMessage) {
            toast.error('Terjadi kesalahan', errorMessage);
        }
    },
    { immediate: true },
);
</script>

<template>
    <ToastViewport />
</template>
````

<a id="file-30"></a>
### 30. `resources/js/composables/useToast.ts`

````ts
import { reactive, readonly } from 'vue';

export type ToastVariant = 'success' | 'error' | 'info' | 'neutral';

export interface ToastItem {
    id: number;
    variant: ToastVariant;
    title: string;
    description?: string;
    duration: number;
    actionLabel?: string;
    onAction?: () => void;
}

interface ToastInput {
    title: string;
    description?: string;
    variant?: ToastVariant;
    duration?: number;
    actionLabel?: string;
    onAction?: () => void;
}

const toasts = reactive<ToastItem[]>([]);
const timers = new Map<number, ReturnType<typeof setTimeout>>();
let nextId = 1;

export function dismissToast(id: number) {
    const timer = timers.get(id);

    if (timer) {
        clearTimeout(timer);
        timers.delete(id);
    }

    const index = toasts.findIndex((toast) => toast.id === id);

    if (index !== -1) {
        toasts.splice(index, 1);
    }
}

export function pushToast(input: ToastInput): number {
    const id = nextId++;
    const duration = input.duration ?? 5000;

    while (toasts.length >= 3) {
        dismissToast(toasts[0].id);
    }

    toasts.push({
        id,
        variant: input.variant ?? 'neutral',
        title: input.title,
        description: input.description,
        duration,
        actionLabel: input.actionLabel,
        onAction: input.onAction,
    });

    if (duration > 0) {
        timers.set(
            id,
            setTimeout(() => dismissToast(id), duration),
        );
    }

    return id;
}

export function useToast() {
    return {
        toasts: readonly(toasts),
        dismiss: dismissToast,
        push: pushToast,
        success: (title: string, description?: string) => pushToast({ title, description, variant: 'success' }),
        error: (title: string, description?: string) => pushToast({ title, description, variant: 'error', duration: 7000 }),
        info: (title: string, description?: string) => pushToast({ title, description, variant: 'info' }),
    };
}
````

<a id="file-31"></a>
### 31. `resources/js/components/AppLogo.vue`

````vue
<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';

interface Props {
    class?: string;
}

defineProps<Props>();
</script>

<template>
    <div class="flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground shadow-soft-xs">
        <AppLogoIcon class="size-5 fill-current text-white dark:text-black" />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate font-semibold leading-none tracking-tight">MoM</span>
        <span class="truncate text-[11px] text-subtle-foreground">Notulensi Terintegrasi AI</span>
    </div>
</template>
````

<a id="file-32"></a>
### 32. `resources/js/components/AppSidebar.vue`

> Catatan: Navigasi aktif, topbar sticky, breadcrumb mobile, dan target sentuh mobile.

````vue
<script setup lang="ts">
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import {
    Bell,
    Building2,
    FileStack,
    FileText,
    Hash,
    Inbox,
    LayoutGrid,
    ListChecks,
    ScrollText,
    ShieldCheck,
    StickyNote,
    Users,
} from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const page = usePage<SharedData>();

const mainNavItems = computed<NavItem[]>(() => [
    { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid },
    { title: 'Dokumen', url: '/notulen', icon: FileText },
    { title: 'Quick Note', url: '/quick-notes', icon: StickyNote },
    { title: 'Terkait Saya', url: '/terkait-saya', icon: Inbox },
    { title: 'Action Item', url: '/tugas', icon: ListChecks },
    { title: 'Topik', url: '/topik', icon: Hash },
    {
        title: 'Notifikasi',
        url: '/notifikasi',
        icon: Bell,
        badge: page.props.notifications?.unread || undefined,
    },
]);

const adminNavItems = computed<NavItem[]>(() => [
    { title: 'Divisi', url: '/admin/divisi', icon: Building2 },
    { title: 'Pengguna', url: '/admin/pengguna', icon: Users },
    { title: 'Peran & Akses', url: '/admin/peran', icon: ShieldCheck },
    { title: 'Topik', url: '/admin/topik', icon: Hash },
    { title: 'Template', url: '/admin/template', icon: FileStack },
    { title: 'Audit Log', url: '/admin/audit', icon: ScrollText },
]);

const isAdmin = computed(() => page.props.auth.user?.role === 'admin');
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader class="border-b border-sidebar-border/70 px-3 py-3 pr-12 md:pr-3">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child class="rounded-lg px-2 hover:bg-sidebar-accent">
                        <Link :href="route('dashboard')">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent role="navigation" aria-label="Navigasi utama" class="gap-4 px-1 py-4">
            <NavMain :items="mainNavItems" label="Ruang Kerja" />
            <NavMain v-if="isAdmin" :items="adminNavItems" label="Administrasi" />
        </SidebarContent>

        <SidebarFooter class="border-t border-sidebar-border/70 p-3">
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
````

<a id="file-33"></a>
### 33. `resources/js/components/AppSidebarHeader.vue`

> Catatan: Navigasi aktif, topbar sticky, breadcrumb mobile, dan target sentuh mobile.

````vue
<script setup lang="ts">
import KeyboardShortcutsDialog from '@/components/KeyboardShortcutsDialog.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Breadcrumb, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator } from '@/components/ui/breadcrumb';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItemType, SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { Bell, Keyboard } from 'lucide-vue-next';
import { computed, ref } from 'vue';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItemType[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage<SharedData>();
const unread = computed(() => page.props.notifications?.unread ?? 0);
const shortcutsOpen = ref(false);
</script>

<template>
    <header
        class="sticky top-0 z-30 flex h-14 shrink-0 items-center gap-3 border-b border-border/70 bg-background/95 px-4 backdrop-blur-md md:h-16 md:px-6"
    >
        <div class="flex min-w-0 items-center gap-3">
            <SidebarTrigger class="-ml-1 size-9 rounded-md max-sm:size-11" />

            <span v-if="breadcrumbs.length === 0" class="truncate text-sm font-semibold md:hidden">MoM</span>
            <span v-else class="min-w-0 flex-1 truncate text-sm font-medium md:hidden">{{ breadcrumbs[breadcrumbs.length - 1].title }}</span>

            <template v-if="breadcrumbs.length > 0">
                <Breadcrumb class="hidden min-w-0 overflow-hidden md:block">
                    <BreadcrumbList class="flex-nowrap">
                        <template v-for="(item, index) in breadcrumbs" :key="index">
                            <BreadcrumbItem class="min-w-0">
                                <template v-if="index === breadcrumbs.length - 1">
                                    <BreadcrumbPage class="max-w-[42vw] truncate lg:max-w-md">{{ item.title }}</BreadcrumbPage>
                                </template>
                                <template v-else>
                                    <BreadcrumbLink :href="item.href" class="max-w-40 truncate">{{ item.title }}</BreadcrumbLink>
                                </template>
                            </BreadcrumbItem>
                            <BreadcrumbSeparator v-if="index !== breadcrumbs.length - 1" />
                        </template>
                    </BreadcrumbList>
                </Breadcrumb>
            </template>
        </div>

        <div class="ml-auto flex items-center gap-1">
            <button
                type="button"
                class="inline-flex size-9 items-center justify-center rounded-md text-muted-foreground transition-colors duration-fast ease-ui hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/40 max-sm:size-11"
                aria-label="Pintasan keyboard"
                @click="shortcutsOpen = true"
            >
                <Keyboard class="size-4" aria-hidden="true" />
            </button>

            <Link
                :href="route('notifications.index')"
                class="relative inline-flex size-9 items-center justify-center rounded-md text-muted-foreground transition-colors duration-fast ease-ui hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/40 max-sm:size-11"
                :aria-label="unread > 0 ? `Notifikasi, ${unread} belum dibaca` : 'Notifikasi'"
            >
                <Bell class="size-4" aria-hidden="true" />
                <span v-if="unread > 0" class="absolute right-1.5 top-1.5 size-1.5 rounded-full bg-primary ring-2 ring-background" />
            </Link>

            <ThemeToggle />
        </div>

        <KeyboardShortcutsDialog v-model:open="shortcutsOpen" />
    </header>
</template>
````

<a id="file-34"></a>
### 34. `resources/js/components/NavMain.vue`

> Catatan: Navigasi aktif, topbar sticky, breadcrumb mobile, dan target sentuh mobile.

````vue
<script setup lang="ts">
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';

defineProps<{
    items: NavItem[];
    label?: string;
}>();

const page = usePage<SharedData>();

function isActive(url: string): boolean {
    return page.url === url || (url !== '/dashboard' && page.url.startsWith(url));
}
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel class="mb-1 px-3 text-[11px] font-semibold text-sidebar-foreground/80">{{ label ?? 'Platform' }}</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :tooltip="item.title"
                    :is-active="isActive(item.url)"
                    class="h-10 rounded-md px-3 font-medium transition-[background-color,color,box-shadow] duration-fast ease-ui data-[active=true]:shadow-sm max-sm:h-11"
                >
                    <Link :href="item.url" :aria-current="isActive(item.url) ? 'page' : undefined">
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                        <span
                            v-if="item.badge"
                            class="ml-auto rounded-full bg-sidebar-primary px-2 py-0.5 text-[11px] font-medium text-sidebar-primary-foreground"
                        >
                            {{ item.badge }}
                        </span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
````

<a id="file-35"></a>
### 35. `resources/js/components/NavUser.vue`

````vue
<script setup lang="ts">
import UserInfo from '@/components/UserInfo.vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type SharedData, type User } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { ChevronsUpDown } from 'lucide-vue-next';
import UserMenuContent from './UserMenuContent.vue';

const page = usePage<SharedData>();
const user = page.props.auth.user as User;
</script>

<template>
    <SidebarMenu>
        <SidebarMenuItem>
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <SidebarMenuButton
                        size="lg"
                        class="data-[state=open]:border-sidebar-border data-[state=open]:bg-surface data-[state=open]:shadow-soft-xs"
                    >
                        <UserInfo :user="user" />
                        <ChevronsUpDown class="ml-auto size-4 text-subtle-foreground" />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent class="w-[--radix-dropdown-menu-trigger-width] min-w-56" side="bottom" align="end" :side-offset="6">
                    <UserMenuContent :user="user" />
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
````

<a id="file-36"></a>
### 36. `resources/js/components/UserInfo.vue`

````vue
<script setup lang="ts">
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import type { User } from '@/types';
import { computed } from 'vue';

interface Props {
    user: User;
    showEmail?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    showEmail: false,
});

const { getInitials } = useInitials();

// Compute whether we should show the avatar image
const showAvatar = computed(() => props.user.avatar && props.user.avatar !== '');
</script>

<template>
    <Avatar size="sm" shape="square">
        <AvatarImage v-if="showAvatar" :src="user.avatar!" :alt="user.name" />
        <AvatarFallback class="bg-secondary text-secondary-foreground">
            {{ getInitials(user.name) }}
        </AvatarFallback>
    </Avatar>

    <div class="grid flex-1 text-left text-sm leading-tight">
        <span class="truncate font-medium">{{ user.name }}</span>
        <span v-if="showEmail" class="truncate text-xs text-muted-foreground">{{ user.email }}</span>
    </div>
</template>
````

<a id="file-37"></a>
### 37. `resources/js/components/PageHeader.vue`

````vue
<script setup lang="ts">
interface Props {
    title: string;
    description?: string;
}

defineProps<Props>();
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0 space-y-2">
                <h1 class="text-2xl font-semibold leading-tight tracking-tight text-foreground sm:text-title">{{ title }}</h1>
                <p v-if="description" class="max-w-[65ch] text-small leading-6 text-muted-foreground">{{ description }}</p>
            </div>

            <div class="flex w-full shrink-0 flex-wrap items-center gap-2 sm:w-auto sm:justify-end">
                <slot name="actions" />
            </div>
        </div>

        <div class="flex items-center gap-2" aria-hidden="true">
            <span class="h-px w-8 bg-primary/60" />
            <span class="h-px flex-1 bg-border" />
        </div>
    </div>
</template>
````

<a id="file-38"></a>
### 38. `resources/js/components/KeyboardShortcutsDialog.vue`

````vue
<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const shortcuts = [
    { keys: ['Ctrl', 'Shift', 'F'], label: 'Aktifkan atau keluar dari mode fokus editor' },
    { keys: ['Esc'], label: 'Tutup dialog, popover, atau mode fokus' },
    { keys: ['@'], label: 'Sisipkan mention orang atau divisi' },
    { keys: ['#'], label: 'Sisipkan tag topik' },
    { keys: ['/'], label: 'Buka slash command di awal baris' },
    { keys: ['Tab'], label: 'Pindah fokus ke kontrol berikutnya' },
    { keys: ['Enter'], label: 'Pilih hasil saran mention atau slash command' },
];
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Pintasan keyboard</DialogTitle>
                <DialogDescription>Gunakan pintasan ini untuk bekerja lebih cepat tanpa mouse.</DialogDescription>
            </DialogHeader>

            <ul class="divide-y divide-border/60">
                <li v-for="shortcut in shortcuts" :key="shortcut.label" class="flex items-start justify-between gap-4 py-3">
                    <span class="text-sm leading-relaxed text-muted-foreground">{{ shortcut.label }}</span>
                    <span class="flex shrink-0 items-center gap-1">
                        <kbd
                            v-for="key in shortcut.keys"
                            :key="key"
                            class="inline-flex min-w-7 items-center justify-center rounded-sm border border-border bg-muted px-1.5 py-0.5 font-mono text-[10px] font-medium text-secondary-foreground"
                        >
                            {{ key }}
                        </kbd>
                    </span>
                </li>
            </ul>

            <DialogFooter>
                <Button type="button" @click="emit('update:open', false)">Mengerti</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
````

<a id="file-39"></a>
### 39. `resources/js/components/minutes/MinutesCanvas.vue`

> Catatan: Dua mode notulen: Docs untuk dokumen lengkap dan Sheet untuk grid hasil rapat, lengkap dengan header, nomor, agenda, dan tanda tangan.

````vue
<script setup lang="ts">
import MeetingEditor from '@/components/MeetingEditor.vue';
import MinutesSheet from '@/components/minutes/MinutesSheet.vue';
import { formatDateTime } from '@/lib/labels';
import type { Division } from '@/types';
import type { JSONContent } from '@tiptap/core';
import { FileSpreadsheet, FileText } from 'lucide-vue-next';
import { computed } from 'vue';

type EditorMode = 'docs' | 'sheet';

const props = withDefaults(
    defineProps<{
        mode: EditorMode;
        nomor: string;
        title: string;
        agenda: string;
        scheduledAt?: string | null;
        participants: { id: number; name: string }[];
        content: JSONContent;
        creatorName: string;
        approverName: string;
        users?: { id: number; name: string; division_id?: number | null }[];
        divisions?: Division[];
        topics?: { id: number; name: string }[];
        collabUrl?: string | null;
        collabDocument?: string;
        collabToken?: string | null;
        collabUser?: string;
    }>(),
    {
        scheduledAt: null,
        users: () => [],
        divisions: () => [],
        topics: () => [],
        collabUrl: null,
        collabToken: null,
    },
);

const emit = defineEmits<{
    'update:mode': [value: EditorMode];
    'update:nomor': [value: string];
    'update:content': [value: JSONContent];
}>();

const mode = computed({
    get: () => props.mode,
    set: (value: EditorMode) => emit('update:mode', value),
});

const nomor = computed({
    get: () => props.nomor,
    set: (value: string) => emit('update:nomor', value),
});

const content = computed({
    get: () => props.content,
    set: (value: JSONContent) => emit('update:content', value),
});

const participantsText = computed(() => (props.participants.length > 0 ? props.participants.map((participant) => participant.name).join(', ') : '-'));

const agendaLines = computed(() =>
    props.agenda
        .split(/\r?\n/)
        .map((line) => line.trim())
        .filter((line) => line !== ''),
);

const displayedAgenda = computed(() => (agendaLines.value.length > 0 ? agendaLines.value : ['', '', '']));
</script>

<template>
    <div>
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-t-lg border border-border bg-card px-3 py-2">
            <p class="flex items-center gap-2 text-sm font-semibold text-foreground">
                <FileText class="size-4 text-muted-foreground" aria-hidden="true" />
                Format notulen
            </p>
            <div class="inline-flex rounded-md border border-border bg-muted p-0.5" role="tablist" aria-label="Mode editor notulen">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="mode === 'docs'"
                    class="inline-flex items-center gap-1.5 rounded px-3 py-1.5 text-xs font-medium transition-colors duration-fast focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :class="mode === 'docs' ? 'bg-card text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                    @click="mode = 'docs'"
                >
                    <FileText class="size-3.5" aria-hidden="true" />
                    Docs
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="mode === 'sheet'"
                    class="inline-flex items-center gap-1.5 rounded px-3 py-1.5 text-xs font-medium transition-colors duration-fast focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :class="mode === 'sheet' ? 'bg-card text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                    @click="mode = 'sheet'"
                >
                    <FileSpreadsheet class="size-3.5" aria-hidden="true" />
                    Sheet
                </button>
            </div>
        </div>

        <div v-if="mode === 'docs'" class="rounded-b-lg border border-t-0 border-border bg-muted/20 p-3 sm:p-6">
            <div class="mx-auto max-w-[860px] rounded-lg border border-border bg-card p-5 shadow-sm sm:p-8">
                <div class="grid items-center gap-4 border-b border-border pb-4 sm:grid-cols-[140px_1fr_140px]">
                    <img src="/company-logo.png" alt="Derma Semulia Indonesia" class="h-12 w-auto rounded-sm bg-white object-contain p-1 sm:h-14" />
                    <div class="text-center">
                        <h1 class="text-lg font-bold tracking-wide text-foreground sm:text-xl">NOTULENSI RAPAT</h1>
                        <label class="mt-1 flex flex-wrap items-center justify-center gap-1 text-[11px] text-destructive-strong">
                            <span>Nomor Notulensi:</span>
                            <input
                                v-model="nomor"
                                class="w-44 border-b border-dashed border-border bg-transparent px-1 py-0.5 text-center text-[11px] text-foreground focus:border-primary focus:outline-none"
                                placeholder="otomatis saat disimpan"
                                aria-label="Nomor notulensi"
                            />
                        </label>
                    </div>
                    <div class="hidden sm:block"></div>
                </div>

                <table class="mt-4 w-full border-collapse text-xs sm:text-sm">
                    <tbody>
                        <tr>
                            <th class="w-24 border border-border bg-muted p-2 text-left font-semibold">Topik</th>
                            <td class="border border-border p-2">{{ props.title || '-' }}</td>
                        </tr>
                        <tr>
                            <th class="border border-border bg-muted p-2 text-left font-semibold">Tanggal</th>
                            <td class="border border-border p-2">{{ formatDateTime(props.scheduledAt) }}</td>
                        </tr>
                        <tr>
                            <th class="border border-border bg-muted p-2 text-left font-semibold">Peserta</th>
                            <td class="border border-border p-2">{{ participantsText }}</td>
                        </tr>
                    </tbody>
                </table>

                <div class="mt-4 border border-border">
                    <div class="border-b border-border bg-muted p-2 text-xs font-semibold sm:text-sm">Agenda Pembahasan</div>
                    <div
                        v-for="(line, index) in displayedAgenda"
                        :key="`agenda-${index}`"
                        class="flex border-b border-border text-xs last:border-b-0 sm:text-sm"
                    >
                        <span class="w-10 shrink-0 border-r border-border bg-muted/40 p-2 text-center tabular-nums">{{ index + 1 }}</span>
                        <span class="min-h-9 flex-1 p-2">{{ line }}</span>
                    </div>
                </div>

                <div class="mt-4 border border-border">
                    <div class="border-b border-border bg-warning-soft/60 p-2 text-center text-xs font-bold text-warning-strong sm:text-sm">
                        HASIL RAPAT
                    </div>
                    <MeetingEditor
                        v-model="content"
                        :users="props.users"
                        :divisions="props.divisions"
                        :topics="props.topics"
                        :collab-url="props.collabUrl"
                        :collab-document="props.collabDocument"
                        :collab-token="props.collabToken"
                        :collab-user="props.collabUser"
                        placeholder="Tulis hasil rapat di sini..."
                        flat
                    />
                </div>

                <table class="mt-5 w-full border-collapse text-xs sm:text-sm">
                    <tbody>
                        <tr>
                            <th class="w-1/2 border border-border bg-muted p-2 text-left font-semibold">
                                Dibuat Oleh:
                                <span class="block text-[10px] font-normal italic text-muted-foreground">(wajib diisi tanda tangan notulis)</span>
                            </th>
                            <th class="w-1/2 border border-border bg-muted p-2 text-left font-semibold">
                                Disetujui Oleh:
                                <span class="block text-[10px] font-normal italic text-muted-foreground">
                                    (tanda tangan pimpinan sudah mengetahui &amp; approval)
                                </span>
                            </th>
                        </tr>
                        <tr>
                            <td class="border border-border p-2 align-top">
                                <div class="h-12"></div>
                                <p class="font-semibold">{{ props.creatorName }}</p>
                                <p class="text-xs text-muted-foreground">Notulis</p>
                                <p class="text-[10px] italic text-muted-foreground">(wajib diisi nama penyusun notulen)</p>
                            </td>
                            <td class="border border-border p-2 align-top">
                                <div class="h-12"></div>
                                <p class="font-semibold">{{ props.approverName }}</p>
                                <p class="text-xs text-muted-foreground">Pimpinan Rapat</p>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <p class="mt-3 text-[11px] italic text-muted-foreground">
                    Notes: Dilarang mengubah format notulensi yang telah disetujui oleh Pimpinan.
                </p>
            </div>
        </div>

        <div v-else class="rounded-b-lg border border-t-0 border-border bg-muted/20 p-3 sm:p-6">
            <div class="mx-auto max-w-[1100px] overflow-hidden rounded-lg border border-border bg-card shadow-sm">
                <div class="flex flex-wrap items-center justify-center gap-3 border-b border-border bg-warning-soft/60 p-3">
                    <img src="/company-logo.png" alt="Derma Semulia Indonesia" class="h-10 w-auto rounded-sm bg-white object-contain p-1" />
                    <div class="text-center">
                        <h1 class="text-base font-bold tracking-wide text-warning-strong sm:text-lg">NOTULENSI RAPAT</h1>
                        <label class="mt-0.5 flex flex-wrap items-center justify-center gap-1 text-[11px] text-destructive-strong">
                            <span>Nomor Notulensi:</span>
                            <input
                                v-model="nomor"
                                class="w-44 border-b border-dashed border-border bg-transparent px-1 py-0.5 text-center text-[11px] text-foreground focus:border-primary focus:outline-none"
                                placeholder="otomatis saat disimpan"
                                aria-label="Nomor notulensi"
                            />
                        </label>
                    </div>
                </div>

                <table class="w-full border-collapse text-xs sm:text-sm">
                    <tbody>
                        <tr>
                            <th class="w-36 border-b border-r border-border bg-muted p-2 text-left font-semibold">Topik</th>
                            <td class="border-b border-border p-2">{{ props.title || '-' }}</td>
                        </tr>
                        <tr>
                            <th class="border-b border-r border-border bg-muted p-2 text-left font-semibold">Tanggal</th>
                            <td class="border-b border-border p-2">{{ formatDateTime(props.scheduledAt) }}</td>
                        </tr>
                        <tr>
                            <th class="border-b border-r border-border bg-muted p-2 text-left font-semibold">Peserta</th>
                            <td class="border-b border-border p-2">{{ participantsText }}</td>
                        </tr>
                        <tr>
                            <th class="border-r border-border bg-muted p-2 text-left align-top font-semibold">Agenda Pembahasan</th>
                            <td class="p-2">
                                <div v-for="(line, index) in displayedAgenda" :key="`sheet-agenda-${index}`" class="py-0.5">
                                    {{ index + 1 }}. {{ line }}
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div class="border-y border-border bg-warning-soft/60 p-2 text-center text-xs font-bold text-warning-strong sm:text-sm">
                    HASIL RAPAT
                </div>

                <MinutesSheet v-model="content" />

                <div class="p-3 sm:p-4">
                    <table class="w-full border-collapse text-xs sm:text-sm">
                        <tbody>
                            <tr>
                                <th class="w-1/2 border border-border bg-muted p-2 text-left font-semibold">
                                    Dibuat Oleh:
                                    <span class="block text-[10px] font-normal italic text-muted-foreground">(wajib diisi tanda tangan notulis)</span>
                                </th>
                                <th class="w-1/2 border border-border bg-muted p-2 text-left font-semibold">
                                    Disetujui Oleh:
                                    <span class="block text-[10px] font-normal italic text-muted-foreground">
                                        (tanda tangan pimpinan sudah mengetahui &amp; approval)
                                    </span>
                                </th>
                            </tr>
                            <tr>
                                <td class="border border-border p-2 align-top">
                                    <div class="h-12"></div>
                                    <p class="font-semibold">{{ props.creatorName }}</p>
                                    <p class="text-xs text-muted-foreground">Notulis</p>
                                    <p class="text-[10px] italic text-muted-foreground">(wajib diisi nama penyusun notulen)</p>
                                </td>
                                <td class="border border-border p-2 align-top">
                                    <div class="h-12"></div>
                                    <p class="font-semibold">{{ props.approverName }}</p>
                                    <p class="text-xs text-muted-foreground">Pimpinan Rapat</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="mt-3 text-[11px] italic text-muted-foreground">
                        Notes: Dilarang mengubah format notulensi yang telah disetujui oleh Pimpinan.
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
````

<a id="file-40"></a>
### 40. `resources/js/components/minutes/MinutesSheet.vue`

> Catatan: Grid spreadsheet hasil rapat: kolom A-H, nomor baris, sel editable, Tab/Enter, tambah dan hapus baris.

````vue
<script setup lang="ts">
import { Button } from '@/components/ui/button';
import type { JSONContent } from '@tiptap/core';
import { Minus, Plus } from 'lucide-vue-next';
import { computed, nextTick, ref } from 'vue';

interface TableCellNode {
    type?: string;
    content?: { type?: string; text?: string; content?: { text?: string }[] }[];
}

interface TableRowNode {
    type?: string;
    content?: TableCellNode[];
}

interface TableNode {
    type: string;
    content?: TableRowNode[];
    attrs?: Record<string, unknown>;
}

const props = defineProps<{
    modelValue: JSONContent;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: JSONContent];
}>();

const defaultHeaders = [
    { title: 'Point Diskusi', guidance: '' },
    { title: 'Keterangan', guidance: '' },
    { title: 'Action Plan', guidance: '' },
    { title: 'Skala Prioritas', guidance: 'High Priority / Medium Priority / Low Priority. Diisi Pimpinan Rapat atau saat rapat.' },
    { title: 'Divisi', guidance: '' },
    { title: 'PIC', guidance: 'Wajib diisi nama penanggung jawab.' },
    { title: 'Deadline', guidance: 'Diisi Pimpinan Rapat atau berdasarkan kesepakatan rapat.' },
    { title: 'Output', guidance: 'Dapat berupa aturan, laporan, dan sebagainya.' },
];

function textFromNode(node: TableCellNode | undefined): string {
    if (!node?.content) {
        return '';
    }

    return node.content
        .map((paragraph) => {
            if (typeof paragraph.text === 'string') {
                return paragraph.text;
            }

            return (paragraph.content ?? []).map((child) => child.text ?? '').join('');
        })
        .join('\n');
}

function findTable(content: JSONContent): TableNode | undefined {
    return (content.content ?? []).find((node) => node.type === 'table') as TableNode | undefined;
}

const table = findTable(props.modelValue);
const existingHeaderRow = table?.content?.[0];
const headerCells = existingHeaderRow?.content ?? [];
const headers =
    headerCells.length > 0
        ? headerCells.map((cell) => {
              const paragraphs = cell.content ?? [];
              const title = textFromNode({ content: paragraphs.slice(0, 1) });
              const guidance = textFromNode({ content: paragraphs.slice(1) });

              return { title, guidance };
          })
        : defaultHeaders;

const rows = ref<string[][]>((table?.content ?? []).slice(1).map((row) => (row.content ?? []).map((cell) => textFromNode(cell))));

if (rows.value.length === 0) {
    rows.value = Array.from({ length: 5 }, () => headers.map(() => ''));
}

const rowsCount = computed(() => rows.value.length);
const cellRefs = new Map<string, HTMLTextAreaElement>();

function setCellRef(el: HTMLTextAreaElement | null, rowIndex: number, colIndex: number) {
    if (el) {
        cellRefs.set(`${rowIndex}:${colIndex}`, el);
    } else {
        cellRefs.delete(`${rowIndex}:${colIndex}`);
    }
}

function focusCell(rowIndex: number, colIndex: number) {
    cellRefs.get(`${rowIndex}:${colIndex}`)?.focus();
}

function onCellKeydown(event: KeyboardEvent, rowIndex: number, colIndex: number) {
    if (event.key !== 'Enter' || event.shiftKey) {
        return;
    }

    event.preventDefault();

    if (rowIndex + 1 >= rows.value.length) {
        addRow();
    }

    nextTick(() => focusCell(rowIndex + 1, colIndex));
}

function cellParagraphs(value: string) {
    const lines = value.split(/\r?\n/);

    return lines.map((line) => ({
        type: 'paragraph',
        content: line ? [{ type: 'text', text: line }] : [],
    }));
}

function headerRowNode(): TableRowNode {
    if (existingHeaderRow) {
        return existingHeaderRow;
    }

    return {
        type: 'tableRow',
        content: defaultHeaders.map((header) => ({
            type: 'tableHeader',
            content: [
                { type: 'paragraph', content: [{ type: 'text', text: header.title }] },
                ...(header.guidance
                    ? [
                          {
                              type: 'paragraph',
                              content: [{ type: 'text', marks: [{ type: 'italic' }], text: header.guidance }],
                          },
                      ]
                    : []),
            ],
        })),
    };
}

function syncContent() {
    const content = JSON.parse(JSON.stringify(props.modelValue)) as JSONContent & { content?: TableNode[] };
    const dataRows: TableRowNode[] = rows.value.map((row) => ({
        type: 'tableRow',
        content: row.map((value) => ({
            type: 'tableCell',
            content: cellParagraphs(value),
        })),
    }));

    const tableNode: TableNode = {
        type: 'table',
        content: [headerRowNode(), ...dataRows],
    };

    const tableIndex = (content.content ?? []).findIndex((node) => node.type === 'table');

    if (tableIndex >= 0) {
        content.content![tableIndex] = tableNode;
    } else {
        content.content = [...(content.content ?? []), tableNode];
    }

    emit('update:modelValue', content);
}

function addRow() {
    rows.value = [...rows.value, headers.map(() => '')];
    syncContent();
}

function removeRow() {
    if (rows.value.length <= 1) {
        return;
    }

    rows.value = rows.value.slice(0, -1);
    syncContent();
}

function columnLetter(index: number): string {
    return String.fromCharCode(65 + index);
}
</script>

<template>
    <div class="bg-card text-foreground">
        <div class="flex flex-wrap items-center justify-between gap-2 border-y border-border bg-muted/50 px-3 py-2">
            <p class="text-xs text-muted-foreground">Tab untuk pindah kolom, Enter untuk pindah baris.</p>
            <div class="flex items-center gap-2">
                <span class="text-xs tabular-nums text-muted-foreground">{{ rowsCount }} baris</span>
                <Button type="button" size="sm" variant="outline" @click="addRow">
                    <Plus class="size-3.5" />
                    Baris
                </Button>
                <Button type="button" size="sm" variant="ghost" :disabled="rowsCount <= 1" @click="removeRow">
                    <Minus class="size-3.5" />
                    Baris
                </Button>
            </div>
        </div>

        <div class="overflow-auto">
            <table class="w-full min-w-[1100px] border-collapse text-sm">
                <thead class="sticky top-0 z-10">
                    <tr>
                        <th class="w-10 border border-border bg-muted p-1 text-[10px] font-medium text-muted-foreground"></th>
                        <th
                            v-for="(_header, index) in headers"
                            :key="`letter-${index}`"
                            class="border border-border bg-muted px-2 py-1 text-center text-[10px] font-medium text-muted-foreground"
                        >
                            {{ columnLetter(index) }}
                        </th>
                    </tr>
                    <tr>
                        <th class="border border-border bg-muted px-1 py-2 text-center text-[10px] font-medium text-muted-foreground">1</th>
                        <th
                            v-for="(header, index) in headers"
                            :key="`header-${index}`"
                            class="border border-border bg-warning-soft/70 p-2 text-left align-top"
                        >
                            <p class="text-[11px] font-semibold leading-4 text-foreground">{{ header.title }}</p>
                            <p v-if="header.guidance" class="mt-1 text-[10px] font-normal italic leading-4 text-muted-foreground">
                                {{ header.guidance }}
                            </p>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(row, rowIndex) in rows" :key="`row-${rowIndex}`">
                        <th class="border border-border bg-muted px-1 py-2 text-center text-[10px] font-medium text-muted-foreground">
                            {{ rowIndex + 2 }}
                        </th>
                        <td v-for="(cell, colIndex) in row" :key="`cell-${rowIndex}-${colIndex}`" class="border border-border p-0 align-top">
                            <textarea
                                :ref="(el) => setCellRef(el as HTMLTextAreaElement | null, rowIndex, colIndex)"
                                v-model="rows[rowIndex][colIndex]"
                                rows="2"
                                class="block min-h-16 w-full resize-none border-0 bg-transparent p-2 text-xs leading-5 text-foreground placeholder:text-subtle-foreground focus:bg-primary/5 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-primary"
                                @input="syncContent"
                                @keydown="onCellKeydown($event, rowIndex, colIndex)"
                            />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
````

<a id="file-41"></a>
### 41. `resources/js/components/QuickNoteComposer.vue`

> Catatan: Composer Quick Note: judul opsional, editor bersama, dan panel batas respons per orang.

````vue
<script setup lang="ts">
import MeetingEditor from '@/components/MeetingEditor.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { getInitials } from '@/composables/useInitials';
import { extractPersonMentions } from '@/lib/mentions';
import { countImages } from '@/lib/tiptap';
import type { Division, QuickNote } from '@/types';
import { Link, useForm } from '@inertiajs/vue3';
import type { JSONContent } from '@tiptap/core';
import { Camera, Clock3, ImagePlus, StickyNote, Trash2, Users } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

interface Props {
    note?: QuickNote | null;
    users: { id: number; name: string; email?: string; division_id?: number | null }[];
    divisions: Division[];
    topics: { id: number; name: string }[];
    responseOptions: { value: number; label: string }[];
    emptyContent: Record<string, unknown>;
}

const props = defineProps<Props>();

interface QuickNoteForm {
    title: string;
    content: JSONContent;
    mentions: { user_id: number; response_hours: number }[];
    photos: File[];
}

const isEdit = computed(() => Boolean(props.note));
const form = useForm<QuickNoteForm>({
    title: props.note?.title ?? '',
    content: (props.note?.content ?? props.emptyContent) as unknown as JSONContent,
    mentions: [],
    photos: [],
});

const responseHours = ref<Record<number, number>>(
    Object.fromEntries(
        (props.note?.mentions ?? []).filter((mention) => mention.user_id).map((mention) => [mention.user_id as number, mention.response_hours]),
    ),
);

const mentionedPeople = computed(() => extractPersonMentions(form.content));
const usersById = computed(() => new Map(props.users.map((user) => [user.id, user])));

const editorRef = ref<{ insertPhoto: (src: string) => void; removeImages: () => void; focusEditor: () => void } | null>(null);
const cameraInput = ref<HTMLInputElement | null>(null);
const galleryInput = ref<HTMLInputElement | null>(null);
const cameraOpen = ref(false);
const cameraVideo = ref<HTMLVideoElement | null>(null);
const cameraStream = ref<MediaStream | null>(null);
const cameraError = ref<string | null>(null);
const cameraReady = ref(false);
const selectedPhotoUrls = ref<string[]>([]);
const imageCount = computed(() => countImages(form.content));

function applyPhotoFile(file: File) {
    form.photos = [...form.photos, file];
    const url = URL.createObjectURL(file);
    selectedPhotoUrls.value = [...selectedPhotoUrls.value, url];
    editorRef.value?.insertPhoto(url);
}

function onPhotoSelected(event: Event) {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);

    for (const file of files) {
        applyPhotoFile(file);
    }

    editorRef.value?.focusEditor();
}

async function openCamera() {
    if (!navigator.mediaDevices?.getUserMedia) {
        useNativeCamera();
        return;
    }

    cameraError.value = null;
    cameraReady.value = false;
    cameraOpen.value = true;

    await nextTick();

    try {
        const stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' } },
            audio: false,
        });

        if (!cameraOpen.value) {
            stream.getTracks().forEach((track) => track.stop());
            return;
        }

        cameraStream.value = stream;
        const video = cameraVideo.value;

        if (video) {
            video.srcObject = stream;

            await video.play();
            cameraReady.value = true;
        }
    } catch {
        cameraError.value = 'Kamera tidak dapat diakses. Izinkan akses kamera di browser atau gunakan kamera perangkat.';
    }
}

function stopCamera() {
    cameraStream.value?.getTracks().forEach((track) => track.stop());
    cameraStream.value = null;

    if (cameraVideo.value) {
        cameraVideo.value.srcObject = null;
    }

    cameraReady.value = false;
}

function closeCamera() {
    stopCamera();
    cameraOpen.value = false;
}

function focusComposer() {
    nextTick(() => editorRef.value?.focusEditor());
}

function useNativeCamera() {
    closeCamera();
    cameraInput.value?.click();
}

async function capturePhoto() {
    const video = cameraVideo.value;

    if (!video || video.videoWidth === 0) {
        return;
    }

    const canvas = document.createElement('canvas');
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    const context = canvas.getContext('2d');

    if (!context) {
        return;
    }

    context.drawImage(video, 0, 0, canvas.width, canvas.height);

    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));

    if (!blob) {
        return;
    }

    const stamp = new Date().toISOString().replace(/[:.]/g, '-');
    applyPhotoFile(new File([blob], `kamera-${stamp}.jpg`, { type: 'image/jpeg' }));
    closeCamera();

    setTimeout(() => editorRef.value?.focusEditor(), 80);
}

function clearPhotos() {
    form.photos = [];
    editorRef.value?.removeImages();
    selectedPhotoUrls.value.forEach((url) => URL.revokeObjectURL(url));
    selectedPhotoUrls.value = [];

    if (cameraInput.value) {
        cameraInput.value.value = '';
    }

    if (galleryInput.value) {
        galleryInput.value.value = '';
    }
}

onBeforeUnmount(() => {
    stopCamera();

    const urls = selectedPhotoUrls.value;
    setTimeout(() => urls.forEach((url) => URL.revokeObjectURL(url)), 1000);
});

watch(
    mentionedPeople,
    (people) => {
        const ids = new Set(people.map((person) => person.id));
        const next = { ...responseHours.value };

        for (const person of people) {
            if (next[person.id] === undefined) {
                next[person.id] = 24;
            }
        }

        for (const key of Object.keys(next)) {
            if (!ids.has(Number(key))) {
                delete next[Number(key)];
            }
        }

        responseHours.value = next;
    },
    { immediate: true, deep: true },
);

function setHours(userId: number, value: string | number) {
    responseHours.value = { ...responseHours.value, [userId]: Number(value) };
}

function submit() {
    form.mentions = mentionedPeople.value.map((person) => ({
        user_id: person.id,
        response_hours: responseHours.value[person.id] ?? 24,
    }));

    if (props.note) {
        form.patch(route('quick-notes.update', props.note.id), { forceFormData: true });
        return;
    }

    form.post(route('quick-notes.store'), { forceFormData: true });
}
</script>

<template>
    <form class="space-y-6" @submit.prevent="submit">
        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
            <div class="min-w-0 space-y-6">
                <section class="rounded-lg border border-border bg-card p-5 md:p-6">
                    <div class="space-y-1.5">
                        <Label for="quick-note-title">Judul</Label>
                        <Input
                            id="quick-note-title"
                            v-model="form.title"
                            class="h-11 text-base font-semibold"
                            placeholder="Contoh: Ide perbaikan alur approval"
                            :aria-invalid="Boolean(form.errors.title)"
                            :aria-describedby="form.errors.title ? 'quick-note-title-error' : undefined"
                        />
                        <p v-if="form.errors.title" id="quick-note-title-error" class="text-xs font-medium text-destructive" role="alert">
                            {{ form.errors.title }}
                        </p>
                        <p class="text-xs text-muted-foreground">Kosongkan untuk mengambil judul dari isi catatan.</p>
                    </div>

                    <div class="mt-5 space-y-2">
                        <div class="flex flex-wrap items-end justify-between gap-2">
                            <Label>Isi catatan</Label>
                            <p class="text-xs text-muted-foreground">
                                Tag orang dengan <span class="font-semibold text-foreground">@nama</span>, topik dengan
                                <span class="font-semibold text-foreground">#topik</span>.
                            </p>
                        </div>
                        <MeetingEditor
                            ref="editorRef"
                            v-model="form.content"
                            :users="props.users"
                            :divisions="props.divisions"
                            :topics="props.topics"
                            placeholder="Tulis inspirasi atau temuan cepat di sini..."
                        />
                    </div>
                </section>

                <section class="rounded-lg border border-border bg-card p-5 md:p-6">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-semibold">Foto ide</h2>
                            <p class="mt-1 text-xs leading-5 text-muted-foreground">
                                Ambil foto langsung dari kamera atau pilih gambar. Foto akan masuk ke isi catatan. Maksimal 5 MB.
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <Button type="button" variant="outline" @click="openCamera">
                                <Camera class="size-4" />
                                Ambil foto
                            </Button>
                            <Button type="button" variant="outline" @click="galleryInput?.click()">
                                <ImagePlus class="size-4" />
                                Pilih gambar
                            </Button>
                        </div>
                    </div>

                    <input
                        ref="cameraInput"
                        type="file"
                        accept="image/*"
                        capture="environment"
                        class="sr-only"
                        aria-label="Ambil foto dengan kamera"
                        @change="onPhotoSelected"
                    />
                    <input
                        ref="galleryInput"
                        type="file"
                        accept="image/*"
                        multiple
                        class="sr-only"
                        aria-label="Pilih gambar dari galeri"
                        @change="onPhotoSelected"
                    />

                    <div
                        v-if="imageCount > 0"
                        class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-success/25 bg-success/10 p-3"
                    >
                        <p class="text-xs leading-5 text-success-strong">
                            {{ imageCount }} foto sudah masuk ke isi catatan. Tambahkan keterangan atau tag di bawah foto, misalnya
                            <span class="font-semibold">@nama yang kaya gini bagus</span>.
                        </p>
                        <Button type="button" variant="ghost" class="text-destructive-strong" @click="clearPhotos">
                            <Trash2 class="size-4" />
                            Hapus semua foto
                        </Button>
                    </div>
                    <p v-else class="mt-3 text-xs leading-5 text-muted-foreground">
                        Setelah Jepret, foto langsung masuk ke isi catatan. Kursor berada di bawah foto agar Anda bisa langsung menulis keterangan
                        atau men-tag orang.
                    </p>

                    <p v-if="form.errors.photos" class="mt-2 text-xs font-medium text-destructive" role="alert">
                        {{ form.errors.photos }}
                    </p>
                </section>
            </div>

            <aside class="min-w-0 space-y-4 lg:sticky lg:top-20">
                <section class="rounded-lg border border-border bg-card p-5">
                    <h2 class="flex items-center gap-2 text-sm font-semibold">
                        <Users class="size-4 text-muted-foreground" />
                        Penerima dan batas respons
                    </h2>
                    <p class="mt-1 text-xs leading-5 text-muted-foreground">
                        Setiap orang yang di-tag punya batas respons sendiri. Nilai tampil di samping tag pada catatan.
                    </p>

                    <div v-if="mentionedPeople.length === 0" class="mt-4 rounded-md border border-dashed border-border bg-muted/20 p-4">
                        <StickyNote class="size-5 text-muted-foreground" aria-hidden="true" />
                        <p class="mt-2 text-sm font-medium">Belum ada orang yang di-tag</p>
                        <p class="mt-1 text-xs leading-5 text-muted-foreground">
                            Ketik @ di editor lalu pilih anggota tim. Panel ini akan menampilkan pengaturan batas respons.
                        </p>
                    </div>

                    <ul v-else class="mt-4 space-y-2">
                        <li
                            v-for="person in mentionedPeople"
                            :key="person.id"
                            class="flex items-center gap-3 rounded-md border border-border bg-muted/20 p-2.5"
                        >
                            <span
                                class="flex size-8 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                aria-hidden="true"
                            >
                                {{ getInitials(usersById.get(person.id)?.name ?? person.label) }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium">{{ usersById.get(person.id)?.name ?? person.label }}</p>
                                <p class="truncate text-xs text-muted-foreground">{{ usersById.get(person.id)?.email ?? 'Anggota tim' }}</p>
                            </div>
                            <div class="w-28 shrink-0">
                                <label :for="`response-hours-${person.id}`" class="sr-only">Batas respons {{ person.label }}</label>
                                <Select
                                    :id="`response-hours-${person.id}`"
                                    :model-value="responseHours[person.id] ?? 24"
                                    wrapper-class="w-full"
                                    class="h-9 text-xs"
                                    @update:model-value="setHours(person.id, $event)"
                                >
                                    <option v-for="option in props.responseOptions" :key="option.value" :value="option.value">
                                        {{ option.label }}
                                    </option>
                                </Select>
                            </div>
                        </li>
                    </ul>

                    <p class="mt-4 flex items-start gap-2 rounded-md bg-muted/40 p-3 text-xs leading-5 text-muted-foreground">
                        <Clock3 class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                        Batas respons mulai dihitung saat catatan disimpan. Default 24 jam.
                    </p>
                </section>

                <section class="rounded-lg border border-border bg-card p-5">
                    <h2 class="text-sm font-semibold">Catatan</h2>
                    <p class="mt-1 text-xs leading-5 text-muted-foreground">
                        Quick Note hanya terlihat oleh Anda, orang yang di-tag, dan admin. Gunakan untuk ide cepat, bukan dokumen resmi.
                    </p>
                </section>
            </aside>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-border pt-4">
            <Button variant="outline" as-child>
                <Link :href="props.note ? route('quick-notes.show', props.note.id) : route('quick-notes.index')">Batal</Link>
            </Button>
            <Button type="submit" :loading="form.processing">
                {{ isEdit ? 'Simpan perubahan' : 'Simpan Quick Note' }}
            </Button>
        </div>

        <Dialog
            v-model:open="cameraOpen"
            @update:open="
                (open) => {
                    if (!open) closeCamera();
                }
            "
        >
            <DialogContent class="sm:max-w-2xl" @close-auto-focus.prevent="focusComposer">
                <DialogHeader>
                    <DialogTitle>Ambil foto ide</DialogTitle>
                    <DialogDescription
                        >Posisikan objek di depan kamera, lalu tekan Jepret. Foto akan langsung masuk ke Quick Note ini.</DialogDescription
                    >
                </DialogHeader>

                <div class="relative overflow-hidden rounded-lg border border-border bg-slate-950">
                    <video ref="cameraVideo" class="aspect-video w-full object-cover" autoplay muted playsinline />
                    <div
                        v-if="cameraError"
                        class="absolute inset-0 flex items-center justify-center bg-slate-950/85 p-4 text-center text-sm text-white"
                        role="alert"
                    >
                        {{ cameraError }}
                    </div>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="closeCamera">Batal</Button>
                    <Button v-if="!cameraError" type="button" :disabled="!cameraReady" @click="capturePhoto">
                        <Camera class="size-4" />
                        Jepret
                    </Button>
                    <Button v-else type="button" variant="outline" @click="useNativeCamera">
                        <Camera class="size-4" />
                        Gunakan kamera perangkat
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </form>
</template>
````

<a id="file-42"></a>
### 42. `resources/js/components/QuickNoteMentionChip.vue`

> Catatan: Chip tag dengan batas respons, status, dan indikator keterlambatan.

````vue
<script setup lang="ts">
import type { QuickNoteMention } from '@/types';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        mention: QuickNoteMention;
        showStatus?: boolean;
    }>(),
    {
        showStatus: true,
    },
);

const name = computed(() => props.mention.user?.name ?? 'Pengguna');

const meta = computed(() => {
    const mention = props.mention;

    if (mention.responded_at) {
        if (mention.response_time_hours === null) {
            return 'sudah direspons';
        }

        return mention.response_time_hours < 1 ? 'direspons < 1 jam' : `direspons ${mention.response_time_hours} jam`;
    }

    if (mention.is_overdue) {
        return `lewat ${mention.overdue_hours ?? 0} jam`;
    }

    return `maks ${mention.response_hours} jam`;
});

const tone = computed(() => {
    if (props.mention.responded_at) {
        return props.mention.is_late ? 'border-warning/30 bg-warning/10 text-warning-strong' : 'border-success/25 bg-success/10 text-success-strong';
    }

    if (props.mention.is_overdue) {
        return 'border-destructive/30 bg-destructive/10 text-destructive-strong';
    }

    return 'border-border bg-muted/50 text-muted-foreground';
});
</script>

<template>
    <span :class="['inline-flex max-w-full items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs', tone]">
        <span class="truncate font-medium text-foreground">@{{ name }}</span>
        <span aria-hidden="true" class="text-border">·</span>
        <span class="shrink-0 tabular-nums">{{ meta }}</span>
        <span v-if="showStatus && mention.response_status_label" class="sr-only">Status {{ mention.response_status_label }}</span>
    </span>
</template>
````

<a id="file-43"></a>
### 43. `resources/js/components/QuickNoteResponseDialog.vue`

> Catatan: Dialog respons: status dan balasan singkat untuk penerima tag.

````vue
<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/labels';
import type { QuickNoteMention, QuickNoteResponseStatus } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const props = defineProps<{
    open: boolean;
    noteId: number;
    mention: QuickNoteMention | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const options: { value: QuickNoteResponseStatus; label: string }[] = [
    { value: 'acknowledged', label: 'Diterima' },
    { value: 'scheduled', label: 'Akan diagendakan' },
    { value: 'in_progress', label: 'Sedang ditindaklanjuti' },
    { value: 'blocked', label: 'Terhambat' },
    { value: 'done', label: 'Selesai' },
    { value: 'need_help', label: 'Butuh bantuan' },
];

const form = useForm({
    response_status: 'acknowledged' as QuickNoteResponseStatus,
    response_body: '',
});

const name = computed(() => props.mention?.user?.name ?? 'Pengguna');

watch(
    () => props.open,
    (open) => {
        if (open) {
            form.response_status = props.mention?.response_status ?? 'acknowledged';
            form.response_body = props.mention?.response_body ?? '';
            form.clearErrors();
        }
    },
);

function submit() {
    if (!props.mention) {
        return;
    }

    form.post(route('quick-notes.respond', props.noteId), {
        preserveScroll: true,
        onSuccess: () => {
            emit('update:open', false);
            form.reset();
        },
    });
}
</script>

<template>
    <Dialog :open="props.open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-lg">
            <form class="space-y-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>Respons untuk @{{ name }}</DialogTitle>
                    <DialogDescription>
                        Berikan status dan balasan singkat. Batas respons
                        <template v-if="props.mention?.due_at"> sampai {{ formatDateTime(props.mention.due_at) }}</template>
                        ({{ props.mention?.response_hours ?? 24 }} jam).
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-1.5">
                    <Label for="quick-note-response-status">Status respons</Label>
                    <Select id="quick-note-response-status" v-model="form.response_status">
                        <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </Select>
                    <p v-if="form.errors.response_status" class="text-xs font-medium text-destructive" role="alert">
                        {{ form.errors.response_status }}
                    </p>
                </div>

                <div class="space-y-1.5">
                    <Label for="quick-note-response-body">Balasan singkat</Label>
                    <Textarea
                        id="quick-note-response-body"
                        v-model="form.response_body"
                        rows="3"
                        placeholder="Contoh: Sudah saya baca, akan saya masukkan ke agenda minggu ini."
                        :aria-invalid="Boolean(form.errors.response_body)"
                        :aria-describedby="form.errors.response_body ? 'quick-note-response-error' : undefined"
                    />
                    <p v-if="form.errors.response_body" id="quick-note-response-error" class="text-xs font-medium text-destructive" role="alert">
                        {{ form.errors.response_body }}
                    </p>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="emit('update:open', false)">Batal</Button>
                    <Button type="submit" :loading="form.processing">Kirim respons</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
````

<a id="file-44"></a>
### 44. `resources/js/lib/mentions.ts`

> Catatan: Ekstraksi mention orang dari konten Tiptap untuk sinkronisasi penerima.

````ts
export interface PersonMention {
    id: number;
    label: string;
}

interface MentionNode {
    type?: string;
    attrs?: Record<string, unknown>;
    content?: MentionNode[];
}

export function extractPersonMentions(content: unknown): PersonMention[] {
    const found = new Map<number, string>();

    const walk = (node: MentionNode) => {
        if (node.type === 'mention' && node.attrs?.type === 'person' && node.attrs.id !== undefined) {
            const id = Number(node.attrs.id);

            if (Number.isFinite(id)) {
                found.set(id, String(node.attrs.label ?? 'Pengguna'));
            }
        }

        for (const child of node.content ?? []) {
            walk(child);
        }
    };

    if (content && typeof content === 'object') {
        walk(content as MentionNode);
    }

    return [...found.entries()].map(([id, label]) => ({ id, label }));
}
````

<a id="file-45"></a>
### 45. `resources/js/lib/tiptap.ts`

> Catatan: Sanitasi konten Tiptap agar node teks kosong tidak merusak render editor.

````ts
import type { JSONContent } from '@tiptap/core';

interface TipTapNode {
    type?: string;
    text?: unknown;
    content?: TipTapNode[];
    [key: string]: unknown;
}

export function sanitizeTipTapContent(content: unknown): JSONContent {
    if (!content || typeof content !== 'object') {
        return { type: 'doc', content: [{ type: 'paragraph' }] } as JSONContent;
    }

    const clone = JSON.parse(JSON.stringify(content)) as TipTapNode;

    const walk = (node: TipTapNode): TipTapNode | null => {
        if (node.type === 'text') {
            return typeof node.text === 'string' && node.text !== '' ? node : null;
        }

        if (Array.isArray(node.content)) {
            node.content = node.content
                .map((child) => (child && typeof child === 'object' ? walk(child) : null))
                .filter((child): child is TipTapNode => child !== null);
        }

        return node;
    };

    const cleaned = walk(clone);

    return (cleaned ?? { type: 'doc', content: [{ type: 'paragraph' }] }) as JSONContent;
}

export function contentHasImage(content: unknown): boolean {
    if (!content || typeof content !== 'object') {
        return false;
    }

    let found = false;

    const walk = (node: TipTapNode) => {
        if (found) {
            return;
        }

        if (node.type === 'image') {
            found = true;

            return;
        }

        for (const child of node.content ?? []) {
            walk(child);
        }
    };

    walk(content as TipTapNode);

    return found;
}

export function countImages(content: unknown): number {
    if (!content || typeof content !== 'object') {
        return 0;
    }

    let count = 0;

    const walk = (node: TipTapNode) => {
        if (node.type === 'image') {
            count++;
        }

        for (const child of node.content ?? []) {
            walk(child);
        }
    };

    walk(content as TipTapNode);

    return count;
}
````

<a id="file-46"></a>
### 46. `resources/js/components/editor/slashCommand.ts`

````ts
import { Extension, type Editor } from '@tiptap/core';
import Suggestion from '@tiptap/suggestion';

interface SlashItem {
    title: string;
    description: string;
    command: (editor: Editor) => void;
}

const commands: SlashItem[] = [
    {
        title: 'Judul bagian',
        description: 'Buat heading level 2',
        command: (editor) => editor.chain().focus().toggleHeading({ level: 2 }).run(),
    },
    {
        title: 'Daftar butir',
        description: 'Buat bullet list',
        command: (editor) => editor.chain().focus().toggleBulletList().run(),
    },
    {
        title: 'Daftar bernomor',
        description: 'Buat numbered list',
        command: (editor) => editor.chain().focus().toggleOrderedList().run(),
    },
    {
        title: 'Daftar tugas',
        description: 'Buat checklist',
        command: (editor) => editor.chain().focus().toggleTaskList().run(),
    },
    {
        title: 'Tabel',
        description: 'Sisipkan tabel 3 x 3',
        command: (editor) => editor.chain().focus().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run(),
    },
    {
        title: 'Kutipan',
        description: 'Tandai sebagai blockquote',
        command: (editor) => editor.chain().focus().toggleBlockquote().run(),
    },
    {
        title: 'Garis pemisah',
        description: 'Sisipkan horizontal rule',
        command: (editor) => editor.chain().focus().setHorizontalRule().run(),
    },
];

function escapeHtml(value: string): string {
    return value.replace(/[&<>"']/g, (character) => {
        const entities: Record<string, string> = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        };

        return entities[character] ?? character;
    });
}

export const SlashCommand = Extension.create({
    name: 'slashCommand',

    addProseMirrorPlugins() {
        return [
            Suggestion({
                editor: this.editor,
                char: '/',
                startOfLine: true,
                command: ({ editor, range, props }: any) => {
                    editor.chain().focus().deleteRange(range).run();
                    props.command(editor);
                },
                items: ({ query }: { query: string }) => {
                    const normalized = query.trim().toLowerCase();

                    return commands.filter(
                        (item) => item.title.toLowerCase().includes(normalized) || item.description.toLowerCase().includes(normalized),
                    );
                },
                render: () => {
                    let popup: HTMLDivElement | null = null;
                    let items: SlashItem[] = [];
                    let selected = 0;
                    let command: ((item: SlashItem) => void) | null = null;

                    const destroy = () => {
                        popup?.remove();
                        popup = null;
                    };

                    const select = (item: SlashItem | undefined) => {
                        if (!item) {
                            return;
                        }

                        command?.(item);
                        destroy();
                    };

                    const paint = () => {
                        if (!popup) {
                            return;
                        }

                        popup.innerHTML =
                            items.length === 0
                                ? '<div class="mention-suggestion-empty">Tidak ada perintah</div>'
                                : items
                                      .map(
                                          (item, index) => `
                                            <div role="option" id="slash-option-${index}" aria-selected="${index === selected}" data-selected="${index === selected}" data-index="${index}" class="mention-suggestion-item slash-suggestion-item">
                                                <span class="slash-suggestion-icon" aria-hidden="true">/</span>
                                                <span class="mention-suggestion-copy">
                                                    <span class="mention-suggestion-label">${escapeHtml(item.title)}</span>
                                                    <span class="mention-suggestion-hint">${escapeHtml(item.description)}</span>
                                                </span>
                                            </div>
                                        `,
                                      )
                                      .join('');

                        popup.setAttribute('aria-activedescendant', items.length > 0 ? `slash-option-${selected}` : '');

                        popup.querySelectorAll<HTMLElement>('[data-index]').forEach((option) => {
                            option.addEventListener('mousedown', (event) => {
                                event.preventDefault();
                                select(items[Number(option.dataset.index)]);
                            });
                        });
                    };

                    const position = (rect: DOMRect | null) => {
                        if (!popup) {
                            return;
                        }

                        let fallback: DOMRect | null = null;

                        try {
                            const selection = window.getSelection();

                            if (selection && selection.rangeCount > 0) {
                                fallback = selection.getRangeAt(0).getBoundingClientRect();
                            }
                        } catch {
                            fallback = null;
                        }

                        const bounds = rect ?? fallback;

                        if (!bounds) {
                            return;
                        }

                        const popupWidth = 320;
                        const left = Math.min(bounds.left + window.scrollX, window.scrollX + window.innerWidth - popupWidth - 16);
                        const top = Math.min(bounds.bottom + window.scrollY + 8, window.scrollY + window.innerHeight - 300);

                        popup.style.left = `${Math.max(window.scrollX + 12, left)}px`;
                        popup.style.top = `${Math.max(window.scrollY + 12, top)}px`;
                    };

                    return {
                        onStart: (props: any) => {
                            items = Array.isArray(props.items) ? props.items : [];
                            command = props.command;
                            selected = 0;
                            popup = document.createElement('div');
                            popup.className = 'mention-suggestion slash-suggestion';
                            popup.setAttribute('role', 'listbox');
                            popup.setAttribute('aria-label', 'Perintah editor');
                            document.body.appendChild(popup);
                            paint();
                            position(props.clientRect?.() ?? null);
                        },
                        onUpdate: (props: any) => {
                            items = Array.isArray(props.items) ? props.items : [];
                            command = props.command;
                            selected = Math.max(0, Math.min(selected, items.length - 1));
                            paint();
                            position(props.clientRect?.() ?? null);
                        },
                        onKeyDown: (props: any) => {
                            if (!popup) {
                                return false;
                            }

                            if (props.event.key === 'ArrowDown') {
                                selected = (selected + 1) % Math.max(items.length, 1);
                                paint();

                                return true;
                            }

                            if (props.event.key === 'ArrowUp') {
                                selected = (selected - 1 + items.length) % Math.max(items.length, 1);
                                paint();

                                return true;
                            }

                            if (props.event.key === 'Enter') {
                                select(items[selected]);

                                return true;
                            }

                            if (props.event.key === 'Escape') {
                                destroy();

                                return true;
                            }

                            return false;
                        },
                        onExit: destroy,
                    };
                },
            }),
        ];
    },
});
````

<a id="file-47"></a>
### 47. `resources/js/components/editor/EditorSkeleton.vue`

````vue
<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
</script>

<template>
    <div class="rounded-lg border border-border/80 bg-card shadow-soft-sm" aria-busy="true" aria-label="Memuat editor">
        <div class="flex flex-wrap items-center gap-1 border-b border-border/70 p-2">
            <Skeleton v-for="index in 5" :key="index" class="size-8 rounded-md" />
        </div>

        <div class="mx-auto max-w-reading space-y-3 p-6 sm:p-10">
            <Skeleton class="h-6 w-1/3" />
            <Skeleton class="h-4 w-full" />
            <Skeleton class="h-4 w-5/6" />
            <Skeleton class="h-4 w-4/5" />
            <Skeleton class="mt-6 h-6 w-1/4" />
            <Skeleton class="h-4 w-full" />
            <Skeleton class="h-4 w-3/4" />
        </div>
    </div>
</template>
````

<a id="file-48"></a>
### 48. `resources/js/components/MeetingEditor.vue`

> Catatan: Tiptap dengan mention @/#, slash command, toolbar sticky, mode fokus, dikte, dan hitungan kata.

````vue
<script setup lang="ts">
import { SlashCommand } from '@/components/editor/slashCommand';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { getInitials } from '@/composables/useInitials';
import { sanitizeTipTapContent } from '@/lib/tiptap';
import type { Division, User } from '@/types';
import { HocuspocusProvider } from '@hocuspocus/provider';
import type { JSONContent } from '@tiptap/core';
import Collaboration from '@tiptap/extension-collaboration';
import CollaborationCursor from '@tiptap/extension-collaboration-cursor';
import Image from '@tiptap/extension-image';
import Link from '@tiptap/extension-link';
import Mention from '@tiptap/extension-mention';
import Placeholder from '@tiptap/extension-placeholder';
import Table from '@tiptap/extension-table';
import TableCell from '@tiptap/extension-table-cell';
import TableHeader from '@tiptap/extension-table-header';
import TableRow from '@tiptap/extension-table-row';
import TaskItem from '@tiptap/extension-task-item';
import TaskList from '@tiptap/extension-task-list';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import {
    AlignCenterVertical,
    AtSign,
    Bold,
    Heading2,
    Italic,
    Link2,
    List,
    ListOrdered,
    ListTodo,
    Maximize2,
    Mic,
    MicOff,
    Minimize2,
    Redo2,
    Table2,
    Undo2,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import * as Y from 'yjs';

interface Props {
    modelValue?: JSONContent | Record<string, unknown> | null;
    editable?: boolean;
    users?: (Pick<User, 'id' | 'name'> & { division_id?: number | null })[];
    divisions?: Division[];
    topics?: { id: number; name: string }[];
    collabUrl?: string | null;
    collabDocument?: string;
    collabToken?: string | null;
    collabUser?: string;
    showTagPicker?: boolean;
    placeholder?: string;
    flat?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    editable: true,
    users: () => [],
    divisions: () => [],
    topics: () => [],
    collabUrl: null,
    showTagPicker: true,
    placeholder: 'Tulis pembahasan rapat di sini…',
    flat: false,
});

const emit = defineEmits<{
    'update:modelValue': [value: JSONContent];
}>();

const ydoc = props.collabUrl ? new Y.Doc() : null;

const provider =
    props.collabUrl && ydoc
        ? new HocuspocusProvider({
              url: props.collabUrl,
              name: props.collabDocument ?? 'meeting',
              document: ydoc,
              token: props.collabToken ?? undefined,
          })
        : null;

const MentionNode = Mention.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            type: {
                default: 'person',
                parseHTML: (element: HTMLElement) => element.getAttribute('data-mention-type') ?? 'person',
                renderHTML: (attributes: Record<string, unknown>) => ({
                    'data-mention-type': attributes.type,
                    style: 'white-space: nowrap',
                }),
            },
            responseHours: {
                default: null,
                parseHTML: (element: HTMLElement) => element.getAttribute('data-response-hours'),
                renderHTML: (attributes: Record<string, unknown>) =>
                    attributes.responseHours ? { 'data-response-hours': String(attributes.responseHours) } : {},
            },
        };
    },
});

interface MentionItem {
    id: number;
    label: string;
    type: 'person' | 'division' | 'topic';
    hint: string;
    initials: string;
}

function personAndDivisionItems(query: string): MentionItem[] {
    const normalized = query.trim().toLowerCase();

    const people = props.users
        .filter((user) => user.name.toLowerCase().includes(normalized))
        .map((user) => ({
            id: user.id,
            label: user.name,
            type: 'person' as const,
            hint: props.divisions.find((division) => division.id === user.division_id)?.name ?? 'Orang',
            initials: getInitials(user.name),
        }));

    const divisions = props.divisions
        .filter((division) => division.name.toLowerCase().includes(normalized))
        .map((division) => ({ id: division.id, label: division.name, type: 'division' as const, hint: 'Divisi', initials: '' }));

    return [...people, ...divisions];
}

function topicItems(query: string): MentionItem[] {
    const normalized = query.trim().toLowerCase();

    return props.topics
        .filter((topic) => topic.name.toLowerCase().includes(normalized))
        .map((topic) => ({ id: topic.id, label: topic.name, type: 'topic' as const, hint: 'Topik', initials: '' }));
}

function escapeHtml(value: string): string {
    return value.replace(/[&<>"']/g, (character) => {
        const entities: Record<string, string> = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        };

        return entities[character] ?? character;
    });
}

function createSuggestion(getItems: (query: string) => MentionItem[], char: '@' | '#') {
    return {
        char,
        items: ({ query }: { query: string }) => getItems(query).slice(0, 8),
        render: () => {
            let popup: HTMLDivElement | null = null;
            let items: MentionItem[] = [];
            let selected = 0;
            let command: ((item: MentionItem) => void) | null = null;

            const destroy = () => {
                popup?.remove();
                popup = null;
            };

            const select = (item: MentionItem | undefined) => {
                if (!item) {
                    return;
                }

                command?.(item);
                destroy();
            };

            const paint = () => {
                if (!popup) {
                    return;
                }

                popup.innerHTML =
                    items.length === 0
                        ? '<div class="mention-suggestion-empty">Tidak ada hasil</div>'
                        : items
                              .map((item, index) => {
                                  const avatar =
                                      item.type === 'person'
                                          ? `<span class="mention-suggestion-avatar" aria-hidden="true">${escapeHtml(item.initials)}</span>`
                                          : `<span class="mention-suggestion-type" data-type="${item.type}" aria-hidden="true">${char}</span>`;

                                  return `
                                    <div role="option" id="mention-option-${index}" aria-selected="${index === selected}" data-selected="${index === selected}" data-index="${index}" data-type="${item.type}" class="mention-suggestion-item">
                                        ${avatar}
                                        <span class="mention-suggestion-copy">
                                            <span class="mention-suggestion-label">${escapeHtml(item.label)}</span>
                                            <span class="mention-suggestion-hint">${escapeHtml(item.hint)}</span>
                                        </span>
                                    </div>
                                `;
                              })
                              .join('');

                popup.setAttribute('aria-activedescendant', items.length > 0 ? `mention-option-${selected}` : '');

                popup.querySelectorAll<HTMLElement>('[data-index]').forEach((option) => {
                    option.addEventListener('mousedown', (event) => {
                        event.preventDefault();
                        select(items[Number(option.dataset.index)]);
                    });
                });
            };

            const position = (rect: DOMRect | null) => {
                if (!popup) {
                    return;
                }

                let fallback: DOMRect | null = null;

                try {
                    const selection = window.getSelection();

                    if (selection && selection.rangeCount > 0) {
                        fallback = selection.getRangeAt(0).getBoundingClientRect();
                    }
                } catch {
                    fallback = null;
                }

                const bounds = rect ?? fallback;

                if (!bounds) {
                    return;
                }

                const popupWidth = 320;
                const left = Math.min(bounds.left + window.scrollX, window.scrollX + window.innerWidth - popupWidth - 16);
                const top = Math.min(bounds.bottom + window.scrollY + 8, window.scrollY + window.innerHeight - 300);

                popup.style.left = `${Math.max(window.scrollX + 12, left)}px`;
                popup.style.top = `${Math.max(window.scrollY + 12, top)}px`;
            };

            return {
                onStart: (props: any) => {
                    items = Array.isArray(props.items) ? props.items : [];
                    command = props.command;
                    selected = 0;
                    popup = document.createElement('div');
                    popup.className = 'mention-suggestion';
                    popup.setAttribute('role', 'listbox');
                    popup.setAttribute('aria-label', char === '@' ? 'Pilih orang atau divisi' : 'Pilih topik');
                    document.body.appendChild(popup);
                    paint();
                    position(props.clientRect?.() ?? null);
                },
                onUpdate: (props: any) => {
                    items = Array.isArray(props.items) ? props.items : [];
                    command = props.command;
                    selected = Math.max(0, Math.min(selected, items.length - 1));
                    paint();
                    position(props.clientRect?.() ?? null);
                },
                onKeyDown: (props: any) => {
                    if (!popup) {
                        return false;
                    }

                    if (props.event.key === 'ArrowDown') {
                        selected = (selected + 1) % Math.max(items.length, 1);
                        paint();

                        return true;
                    }

                    if (props.event.key === 'ArrowUp') {
                        selected = (selected - 1 + items.length) % Math.max(items.length, 1);
                        paint();

                        return true;
                    }

                    if (props.event.key === 'Home') {
                        selected = 0;
                        paint();

                        return true;
                    }

                    if (props.event.key === 'End') {
                        selected = Math.max(items.length - 1, 0);
                        paint();

                        return true;
                    }

                    if (props.event.key === 'Enter') {
                        select(items[selected]);

                        return true;
                    }

                    if (props.event.key === 'Escape') {
                        destroy();

                        return true;
                    }

                    return false;
                },
                onExit: destroy,
            };
        },
    };
}

const TopicMentionNode = MentionNode.extend({ name: 'topicMention' });

const ImageNode = Image.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            photoId: {
                default: null,
                parseHTML: (element: HTMLElement) => element.getAttribute('data-photo-id'),
                renderHTML: (attributes: Record<string, unknown>) => (attributes.photoId ? { 'data-photo-id': String(attributes.photoId) } : {}),
            },
        };
    },
});

const focusMode = ref(false);
const typewriterMode = ref(false);
const editorScroll = ref<HTMLElement | null>(null);

const editor = useEditor({
    content: sanitizeTipTapContent(props.modelValue),
    editable: props.editable,
    extensions: [
        StarterKit.configure({
            history: props.collabUrl ? false : undefined,
        }),
        Placeholder.configure({
            placeholder: props.placeholder,
        }),
        SlashCommand,
        Link.configure({
            openOnClick: false,
            autolink: true,
        }),
        ImageNode.configure({
            inline: false,
            allowBase64: false,
            HTMLAttributes: { class: 'meeting-image' },
        }),
        TaskList,
        TaskItem.configure({ nested: true }),
        Table.configure({ resizable: true }),
        TableRow,
        TableCell,
        TableHeader,
        MentionNode.configure({
            HTMLAttributes: { class: 'mention whitespace-nowrap' },
            suggestion: createSuggestion(personAndDivisionItems, '@') as any,
        }),
        TopicMentionNode.configure({
            HTMLAttributes: { class: 'mention whitespace-nowrap' },
            suggestion: createSuggestion(topicItems, '#') as any,
        }),
        ...(ydoc && provider
            ? [
                  Collaboration.configure({ document: ydoc }),
                  CollaborationCursor.configure({
                      provider,
                      user: { name: props.collabUser ?? 'Pengguna', color: '#2456C7' },
                  }),
              ]
            : []),
    ],
    onUpdate: ({ editor: instance }) => {
        emit('update:modelValue', instance.getJSON());
        updateWordCount();
    },
    onSelectionUpdate: () => {
        centerCaret();
    },
});

let seedTimer: ReturnType<typeof setTimeout> | null = null;
let contentSeeded = !provider;

function seedCollaborativeContent() {
    if (contentSeeded || !editor.value || !props.modelValue) {
        return;
    }

    if (editor.value.getText().trim().length > 0) {
        contentSeeded = true;

        return;
    }

    editor.value.commands.setContent(sanitizeTipTapContent(props.modelValue), false);
    contentSeeded = true;
}

if (provider) {
    provider.on('synced', () => {
        if (seedTimer) {
            clearTimeout(seedTimer);
        }

        seedTimer = setTimeout(seedCollaborativeContent, 150);
    });

    setTimeout(seedCollaborativeContent, 2500);
}

const speechSupported = typeof window !== 'undefined' && ('SpeechRecognition' in window || 'webkitSpeechRecognition' in window);
const isListening = ref(false);
const speechError = ref<string | null>(null);
let recognition: any = null;

function startDictation() {
    const SpeechRecognition = (window as any).SpeechRecognition ?? (window as any).webkitSpeechRecognition;

    if (!SpeechRecognition) {
        speechError.value = 'Browser ini belum mendukung dikte suara. Gunakan Chrome atau Edge.';

        return;
    }

    speechError.value = null;
    recognition = new SpeechRecognition();
    recognition.lang = 'id-ID';
    recognition.continuous = true;
    recognition.interimResults = true;

    recognition.onstart = () => {
        isListening.value = true;
    };

    recognition.onresult = (event: any) => {
        let finalText = '';

        for (let index = event.resultIndex; index < event.results.length; index++) {
            if (event.results[index].isFinal) {
                finalText += event.results[index][0].transcript;
            }
        }

        if (finalText.trim() !== '' && editor.value) {
            editor.value.chain().focus().insertContent(`${finalText.trim()} `).run();
        }
    };

    recognition.onerror = (event: any) => {
        speechError.value =
            event.error === 'not-allowed'
                ? 'Akses mikrofon ditolak. Izinkan mikrofon di pengaturan browser.'
                : 'Dikte suara gagal. Periksa mikrofon lalu coba lagi.';
        isListening.value = false;
    };

    recognition.onend = () => {
        isListening.value = false;
    };

    recognition.start();
}

function stopDictation() {
    recognition?.stop();
    recognition = null;
    isListening.value = false;
}

function toggleDictation() {
    if (isListening.value) {
        stopDictation();

        return;
    }

    startDictation();
}

const tagSelection = ref('');

const tagOptions = computed(() => [
    ...props.users.map((user) => ({
        key: `person:${user.id}`,
        type: 'person',
        id: user.id,
        label: user.name,
    })),
    ...props.divisions.map((division) => ({
        key: `division:${division.id}`,
        type: 'division',
        id: division.id,
        label: division.name,
    })),
    ...props.topics.map((topic) => ({
        key: `topic:${topic.id}`,
        type: 'topic',
        id: topic.id,
        label: topic.name,
    })),
]);

function insertTag(value?: string | number) {
    const key = String(value ?? tagSelection.value);
    const selected = tagOptions.value.find((option) => option.key === key);

    if (!selected || !editor.value) {
        return;
    }

    editor.value
        .chain()
        .focus()
        .insertContent({ type: 'mention', attrs: { id: selected.id, label: selected.label, type: selected.type } })
        .run();

    tagSelection.value = '';
}

const linkOpen = ref(false);
const linkUrl = ref('');

function openLinkDialog() {
    if (!editor.value) {
        return;
    }

    linkUrl.value = (editor.value.getAttributes('link').href as string | undefined) ?? '';
    linkOpen.value = true;
}

function applyLink() {
    if (!editor.value) {
        return;
    }

    const url = linkUrl.value.trim();

    if (!url) {
        editor.value.chain().focus().extendMarkRange('link').unsetLink().run();
    } else {
        editor.value.chain().focus().extendMarkRange('link').setLink({ href: url }).run();
    }

    linkOpen.value = false;
}

function removeLink() {
    editor.value?.chain().focus().extendMarkRange('link').unsetLink().run();
    linkOpen.value = false;
}

const wordCount = ref(0);
const readingTime = computed(() => Math.max(1, Math.ceil(wordCount.value / 200)));

function updateWordCount() {
    const text = editor.value?.getText() ?? '';
    const trimmed = text.trim();
    wordCount.value = trimmed ? trimmed.split(/\s+/).length : 0;
}

function centerCaret() {
    if (!typewriterMode.value || !editor.value) {
        return;
    }

    const view = editor.value.view;
    const coords = view.coordsAtPos(view.state.selection.head);
    const behavior: ScrollBehavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
    const container = focusMode.value ? editorScroll.value : null;

    if (container) {
        const rect = container.getBoundingClientRect();
        container.scrollBy({ top: coords.top - rect.top - rect.height / 2, behavior });
    } else {
        window.scrollBy({ top: coords.top - window.innerHeight / 2, behavior });
    }
}

function toggleFocusMode() {
    focusMode.value = !focusMode.value;
}

function handleEscape(event: KeyboardEvent) {
    if ((event.ctrlKey || event.metaKey) && event.shiftKey && event.key.toLowerCase() === 'f') {
        event.preventDefault();
        focusMode.value = !focusMode.value;

        return;
    }

    if (event.key === 'Escape' && focusMode.value && !document.querySelector('.mention-suggestion')) {
        focusMode.value = false;
    }
}

watch(focusMode, (value) => {
    document.body.classList.toggle('overflow-hidden', value);
});

watch(
    () => props.modelValue,
    (value) => {
        if (!editor.value || props.collabUrl || !value) {
            return;
        }

        if (JSON.stringify(value) !== JSON.stringify(editor.value.getJSON())) {
            editor.value.commands.setContent(sanitizeTipTapContent(value), false);
        }
    },
    { deep: true },
);

watch(
    () => props.editable,
    (editable) => editor.value?.setEditable(editable),
);

onMounted(() => {
    document.addEventListener('keydown', handleEscape);
    window.setTimeout(updateWordCount, 200);
});

onBeforeUnmount(() => {
    if (seedTimer) {
        clearTimeout(seedTimer);
    }

    document.removeEventListener('keydown', handleEscape);
    document.body.classList.remove('overflow-hidden');
    recognition?.stop();
    provider?.destroy();
    ydoc?.destroy();
    editor.value?.destroy();
});

function removeImages() {
    if (!editor.value) {
        return;
    }

    const positions: number[] = [];

    editor.value.state.doc.descendants((node, pos) => {
        if (node.type.name === 'image') {
            positions.push(pos);
        }
    });

    if (positions.length === 0) {
        return;
    }

    editor.value
        .chain()
        .focus()
        .command(({ tr }) => {
            positions.reverse().forEach((pos) => {
                const node = tr.doc.nodeAt(pos);

                if (node) {
                    tr.delete(pos, pos + node.nodeSize);
                }
            });

            return true;
        })
        .run();
}

function insertPhoto(src: string) {
    if (!editor.value) {
        return;
    }

    editor.value
        .chain()
        .focus()
        .insertContent([{ type: 'image', attrs: { src } }, { type: 'paragraph' }])
        .run();
}

function focusEditor() {
    editor.value?.commands.focus();
}

defineExpose({
    getJSON: () => editor.value?.getJSON(),
    insertPhoto,
    removeImages,
    focusEditor,
});
</script>

<template>
    <div
        :data-readonly="!editable"
        :class="
            focusMode
                ? 'fixed inset-0 z-[70] flex flex-col bg-background'
                : props.flat
                  ? 'group'
                  : 'group rounded-lg border border-border/80 bg-card shadow-soft-sm transition-[border-color,box-shadow] duration-base ease-out-soft focus-within:border-primary/40 focus-within:shadow-soft-md'
        "
    >
        <div
            v-if="editor && editable"
            role="toolbar"
            aria-label="Format notulensi"
            :class="
                focusMode
                    ? 'sticky top-0 z-20 flex flex-nowrap items-center gap-0.5 overflow-x-auto border-b border-border/70 bg-surface px-3 py-2 [&>button]:shrink-0'
                    : 'sticky top-14 z-20 flex flex-nowrap items-center gap-0.5 overflow-x-auto rounded-t-lg border-b border-border/70 bg-surface px-2 py-2 shadow-sm md:top-16 md:flex-wrap md:overflow-visible [&>button]:shrink-0'
            "
        >
            <div class="flex items-center gap-0.5">
                <Button
                    type="button"
                    :variant="editor.isActive('bold') ? 'secondary' : 'ghost'"
                    size="icon"
                    class="size-8"
                    aria-label="Tebal"
                    :aria-pressed="editor.isActive('bold')"
                    @click="editor.chain().focus().toggleBold().run()"
                >
                    <Bold />
                </Button>
                <Button
                    type="button"
                    :variant="editor.isActive('italic') ? 'secondary' : 'ghost'"
                    size="icon"
                    class="size-8"
                    aria-label="Miring"
                    :aria-pressed="editor.isActive('italic')"
                    @click="editor.chain().focus().toggleItalic().run()"
                >
                    <Italic />
                </Button>
                <Button
                    type="button"
                    :variant="editor.isActive('heading', { level: 2 }) ? 'secondary' : 'ghost'"
                    size="icon"
                    class="size-8"
                    aria-label="Judul bagian"
                    :aria-pressed="editor.isActive('heading', { level: 2 })"
                    @click="editor.chain().focus().toggleHeading({ level: 2 }).run()"
                >
                    <Heading2 />
                </Button>
            </div>

            <span class="mx-1 h-5 w-px bg-border" aria-hidden="true" />

            <div class="flex items-center gap-0.5">
                <Button
                    type="button"
                    :variant="editor.isActive('bulletList') ? 'secondary' : 'ghost'"
                    size="icon"
                    class="size-8"
                    aria-label="Daftar butir"
                    :aria-pressed="editor.isActive('bulletList')"
                    @click="editor.chain().focus().toggleBulletList().run()"
                >
                    <List />
                </Button>
                <Button
                    type="button"
                    :variant="editor.isActive('orderedList') ? 'secondary' : 'ghost'"
                    size="icon"
                    class="size-8"
                    aria-label="Daftar bernomor"
                    :aria-pressed="editor.isActive('orderedList')"
                    @click="editor.chain().focus().toggleOrderedList().run()"
                >
                    <ListOrdered />
                </Button>
                <Button
                    type="button"
                    :variant="editor.isActive('taskList') ? 'secondary' : 'ghost'"
                    size="icon"
                    class="size-8"
                    aria-label="Daftar tugas"
                    :aria-pressed="editor.isActive('taskList')"
                    @click="editor.chain().focus().toggleTaskList().run()"
                >
                    <ListTodo />
                </Button>
            </div>

            <span class="mx-1 h-5 w-px bg-border" aria-hidden="true" />

            <div class="flex items-center gap-0.5">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="size-8"
                    aria-label="Sisipkan tabel"
                    @click="editor.chain().focus().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run()"
                >
                    <Table2 />
                </Button>
                <Button type="button" variant="ghost" size="icon" class="size-8" aria-label="Sisipkan tautan" @click="openLinkDialog">
                    <Link2 />
                </Button>
            </div>

            <span class="mx-1 h-5 w-px bg-border" aria-hidden="true" />

            <div class="flex items-center gap-0.5">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="size-8"
                    aria-label="Urungkan"
                    :disabled="!editor.can().undo()"
                    @click="editor.chain().focus().undo().run()"
                >
                    <Undo2 />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="size-8"
                    aria-label="Ulangi"
                    :disabled="!editor.can().redo()"
                    @click="editor.chain().focus().redo().run()"
                >
                    <Redo2 />
                </Button>
            </div>

            <span class="mx-1 h-5 w-px bg-border" aria-hidden="true" />

            <Button
                type="button"
                :variant="isListening ? 'destructive' : 'ghost'"
                size="icon"
                class="size-8"
                :aria-label="speechSupported ? (isListening ? 'Hentikan dikte' : 'Dikte suara') : 'Browser tidak mendukung dikte suara'"
                :aria-pressed="isListening"
                :disabled="!speechSupported"
                @click="toggleDictation"
            >
                <MicOff v-if="isListening" />
                <Mic v-else />
            </Button>

            <span
                v-if="isListening"
                class="ml-1 inline-flex items-center gap-1.5 rounded-full bg-destructive-soft px-2 py-1 text-xs font-medium text-destructive-strong"
            >
                <span class="size-1.5 animate-pulse rounded-full bg-destructive" aria-hidden="true" />
                Mendengarkan
            </span>

            <div class="ml-auto flex items-center gap-1">
                <template v-if="props.showTagPicker && !focusMode">
                    <AtSign class="size-4 text-subtle-foreground" aria-hidden="true" />
                    <Select
                        v-model="tagSelection"
                        wrapper-class="w-48 shrink-0"
                        class="h-8 text-xs"
                        aria-label="Sisipkan tag"
                        @update:model-value="insertTag"
                    >
                        <option value="">Sisipkan tag…</option>
                        <optgroup label="Orang">
                            <option v-for="option in tagOptions.filter((item) => item.type === 'person')" :key="option.key" :value="option.key">
                                @{{ option.label }}
                            </option>
                        </optgroup>
                        <optgroup label="Divisi">
                            <option v-for="option in tagOptions.filter((item) => item.type === 'division')" :key="option.key" :value="option.key">
                                @{{ option.label }}
                            </option>
                        </optgroup>
                        <optgroup label="Topik">
                            <option v-for="option in tagOptions.filter((item) => item.type === 'topic')" :key="option.key" :value="option.key">
                                #{{ option.label }}
                            </option>
                        </optgroup>
                    </Select>
                </template>

                <Button
                    type="button"
                    :variant="typewriterMode ? 'secondary' : 'ghost'"
                    size="icon"
                    class="size-8"
                    aria-label="Typewriter scrolling"
                    :aria-pressed="typewriterMode"
                    @click="typewriterMode = !typewriterMode"
                >
                    <AlignCenterVertical />
                </Button>

                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="size-8"
                    :aria-label="focusMode ? 'Keluar mode fokus (Ctrl+Shift+F)' : 'Mode fokus (Ctrl+Shift+F)'"
                    :aria-pressed="focusMode"
                    @click="toggleFocusMode"
                >
                    <Minimize2 v-if="focusMode" />
                    <Maximize2 v-else />
                </Button>
            </div>
        </div>

        <p
            v-if="speechError"
            class="mx-3 mt-3 flex items-start gap-2 rounded-md border border-destructive/20 bg-destructive-soft px-3 py-2 text-xs leading-relaxed text-destructive-strong"
            role="alert"
        >
            {{ speechError }}
        </p>

        <div ref="editorScroll" :class="focusMode ? 'min-h-0 flex-1 overflow-y-auto' : ''">
            <EditorContent :editor="editor" class="meeting-editor" />
        </div>

        <div
            v-if="editor && editable"
            class="flex flex-wrap items-center justify-between gap-2 border-t border-border/60 px-4 py-2 text-xs text-muted-foreground"
        >
            <span class="tabular-nums">{{ wordCount }} kata</span>
            <span class="tabular-nums">± {{ readingTime }} menit baca</span>
            <span v-if="focusMode" class="hidden sm:inline">Esc untuk keluar dari mode fokus</span>
        </div>

        <Dialog v-model:open="linkOpen">
            <DialogContent class="z-[80] sm:max-w-md">
                <form class="space-y-4" @submit.prevent="applyLink">
                    <DialogHeader>
                        <DialogTitle>Tautan</DialogTitle>
                        <DialogDescription>Masukkan alamat tautan untuk teks yang dipilih.</DialogDescription>
                    </DialogHeader>

                    <div class="space-y-1.5">
                        <Label for="editor-link-url">Alamat tautan</Label>
                        <Input id="editor-link-url" v-model="linkUrl" placeholder="https://…" autofocus />
                    </div>

                    <DialogFooter>
                        <Button v-if="editor?.isActive('link')" type="button" variant="ghost" @click="removeLink">Hapus tautan</Button>
                        <Button type="button" variant="outline" @click="linkOpen = false">Batal</Button>
                        <Button type="submit">Terapkan</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
````

<a id="file-49"></a>
### 49. `resources/js/layouts/AppLayout.vue`

````vue
<script setup lang="ts">
import FlashMessages from '@/components/FlashMessages.vue';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

const props = withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppLayout :breadcrumbs="props.breadcrumbs">
        <FlashMessages />
        <slot />
    </AppLayout>
</template>
````

<a id="file-50"></a>
### 50. `resources/js/lib/labels.ts`

````ts
export const meetingTypeLabels: Record<string, string> = {
    daily: 'Rapat Harian',
    weekly: 'Rapat Mingguan',
    division: 'Rapat Divisi',
    cross_division: 'Rapat Lintas Divisi',
    management: 'Rapat Manajemen',
    other: 'Lainnya',
};

export const documentTypeLabels: Record<string, string> = {
    meeting: 'Notulen',
    proposal: 'Proposal',
    brochure: 'Brosur',
    report: 'Laporan',
    other: 'Dokumen Lain',
};

export const documentTypeClasses: Record<string, string> = {
    meeting: 'bg-person-surface text-person',
    proposal: 'bg-topic-surface text-topic',
    brochure: 'bg-division-surface text-division',
    report: 'bg-success/10 text-success',
    other: 'bg-muted text-muted-foreground',
};

export const statusLabels: Record<string, string> = {
    draft: 'Draf',
    final: 'Final',
    locked: 'Terkunci',
};

export const confidentialityLabels: Record<string, string> = {
    open: 'Terbuka',
    division: 'Divisi',
    restricted: 'Terbatas',
    secret: 'Rahasia',
};

export const confidentialityClasses: Record<string, string> = {
    open: 'bg-success/10 text-success',
    division: 'bg-person-surface text-person',
    restricted: 'bg-division-surface text-division',
    secret: 'bg-destructive/10 text-destructive',
};

export const statusClasses: Record<string, string> = {
    draft: 'bg-muted text-muted-foreground',
    final: 'bg-success/10 text-success',
    locked: 'bg-secondary text-secondary-foreground',
};

export const actionStatusLabels: Record<string, string> = {
    new: 'Baru',
    in_progress: 'Berjalan',
    done: 'Selesai',
    cancelled: 'Dibatalkan',
};

export const actionStatusClasses: Record<string, string> = {
    new: 'bg-muted text-muted-foreground',
    in_progress: 'bg-person-surface text-person',
    done: 'bg-success/10 text-success',
    cancelled: 'bg-secondary text-secondary-foreground',
};

export const attendanceLabels: Record<string, string> = {
    invited: 'Diundang',
    present: 'Hadir',
    absent: 'Tidak hadir',
    excused: 'Izin',
};

export const roleLabels: Record<string, string> = {
    admin: 'Admin',
    notulis: 'Notulis',
    member: 'Anggota',
    reader: 'Pembaca',
};

export function formatDate(value?: string | null): string {
    if (!value) return '-';

    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(new Date(value));
}

export function formatDateTime(value?: string | null): string {
    if (!value) return '-';

    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value));
}
````

<a id="file-51"></a>
### 51. `resources/js/pages/Meetings/Index.vue`

> Catatan: Filter, preset, rentang tanggal cepat, skeleton, empty state, dan aria-busy.

````vue
<script setup lang="ts">
import DocumentTypeBadge from '@/components/DocumentTypeBadge.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, meetingTypeLabels, statusLabels } from '@/lib/labels';
import { type BreadcrumbItem, type Division, type Meeting } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Bookmark, FileText, Plus, RotateCcw, Search, SlidersHorizontal, Trash2, X } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}

const props = defineProps<{
    meetings: Paginated<Meeting>;
    filters: Record<string, string | null>;
    divisions: Division[];
    topics: { id: number; name: string }[];
    documentTypes: { value: string; label: string }[];
    canCreate: boolean;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dokumen', href: '/notulen' }];

function dateParts(value?: string | null): { day: string; month: string } {
    if (!value) {
        return { day: '--', month: '-' };
    }

    const date = new Date(value);

    return {
        day: new Intl.DateTimeFormat('id-ID', { day: '2-digit' }).format(date),
        month: new Intl.DateTimeFormat('id-ID', { month: 'short' }).format(date),
    };
}

const filters = reactive({
    search: props.filters.search ?? '',
    division: props.filters.division ?? '',
    topic: props.filters.topic ?? '',
    status: props.filters.status ?? '',
    type: props.filters.type ?? '',
    document_type: props.filters.document_type ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});

const isLoading = ref(false);
const toast = useToast();

function toDateInputValue(date: Date): string {
    const copy = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);

    return copy.toISOString().slice(0, 10);
}

function setDateRange(days: number) {
    const to = new Date();
    const from = new Date();
    from.setDate(to.getDate() - days);
    filters.from = toDateInputValue(from);
    filters.to = toDateInputValue(to);
    applyFilters();
}

function clearDateRange() {
    filters.from = '';
    filters.to = '';
    applyFilters();
}

interface FilterPreset {
    id: string;
    name: string;
    filters: Record<string, string>;
}

const presetStorageKey = 'mom.meeting-filter-presets';

function loadPresets(): FilterPreset[] {
    if (typeof window === 'undefined') {
        return [];
    }

    try {
        const raw = window.localStorage.getItem(presetStorageKey);

        return raw ? (JSON.parse(raw) as FilterPreset[]) : [];
    } catch {
        return [];
    }
}

const presets = ref<FilterPreset[]>(loadPresets());
const presetDialogOpen = ref(false);
const presetName = ref('');

function persistPresets() {
    if (typeof window === 'undefined') {
        return;
    }

    window.localStorage.setItem(presetStorageKey, JSON.stringify(presets.value));
}

function savePreset() {
    const name = presetName.value.trim();

    if (!name) {
        return;
    }

    presets.value = [...presets.value, { id: `${Date.now()}`, name, filters: { ...filters } }];
    persistPresets();
    presetName.value = '';
    toast.success('Preset disimpan', name);
}

function applyPreset(preset: FilterPreset) {
    Object.assign(filters, { search: '', division: '', topic: '', status: '', type: '', document_type: '', from: '', to: '' }, preset.filters);
    presetDialogOpen.value = false;
    applyFilters();
}

function deletePreset(id: string) {
    const removed = presets.value.find((preset) => preset.id === id);
    presets.value = presets.value.filter((preset) => preset.id !== id);
    persistPresets();

    if (!removed) {
        return;
    }

    toast.push({
        title: 'Preset dihapus',
        description: removed.name,
        variant: 'neutral',
        actionLabel: 'Urungkan',
        onAction: () => {
            presets.value = [...presets.value, removed];
            persistPresets();
        },
    });
}

type FilterKey = keyof typeof filters;

const activeFilterChips = computed<{ key: FilterKey; label: string }[]>(() => {
    const chips: { key: FilterKey; label: string }[] = [];

    if (filters.search) {
        chips.push({ key: 'search', label: `Cari: ${filters.search}` });
    }

    if (filters.division) {
        const division = props.divisions.find((item) => String(item.id) === filters.division);
        chips.push({ key: 'division', label: `Divisi: ${division?.name ?? filters.division}` });
    }

    if (filters.topic) {
        const topic = props.topics.find((item) => String(item.id) === filters.topic);
        chips.push({ key: 'topic', label: `Topik: #${topic?.name ?? filters.topic}` });
    }

    if (filters.document_type) {
        const type = props.documentTypes.find((item) => item.value === filters.document_type);
        chips.push({ key: 'document_type', label: `Jenis: ${type?.label ?? filters.document_type}` });
    }

    if (filters.type) {
        chips.push({ key: 'type', label: `Rapat: ${meetingTypeLabels[filters.type] ?? filters.type}` });
    }

    if (filters.status) {
        chips.push({ key: 'status', label: `Status: ${statusLabels[filters.status] ?? filters.status}` });
    }

    if (filters.from) {
        chips.push({ key: 'from', label: `Dari: ${filters.from}` });
    }

    if (filters.to) {
        chips.push({ key: 'to', label: `Sampai: ${filters.to}` });
    }

    return chips;
});

function clearFilter(key: FilterKey) {
    filters[key] = '';
    applyFilters();
}

function applyFilters() {
    isLoading.value = true;
    router.get(route('meetings.index'), { ...filters }, { preserveState: true, replace: true, onFinish: () => (isLoading.value = false) });
}

function resetFilters() {
    const previous = { ...filters };

    Object.assign(filters, {
        search: '',
        division: '',
        topic: '',
        status: '',
        type: '',
        document_type: '',
        from: '',
        to: '',
    });

    toast.push({
        title: 'Filter direset',
        description: 'Filter sebelumnya masih bisa dikembalikan.',
        variant: 'info',
        actionLabel: 'Urungkan',
        onAction: () => {
            Object.assign(filters, previous);
            applyFilters();
        },
    });

    applyFilters();
}
</script>

<template>
    <Head title="Dokumen" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader title="Notulen & Dokumen" description="Seluruh notulen, proposal, laporan, dan brosur yang dapat Anda akses.">
                <template #actions>
                    <Button v-if="props.canCreate" as-child>
                        <Link :href="route('meetings.create')">
                            <Plus class="size-4" aria-hidden="true" />
                            Buat dokumen
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <form class="rounded-lg border border-border bg-card p-4 md:p-5" @submit.prevent="applyFilters">
                <div class="mb-4 flex items-start gap-3">
                    <div class="flex size-9 shrink-0 items-center justify-center rounded-md bg-accent text-accent-foreground">
                        <SlidersHorizontal class="size-4" aria-hidden="true" />
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-foreground">Cari dan filter dokumen</p>
                        <p class="text-xs leading-relaxed text-muted-foreground">Kombinasikan kata kunci, divisi, topik, status, dan tanggal.</p>
                    </div>
                    <Button type="button" variant="outline" size="sm" class="ml-auto shrink-0" @click="presetDialogOpen = true">
                        <Bookmark class="size-3.5" aria-hidden="true" />
                        Preset
                    </Button>
                </div>

                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="space-y-1.5 sm:col-span-2">
                        <Label for="meeting-search">Cari</Label>
                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input
                                id="meeting-search"
                                v-model="filters.search"
                                type="search"
                                placeholder="Judul atau isi dokumen"
                                class="pl-9 pr-9 [&::-webkit-search-cancel-button]:hidden"
                            />
                            <button
                                v-if="filters.search"
                                type="button"
                                class="absolute right-2 top-1/2 -translate-y-1/2 rounded-sm p-1 text-muted-foreground transition-colors duration-fast hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                aria-label="Hapus kata kunci"
                                @click="filters.search = ''"
                            >
                                <X class="size-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="filter-division">Divisi</Label>
                        <Select id="filter-division" v-model="filters.division">
                            <option value="">Semua divisi</option>
                            <option v-for="division in props.divisions" :key="division.id" :value="String(division.id)">{{ division.name }}</option>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="filter-topic">Topik</Label>
                        <Select id="filter-topic" v-model="filters.topic">
                            <option value="">Semua topik</option>
                            <option v-for="topic in props.topics" :key="topic.id" :value="String(topic.id)">#{{ topic.name }}</option>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="filter-document-type">Jenis dokumen</Label>
                        <Select id="filter-document-type" v-model="filters.document_type">
                            <option value="">Semua jenis</option>
                            <option v-for="type in props.documentTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="filter-meeting-type">Jenis rapat</Label>
                        <Select id="filter-meeting-type" v-model="filters.type">
                            <option value="">Semua jenis rapat</option>
                            <option v-for="(label, value) in meetingTypeLabels" :key="value" :value="value">{{ label }}</option>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="filter-status">Status</Label>
                        <Select id="filter-status" v-model="filters.status">
                            <option value="">Semua status</option>
                            <option v-for="(label, value) in statusLabels" :key="value" :value="value">{{ label }}</option>
                        </Select>
                    </div>

                    <div class="space-y-1.5 sm:col-span-2">
                        <Label>Rentang tanggal</Label>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <Input v-model="filters.from" type="date" aria-label="Dari tanggal" />
                            <Input v-model="filters.to" type="date" aria-label="Sampai tanggal" />
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 pt-1">
                            <button
                                type="button"
                                class="inline-flex items-center rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground transition-colors duration-fast hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring max-sm:min-h-11"
                                @click="setDateRange(6)"
                            >
                                7 hari terakhir
                            </button>
                            <button
                                type="button"
                                class="inline-flex items-center rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground transition-colors duration-fast hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring max-sm:min-h-11"
                                @click="setDateRange(29)"
                            >
                                30 hari terakhir
                            </button>
                            <button
                                v-if="filters.from || filters.to"
                                type="button"
                                class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium text-primary transition-colors duration-fast hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring max-sm:min-h-11"
                                @click="clearDateRange"
                            >
                                Hapus tanggal
                            </button>
                        </div>
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-end gap-2 border-t border-border/60 pt-4">
                    <Button type="button" variant="outline" @click="resetFilters">Reset</Button>
                    <Button type="submit">
                        <Search class="size-4" aria-hidden="true" />
                        Terapkan filter
                    </Button>
                </div>
            </form>

            <div v-if="activeFilterChips.length" class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-medium text-subtle-foreground">Filter aktif</span>
                <button
                    v-for="chip in activeFilterChips"
                    :key="chip.key"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-full border border-border bg-surface px-2.5 py-1 text-xs text-secondary-foreground transition-colors duration-fast ease-out-soft hover:border-primary/30 hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/40"
                    :aria-label="`Hapus filter ${chip.label}`"
                    @click="clearFilter(chip.key)"
                >
                    {{ chip.label }}
                    <X class="size-3" aria-hidden="true" />
                </button>
                <Button variant="ghost" size="sm" @click="resetFilters">Hapus semua</Button>
            </div>

            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-foreground">Daftar dokumen</h2>
                    <p class="text-xs text-muted-foreground">
                        {{ props.meetings.total }} dokumen{{ activeFilterChips.length ? ' sesuai filter' : '' }}
                    </p>
                </div>
            </div>

            <div v-if="isLoading" class="overflow-hidden rounded-lg border border-border bg-card" aria-busy="true" aria-label="Memuat dokumen">
                <div v-for="index in 3" :key="index" class="flex items-center gap-4 border-b border-border/60 p-4 last:border-b-0">
                    <Skeleton class="size-10 shrink-0 rounded-md" />
                    <div class="min-w-0 flex-1 space-y-2">
                        <Skeleton class="h-4 w-2/3" />
                        <Skeleton class="h-3 w-1/2" />
                    </div>
                    <Skeleton class="h-5 w-16 rounded-full" />
                </div>
            </div>

            <EmptyState
                v-else-if="props.meetings.data.length === 0"
                :icon="FileText"
                title="Tidak ada dokumen yang cocok"
                description="Coba longgarkan filter, atau buat dokumen baru bila Anda memiliki akses notulis."
            >
                <div class="flex flex-wrap justify-center gap-2">
                    <Button variant="outline" @click="resetFilters">
                        <RotateCcw class="size-4" aria-hidden="true" />
                        Reset filter
                    </Button>
                    <Button v-if="props.canCreate" as-child>
                        <Link :href="route('meetings.create')">
                            <Plus class="size-4" aria-hidden="true" />
                            Buat dokumen
                        </Link>
                    </Button>
                </div>
            </EmptyState>

            <div v-else class="overflow-hidden rounded-lg border border-border bg-card" :aria-busy="isLoading">
                <Link
                    v-for="meeting in props.meetings.data"
                    :key="meeting.id"
                    :href="route('meetings.show', meeting.id)"
                    class="group flex flex-col gap-3 border-b border-border p-4 transition-colors duration-fast ease-ui last:border-b-0 hover:bg-muted/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring sm:flex-row sm:items-center sm:gap-4 md:p-5"
                >
                    <div class="hidden w-12 shrink-0 flex-col items-center justify-center rounded-md border border-border bg-muted/40 py-2 sm:flex">
                        <span class="text-[11px] font-medium text-muted-foreground">{{ dateParts(meeting.scheduled_at).month }}</span>
                        <span class="text-lg font-semibold leading-6 text-foreground">{{ dateParts(meeting.scheduled_at).day }}</span>
                    </div>

                    <div class="min-w-0 flex-1 space-y-1.5">
                        <p class="truncate font-medium leading-snug text-foreground transition-colors group-hover:text-primary">
                            {{ meeting.title }}
                        </p>
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs leading-relaxed text-muted-foreground">
                            <DocumentTypeBadge :type="meeting.document_type" />
                            <span>{{ meetingTypeLabels[meeting.meeting_type] }}</span>
                            <span aria-hidden="true">·</span>
                            <span>{{ formatDateTime(meeting.scheduled_at) }}</span>
                            <span aria-hidden="true">·</span>
                            <span>{{ meeting.division?.name ?? 'Tanpa divisi' }}</span>
                            <span aria-hidden="true">·</span>
                            <span>Notulis: {{ meeting.creator?.name ?? '-' }}</span>
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                        <StatusBadge kind="confidentiality" :value="meeting.confidentiality" />
                        <StatusBadge kind="meeting" :value="meeting.status" />
                    </div>
                </Link>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-muted-foreground">
                    Menampilkan {{ props.meetings.from ?? 0 }}–{{ props.meetings.to ?? 0 }} dari {{ props.meetings.total }} dokumen
                </p>
                <Pagination :links="props.meetings.links" />
            </div>
        </div>

        <Dialog v-model:open="presetDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Preset filter</DialogTitle>
                    <DialogDescription>Simpan kombinasi filter untuk dipakai lagi tanpa mengatur ulang.</DialogDescription>
                </DialogHeader>

                <div class="space-y-4">
                    <div class="space-y-1.5">
                        <Label for="preset-name">Nama preset</Label>
                        <div class="flex gap-2">
                            <Input
                                id="preset-name"
                                v-model="presetName"
                                placeholder="Contoh: Rapat IT bulan ini"
                                @keydown.enter.prevent="savePreset"
                            />
                            <Button type="button" :disabled="!presetName.trim()" @click="savePreset">Simpan</Button>
                        </div>
                    </div>

                    <div v-if="presets.length" class="space-y-2">
                        <p class="text-xs font-medium text-subtle-foreground">Preset tersimpan</p>
                        <div
                            v-for="preset in presets"
                            :key="preset.id"
                            class="flex items-center justify-between gap-2 rounded-md border border-border/70 p-2"
                        >
                            <button
                                type="button"
                                class="min-w-0 flex-1 truncate text-left text-sm font-medium hover:text-primary"
                                @click="applyPreset(preset)"
                            >
                                {{ preset.name }}
                            </button>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-8"
                                :aria-label="`Hapus preset ${preset.name}`"
                                @click="deletePreset(preset.id)"
                            >
                                <Trash2 class="size-4" aria-hidden="true" />
                            </Button>
                        </div>
                    </div>

                    <p v-else class="text-sm text-muted-foreground">Belum ada preset. Simpan filter saat ini untuk mulai.</p>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="presetDialogOpen = false">Tutup</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
````

<a id="file-52"></a>
### 52. `resources/js/pages/Meetings/Create.vue`

> Catatan: Form dua kolom, validasi inline dengan aria-describedby, pencarian peserta, dan autosave pada Edit.

````vue
<script setup lang="ts">
import AvatarGroup from '@/components/AvatarGroup.vue';
import MeetingEditor from '@/components/MeetingEditor.vue';
import MinutesCanvas from '@/components/minutes/MinutesCanvas.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout.vue';
import { confidentialityLabels, documentTypeClasses, documentTypeLabels, meetingTypeLabels } from '@/lib/labels';
import { type BreadcrumbItem, type Division, type User } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import type { JSONContent } from '@tiptap/core';
import { CalendarDays, FileText, Link2, MapPin, Search, ShieldCheck, Users } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

interface Template {
    id: number;
    name: string;
    document_type: string;
    meeting_type: string;
    description: string | null;
    sections: string[] | null;
    content: JSONContent | null;
}

const props = defineProps<{
    templates: Template[];
    divisions: Division[];
    users: (Pick<User, 'id' | 'name' | 'email'> & { division_id: number | null })[];
    topics: { id: number; name: string }[];
    defaultContent: JSONContent;
    documentTypes: { value: string; label: string; description: string }[];
    creatorName: string;
    approverName: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dokumen', href: '/notulen' },
    { title: 'Buat', href: '/notulen/buat' },
];

const now = new Date();
const localNow = new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);

interface CreateForm {
    title: string;
    nomor_notulensi: string;
    editor_mode: 'docs' | 'sheet';
    meeting_type: string;
    meeting_template_id: string;
    division_id: string;
    scheduled_at: string;
    location: string;
    meeting_link: string;
    agenda: string;
    confidentiality: string;
    participant_ids: number[];
    content: JSONContent;
}

const form = useForm<CreateForm>({
    title: '',
    nomor_notulensi: '',
    editor_mode: 'docs',
    meeting_type: 'division',
    meeting_template_id: '',
    division_id: '',
    scheduled_at: localNow,
    location: '',
    meeting_link: '',
    agenda: '',
    confidentiality: 'division',
    participant_ids: [],
    content: props.defaultContent as JSONContent,
});

const selectedTemplate = computed(() => props.templates.find((template) => String(template.id) === String(form.meeting_template_id)));
const participantCount = computed(() => form.participant_ids.length);
const isMeetingDocument = computed(() => !selectedTemplate.value || selectedTemplate.value.document_type === 'meeting');

const groupedTemplates = computed(() => {
    const groups: Record<string, Template[]> = {};

    for (const template of props.templates) {
        groups[template.document_type] ??= [];
        groups[template.document_type].push(template);
    }

    return Object.entries(groups).map(([value, templates]) => ({
        value,
        label: documentTypeLabels[value] ?? value,
        templates,
    }));
});

const divisionUsers = computed(() => {
    if (!form.division_id) {
        return props.users;
    }

    return props.users.filter((user) => user.division_id === Number(form.division_id));
});

const selectedDivision = computed(() => props.divisions.find((division) => String(division.id) === String(form.division_id)));

const participantQuery = ref('');
const filteredUsers = computed(() => {
    const query = participantQuery.value.trim().toLowerCase();

    if (!query) {
        return divisionUsers.value;
    }

    return divisionUsers.value.filter((user) => user.name.toLowerCase().includes(query) || user.email.toLowerCase().includes(query));
});

const selectedParticipants = computed(() =>
    props.users.filter((user) => form.participant_ids.includes(user.id)).map((user) => ({ id: user.id, name: user.name })),
);

function initials(name: string): string {
    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function selectAllParticipants() {
    form.participant_ids = divisionUsers.value.map((user) => user.id);
}

function clearParticipants() {
    form.participant_ids = [];
}

function submit() {
    form.post(route('meetings.store'));
}

watch(
    () => form.meeting_template_id,
    () => {
        const template = selectedTemplate.value;

        if (!template) {
            form.content = props.defaultContent;

            return;
        }

        form.content = template.content ?? props.defaultContent;

        if (template.meeting_type) {
            form.meeting_type = template.meeting_type;
        }
    },
);

watch(
    () => form.division_id,
    () => {
        form.participant_ids = form.division_id ? divisionUsers.value.map((user) => user.id) : [];
        participantQuery.value = '';
    },
);
</script>

<template>
    <Head title="Buat dokumen" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="mx-auto flex w-full max-w-[1440px] flex-col gap-6 px-4 py-6 md:px-8 md:py-8" @submit.prevent="submit">
            <PageHeader title="Buat dokumen" description="Mulai dari template notulen, proposal, laporan, brosur, atau struktur kosong.">
                <template #actions>
                    <div class="flex w-full items-center gap-2 sm:w-auto sm:justify-end">
                        <Button variant="outline" as-child class="flex-1 sm:flex-none">
                            <Link :href="route('meetings.index')">Batal</Link>
                        </Button>
                        <Button type="submit" :loading="form.processing" class="flex-1 sm:flex-none">Simpan draf</Button>
                    </div>
                </template>
            </PageHeader>

            <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                <div class="min-w-0 space-y-6">
                    <section class="rounded-lg border border-border bg-card p-5 md:p-6">
                        <div class="space-y-1.5">
                            <Label for="title">Judul dokumen</Label>
                            <Input
                                id="title"
                                v-model="form.title"
                                class="h-11 text-base"
                                placeholder="Contoh: Rapat koordinasi mingguan divisi IT"
                                :aria-invalid="Boolean(form.errors.title)"
                                aria-describedby="title-hint title-error"
                            />
                            <p id="title-hint" class="text-xs text-muted-foreground">Gunakan judul yang spesifik agar mudah ditemukan kembali.</p>
                            <p v-if="form.errors.title" id="title-error" class="text-xs font-medium text-destructive">{{ form.errors.title }}</p>
                        </div>

                        <div class="mt-5 grid gap-4 sm:grid-cols-2">
                            <div v-if="isMeetingDocument" class="space-y-1.5">
                                <Label for="meeting_type">Jenis rapat</Label>
                                <Select id="meeting_type" v-model="form.meeting_type">
                                    <option v-for="(label, value) in meetingTypeLabels" :key="value" :value="value">{{ label }}</option>
                                </Select>
                            </div>
                            <div v-else class="space-y-1.5">
                                <Label>Jenis dokumen</Label>
                                <div class="flex h-10 items-center rounded-md border border-border bg-muted/40 px-3 text-sm text-muted-foreground">
                                    {{ documentTypeLabels[selectedTemplate?.document_type ?? 'other'] }}
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="template">Template</Label>
                                <Select id="template" v-model="form.meeting_template_id">
                                    <option value="">Tanpa template</option>
                                    <optgroup v-for="group in groupedTemplates" :key="group.value" :label="group.label">
                                        <option v-for="template in group.templates" :key="template.id" :value="String(template.id)">
                                            {{ template.name }}
                                        </option>
                                    </optgroup>
                                </Select>
                            </div>
                        </div>

                        <div v-if="selectedTemplate" class="mt-5 flex gap-3 rounded-md border border-border bg-muted/30 p-4">
                            <span
                                class="flex size-10 shrink-0 items-center justify-center rounded-md bg-card text-muted-foreground ring-1 ring-border"
                            >
                                <FileText class="size-5" />
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="rounded-full px-2.5 py-1 text-[11px] font-semibold"
                                        :class="documentTypeClasses[selectedTemplate.document_type]"
                                    >
                                        {{ documentTypeLabels[selectedTemplate.document_type] ?? selectedTemplate.document_type }}
                                    </span>
                                    <p class="text-sm font-semibold">{{ selectedTemplate.name }}</p>
                                </div>
                                <p class="mt-1 text-sm leading-6 text-muted-foreground">
                                    {{ selectedTemplate.description ?? 'Template siap digunakan.' }}
                                </p>
                                <div v-if="selectedTemplate.sections?.length" class="mt-2 flex flex-wrap gap-1.5">
                                    <span
                                        v-for="section in selectedTemplate.sections"
                                        :key="section"
                                        class="rounded-full bg-card px-2.5 py-1 text-[11px] text-muted-foreground ring-1 ring-border"
                                    >
                                        {{ section }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="rounded-lg border border-border bg-card p-5 md:p-6">
                        <div class="space-y-1.5">
                            <Label for="agenda">Agenda atau ringkasan</Label>
                            <textarea
                                id="agenda"
                                v-model="form.agenda"
                                rows="4"
                                class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-sm leading-6 text-foreground shadow-sm transition-[border-color,box-shadow] duration-fast ease-ui placeholder:text-muted-foreground hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                placeholder="Tuliskan poin agenda yang akan dibahas"
                            />
                            <p class="text-xs text-muted-foreground">Agenda membantu peserta memahami konteks sebelum membaca isi dokumen.</p>
                        </div>
                    </section>

                    <section class="space-y-2">
                        <div class="flex flex-wrap items-end justify-between gap-2">
                            <Label>Isi dokumen</Label>
                            <p class="text-xs text-muted-foreground">
                                Ketik <span class="font-semibold text-foreground">@</span> untuk orang atau divisi,
                                <span class="font-semibold text-foreground">#</span> untuk topik.
                            </p>
                        </div>
                        <MinutesCanvas
                            v-if="isMeetingDocument"
                            v-model:content="form.content"
                            v-model:mode="form.editor_mode"
                            v-model:nomor="form.nomor_notulensi"
                            :title="form.title"
                            :agenda="form.agenda"
                            :scheduled-at="form.scheduled_at"
                            :participants="selectedParticipants"
                            :creator-name="props.creatorName"
                            :approver-name="props.approverName"
                            :users="props.users"
                            :divisions="props.divisions"
                            :topics="props.topics"
                        />
                        <MeetingEditor v-else v-model="form.content" :users="props.users" :divisions="props.divisions" :topics="props.topics" />
                    </section>
                </div>

                <aside class="min-w-0 space-y-6">
                    <section class="rounded-lg border border-border bg-card p-5">
                        <h2 class="text-sm font-semibold">Detail dokumen</h2>
                        <p class="mt-1 text-xs text-muted-foreground">Jadwal, lokasi, dan tingkat kerahasiaan.</p>

                        <div class="mt-4 space-y-4">
                            <div class="space-y-1.5">
                                <Label for="scheduled_at" class="flex items-center gap-2">
                                    <CalendarDays class="size-4 text-muted-foreground" />
                                    {{ isMeetingDocument ? 'Jadwal rapat' : 'Tanggal dokumen' }}
                                </Label>
                                <Input
                                    id="scheduled_at"
                                    v-model="form.scheduled_at"
                                    type="datetime-local"
                                    :aria-invalid="Boolean(form.errors.scheduled_at)"
                                    :aria-describedby="form.errors.scheduled_at ? 'scheduled-at-error' : undefined"
                                />
                                <p v-if="form.errors.scheduled_at" id="scheduled-at-error" role="alert" class="text-xs font-medium text-destructive">
                                    {{ form.errors.scheduled_at }}
                                </p>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="division_id">Divisi penyelenggara</Label>
                                <Select id="division_id" v-model="form.division_id">
                                    <option value="">Tanpa divisi</option>
                                    <option v-for="division in props.divisions" :key="division.id" :value="String(division.id)">
                                        {{ division.name }}
                                    </option>
                                </Select>
                            </div>

                            <template v-if="isMeetingDocument">
                                <div class="space-y-1.5">
                                    <Label for="location" class="flex items-center gap-2">
                                        <MapPin class="size-4 text-muted-foreground" />
                                        Lokasi
                                    </Label>
                                    <Input id="location" v-model="form.location" placeholder="Ruang rapat atau daring" />
                                </div>

                                <div class="space-y-1.5">
                                    <Label for="meeting_link" class="flex items-center gap-2">
                                        <Link2 class="size-4 text-muted-foreground" />
                                        Tautan rapat
                                    </Label>
                                    <Input
                                        id="meeting_link"
                                        v-model="form.meeting_link"
                                        placeholder="https://"
                                        :aria-invalid="Boolean(form.errors.meeting_link)"
                                        :aria-describedby="form.errors.meeting_link ? 'meeting-link-error' : undefined"
                                    />
                                    <p
                                        v-if="form.errors.meeting_link"
                                        id="meeting-link-error"
                                        role="alert"
                                        class="text-xs font-medium text-destructive"
                                    >
                                        {{ form.errors.meeting_link }}
                                    </p>
                                </div>
                            </template>

                            <div class="space-y-1.5">
                                <Label for="confidentiality" class="flex items-center gap-2">
                                    <ShieldCheck class="size-4 text-muted-foreground" />
                                    Kerahasiaan
                                </Label>
                                <Select id="confidentiality" v-model="form.confidentiality">
                                    <option v-for="(label, value) in confidentialityLabels" :key="value" :value="value">{{ label }}</option>
                                </Select>
                            </div>
                        </div>
                    </section>

                    <section class="rounded-lg border border-border bg-card p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 id="participants-heading" class="flex items-center gap-2 text-sm font-semibold">
                                    <Users class="size-4 text-muted-foreground" />
                                    Peserta
                                </h2>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{
                                        selectedDivision
                                            ? `Anggota ${selectedDivision.name} otomatis dipilih.`
                                            : 'Pilih divisi untuk memilih peserta secara otomatis.'
                                    }}
                                </p>
                            </div>
                            <span class="shrink-0 rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-muted-foreground"
                                >{{ participantCount }} dipilih</span
                            >
                        </div>

                        <div v-if="selectedParticipants.length" class="mt-4 flex items-center gap-3 rounded-md border border-border bg-muted/30 p-3">
                            <AvatarGroup :people="selectedParticipants" :max="6" />
                            <p class="text-xs text-muted-foreground">Peserta terpilih</p>
                        </div>

                        <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                            <div class="relative flex-1">
                                <label for="participant-search" class="sr-only">Cari peserta</label>
                                <Search
                                    class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <Input id="participant-search" v-model="participantQuery" placeholder="Cari nama atau email" class="pl-9" />
                            </div>
                            <div class="flex gap-2">
                                <Button type="button" size="sm" variant="outline" class="h-10" @click="selectAllParticipants">Pilih semua</Button>
                                <Button type="button" size="sm" variant="ghost" class="h-10" @click="clearParticipants">Kosongkan</Button>
                            </div>
                        </div>

                        <div
                            role="group"
                            aria-labelledby="participants-heading"
                            :aria-describedby="form.errors.participant_ids ? 'participant-ids-error' : undefined"
                            class="mt-3 max-h-72 space-y-1 overflow-y-auto pr-1"
                        >
                            <label
                                v-for="user in filteredUsers"
                                :key="user.id"
                                class="flex cursor-pointer items-center gap-3 rounded-md px-2 py-2 text-sm transition-colors duration-fast hover:bg-muted/60"
                            >
                                <input
                                    v-model="form.participant_ids"
                                    type="checkbox"
                                    :value="user.id"
                                    class="size-4 shrink-0 rounded border-input accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                />
                                <span
                                    class="flex size-8 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                >
                                    {{ initials(user.name) }}
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-medium text-foreground">{{ user.name }}</span>
                                    <span class="block truncate text-xs text-muted-foreground">{{ user.email }}</span>
                                </span>
                            </label>
                            <p v-if="filteredUsers.length === 0" class="px-2 py-6 text-center text-xs text-muted-foreground">
                                {{ participantQuery ? 'Tidak ada peserta yang cocok.' : 'Belum ada pengguna pada divisi ini.' }}
                            </p>
                        </div>
                        <p
                            v-if="form.errors.participant_ids"
                            id="participant-ids-error"
                            role="alert"
                            class="mt-2 text-xs font-medium text-destructive"
                        >
                            {{ form.errors.participant_ids }}
                        </p>
                    </section>
                </aside>
            </div>
        </form>
    </AppLayout>
</template>
````

<a id="file-53"></a>
### 53. `resources/js/pages/Meetings/Edit.vue`

> Catatan: Form dua kolom, validasi inline dengan aria-describedby, pencarian peserta, dan autosave pada Edit.

````vue
<script setup lang="ts">
import AvatarGroup from '@/components/AvatarGroup.vue';
import MeetingEditor from '@/components/MeetingEditor.vue';
import MinutesCanvas from '@/components/minutes/MinutesCanvas.vue';
import PageHeader from '@/components/PageHeader.vue';
import TagChip from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout.vue';
import { attendanceLabels, confidentialityLabels } from '@/lib/labels';
import { type BreadcrumbItem, type Division, type Meeting, type Participant, type SharedData, type Tag } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import type { JSONContent } from '@tiptap/core';
import { AlertCircle, CheckCircle2, CircleDashed, Loader2, Users, Wifi } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

interface EditableMeeting extends Meeting {
    participants: Participant[];
    tags: Tag[];
    division?: Division | null;
}

const props = defineProps<{
    meeting: EditableMeeting;
    users: { id: number; name: string }[];
    divisions: Division[];
    topics: { id: number; name: string }[];
    collab?: { url: string; document: string; token: string; user: string } | null;
    creatorName: string;
    approverName: string;
}>();

const page = usePage<SharedData>();
const user = computed(() => page.props.auth.user);
const collabUrl = props.collab?.url ?? null;

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dokumen', href: '/notulen' },
    { title: props.meeting.title, href: `/notulen/${props.meeting.id}` },
    { title: 'Sunting', href: `/notulen/${props.meeting.id}/sunting` },
];

interface EditForm {
    title: string;
    nomor_notulensi: string;
    editor_mode: 'docs' | 'sheet';
    agenda: string;
    confidentiality: string;
    content: JSONContent;
}

const form = useForm<EditForm>({
    title: props.meeting.title,
    nomor_notulensi: props.meeting.nomor_notulensi ?? '',
    editor_mode: (props.meeting.editor_mode ?? 'docs') as 'docs' | 'sheet',
    agenda: props.meeting.agenda ?? '',
    confidentiality: props.meeting.confidentiality,
    content: (props.meeting.content ?? { type: 'doc', content: [{ type: 'paragraph' }] }) as JSONContent,
});

const autosaveState = ref<'idle' | 'saving' | 'saved' | 'error'>('idle');
const lastSavedAt = ref<string | null>(null);
let autosaveTimer: ReturnType<typeof setTimeout> | null = null;
let autosaveReady = false;

const autosaveLabel = computed(() => {
    if (autosaveState.value === 'saving') {
        return 'Menyimpan…';
    }

    if (autosaveState.value === 'saved') {
        return `Tersimpan ${lastSavedAt.value ?? ''}`.trim();
    }

    if (autosaveState.value === 'error') {
        return 'Gagal menyimpan otomatis';
    }

    return 'Autosave aktif';
});

const autosaveTone = computed(() => {
    if (autosaveState.value === 'error') {
        return 'border-destructive/30 bg-destructive/10 text-destructive';
    }

    if (autosaveState.value === 'saved') {
        return 'border-success/30 bg-success/10 text-success';
    }

    return 'border-border bg-muted/40 text-muted-foreground';
});

const collabActive = computed(() => Boolean(props.collab));
const participants = computed(() =>
    props.meeting.participants.map((participant) => ({
        id: participant.id,
        name: participant.user?.name ?? participant.name ?? participant.email ?? 'Tanpa nama',
        attendance: participant.attendance,
        email: participant.user?.email ?? participant.email ?? null,
    })),
);

function initials(name: string): string {
    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function tagHref(tag: Tag): string | undefined {
    if (!tag.target_id) {
        return undefined;
    }

    if (tag.type === 'division') {
        return route('divisions.show-id', tag.target_id);
    }

    if (tag.type === 'person') {
        return route('people.show', tag.target_id);
    }

    return route('topics.show-id', tag.target_id);
}

onMounted(() => {
    window.setTimeout(() => {
        autosaveReady = true;
    }, 800);
});

watch(
    () => [form.title, form.nomor_notulensi, form.editor_mode, form.agenda, form.confidentiality, form.content],
    () => {
        if (!autosaveReady) {
            return;
        }

        if (autosaveTimer) {
            clearTimeout(autosaveTimer);
        }

        autosaveTimer = setTimeout(runAutosave, 1500);
    },
    { deep: true },
);

async function runAutosave() {
    if (form.processing || props.meeting.status !== 'draft') {
        return;
    }

    autosaveState.value = 'saving';

    try {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

        const response = await fetch(route('meetings.autosave', props.meeting.id), {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                title: form.title,
                nomor_notulensi: form.nomor_notulensi,
                editor_mode: form.editor_mode,
                agenda: form.agenda,
                confidentiality: form.confidentiality,
                content: form.content,
            }),
        });

        if (!response.ok) {
            throw new Error(await response.text());
        }

        const data = await response.json();
        lastSavedAt.value = new Date(data.saved_at).toLocaleTimeString('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
        });
        autosaveState.value = 'saved';
    } catch {
        autosaveState.value = 'error';
    }
}

onBeforeUnmount(() => {
    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }
});

function submit() {
    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }

    form.patch(route('meetings.update', props.meeting.id));
}
</script>

<template>
    <Head :title="`Sunting ${props.meeting.title}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="mx-auto flex w-full max-w-[1440px] flex-col gap-6 px-4 py-6 md:px-8 md:py-8" @submit.prevent="submit">
            <PageHeader
                :title="props.meeting.document_type === 'meeting' ? 'Sunting notulen' : 'Sunting dokumen'"
                description="Perubahan tercatat di audit log. Dokumen final hanya dapat diubah oleh admin."
            >
                <template #actions>
                    <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:justify-end">
                        <span
                            class="inline-flex basis-full items-center justify-center gap-2 rounded-full border px-2.5 py-1 text-xs font-medium transition-colors duration-fast sm:basis-auto sm:justify-start"
                            :class="autosaveTone"
                            role="status"
                            aria-live="polite"
                        >
                            <Loader2 v-if="autosaveState === 'saving'" class="size-3.5 animate-spin motion-reduce:animate-none" aria-hidden="true" />
                            <CheckCircle2 v-else-if="autosaveState === 'saved'" class="size-3.5" aria-hidden="true" />
                            <AlertCircle v-else-if="autosaveState === 'error'" class="size-3.5" aria-hidden="true" />
                            <CircleDashed v-else class="size-3.5" aria-hidden="true" />
                            {{ autosaveLabel }}
                        </span>
                        <Button variant="outline" as-child class="flex-1 sm:flex-none">
                            <Link :href="route('meetings.show', props.meeting.id)">Batal</Link>
                        </Button>
                        <Button type="submit" :loading="form.processing" class="flex-1 sm:flex-none">Simpan perubahan</Button>
                    </div>
                </template>
            </PageHeader>

            <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
                <div class="min-w-0 space-y-6">
                    <section class="rounded-lg border border-border bg-card p-5 md:p-6">
                        <div class="space-y-1.5">
                            <Label for="title">Judul</Label>
                            <Input
                                id="title"
                                v-model="form.title"
                                class="h-11 text-base font-semibold"
                                :aria-invalid="Boolean(form.errors.title)"
                                aria-describedby="edit-title-error"
                            />
                            <p v-if="form.errors.title" id="edit-title-error" class="text-xs font-medium text-destructive">{{ form.errors.title }}</p>
                        </div>

                        <div class="mt-4 space-y-1.5">
                            <Label for="agenda">Agenda</Label>
                            <textarea
                                id="agenda"
                                v-model="form.agenda"
                                rows="3"
                                class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-sm leading-6 text-foreground shadow-sm transition-[border-color,box-shadow] duration-fast ease-ui placeholder:text-muted-foreground hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                placeholder="Agenda rapat"
                            />
                        </div>
                    </section>

                    <section class="space-y-2">
                        <div class="flex flex-wrap items-end justify-between gap-2">
                            <Label>Isi dokumen</Label>
                            <p class="text-xs text-muted-foreground">Autosave berjalan setiap 1,5 detik saat dokumen berstatus draf.</p>
                        </div>
                        <MinutesCanvas
                            v-if="props.meeting.document_type === 'meeting'"
                            v-model:content="form.content"
                            v-model:mode="form.editor_mode"
                            v-model:nomor="form.nomor_notulensi"
                            :title="form.title"
                            :agenda="form.agenda"
                            :scheduled-at="props.meeting.scheduled_at"
                            :participants="participants"
                            :creator-name="props.creatorName"
                            :approver-name="props.approverName"
                            :users="props.users"
                            :divisions="props.divisions"
                            :topics="props.topics"
                            :collab-url="collabUrl"
                            :collab-document="props.collab?.document ?? `meeting-${props.meeting.id}`"
                            :collab-token="props.collab?.token ?? null"
                            :collab-user="props.collab?.user ?? user.name"
                        />
                        <MeetingEditor
                            v-else
                            v-model="form.content"
                            :users="props.users"
                            :divisions="props.divisions"
                            :topics="props.topics"
                            :collab-url="collabUrl"
                            :collab-document="props.collab?.document ?? `meeting-${props.meeting.id}`"
                            :collab-token="props.collab?.token ?? null"
                            :collab-user="props.collab?.user ?? user.name"
                        />
                    </section>
                </div>

                <aside class="min-w-0 space-y-6">
                    <section class="rounded-lg border border-border bg-card p-5">
                        <h2 class="text-sm font-semibold">Pengaturan</h2>
                        <div class="mt-4 space-y-1.5">
                            <Label for="confidentiality">Kerahasiaan</Label>
                            <Select id="confidentiality" v-model="form.confidentiality">
                                <option v-for="(label, value) in confidentialityLabels" :key="value" :value="value">{{ label }}</option>
                            </Select>
                        </div>
                    </section>

                    <section class="rounded-lg border border-border bg-card p-5">
                        <h2 class="flex items-center gap-2 text-sm font-semibold">
                            <Wifi class="size-4 text-muted-foreground" />
                            Kolaborasi
                        </h2>
                        <div class="mt-3 flex items-start gap-3">
                            <span
                                class="mt-1.5 size-2 shrink-0 rounded-full"
                                :class="collabActive ? 'bg-success' : 'bg-muted-foreground/50'"
                                aria-hidden="true"
                            ></span>
                            <div>
                                <p class="text-sm font-medium">{{ collabActive ? 'Kolaborasi aktif' : 'Mode tunggal' }}</p>
                                <p class="mt-1 text-xs leading-5 text-muted-foreground">
                                    {{
                                        collabActive
                                            ? 'Perubahan dari rekan tim muncul langsung di editor.'
                                            : 'Layanan kolaborasi tidak aktif. Perubahan hanya tersimpan dari perangkat ini.'
                                    }}
                                </p>
                            </div>
                        </div>
                    </section>

                    <section class="rounded-lg border border-border bg-card p-5">
                        <h2 class="text-sm font-semibold">Tag aktif</h2>
                        <p class="mt-1 text-xs text-muted-foreground">Tag disinkronkan otomatis dari mention di isi dokumen saat disimpan.</p>
                        <div v-if="props.meeting.tags.length" class="mt-3 flex flex-wrap gap-1.5">
                            <TagChip
                                v-for="tag in props.meeting.tags"
                                :key="tag.id"
                                :kind="tag.type"
                                :label="tag.target_name ?? 'Tanpa nama'"
                                :href="tagHref(tag)"
                            />
                        </div>
                        <p v-else class="mt-3 text-sm text-muted-foreground">Belum ada tag.</p>
                    </section>

                    <section class="rounded-lg border border-border bg-card p-5">
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="flex items-center gap-2 text-sm font-semibold">
                                <Users class="size-4 text-muted-foreground" />
                                Peserta
                            </h2>
                            <span class="text-xs text-muted-foreground">{{ participants.length }}</span>
                        </div>
                        <div v-if="participants.length" class="mt-3 space-y-3">
                            <AvatarGroup :people="participants" :max="6" />
                            <ul class="space-y-2">
                                <li v-for="participant in participants" :key="participant.id" class="flex items-center gap-2 text-sm">
                                    <span
                                        class="flex size-7 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                    >
                                        {{ initials(participant.name) }}
                                    </span>
                                    <span class="min-w-0 flex-1 truncate">{{ participant.name }}</span>
                                    <span class="shrink-0 text-xs text-muted-foreground">{{ attendanceLabels[participant.attendance] }}</span>
                                </li>
                            </ul>
                        </div>
                        <p v-else class="mt-3 text-sm text-muted-foreground">Belum ada peserta.</p>
                    </section>
                </aside>
            </div>
        </form>
    </AppLayout>
</template>
````

<a id="file-54"></a>
### 54. `resources/js/pages/Meetings/Show.vue`

> Catatan: Header metadata, panel resume AI, keputusan, action item dengan feedback, lampiran, dan riwayat versi.

````vue
<script setup lang="ts">
import ActionItemFeedbackDialog from '@/components/ActionItemFeedbackDialog.vue';
import AttendanceBadge from '@/components/AttendanceBadge.vue';
import AvatarGroup from '@/components/AvatarGroup.vue';
import MeetingEditor from '@/components/MeetingEditor.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TagChip from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import AppLayout from '@/layouts/AppLayout.vue';
import { confidentialityLabels, documentTypeClasses, documentTypeLabels, formatDate, formatDateTime, meetingTypeLabels } from '@/lib/labels';
import {
    type ActionItem,
    type BreadcrumbItem,
    type Decision,
    type Division,
    type Meeting,
    type Participant,
    type SharedData,
    type Tag,
} from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    CalendarClock,
    Check,
    CheckCircle2,
    Clock3,
    Copy,
    Download,
    ExternalLink,
    FileText,
    FileUp,
    History,
    Info,
    ListChecks,
    Loader2,
    Lock,
    MapPin,
    MessageSquare,
    MoreHorizontal,
    Paperclip,
    Pencil,
    Plus,
    Printer,
    ScanText,
    Share2,
    Tags,
    Trash2,
    Unlock,
    UserRound,
    Users,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';

interface Summary {
    id: number;
    content: {
        ringkasan?: string;
        poin?: string[];
        keputusan?: string[];
        action_items?: {
            title: string;
            description?: string | null;
            pic_name?: string | null;
            division_name?: string | null;
            due_date?: string | null;
        }[];
        saran_tag?: Record<string, string[]>;
    } & Record<string, unknown>;
    version: number;
    status: string;
    generation_status: string;
    error_message: string | null;
    model: string | null;
    approved_at: string | null;
}

type AiTier = 'auto' | 'expert';
type ConfirmTone = 'default' | 'danger';

const summaryModelLabels: Record<string, string> = {
    'ocg/deepseek-v4.1-flash': 'DeepSeek 4.1 Flash · Auto',
    'cx/gpt-6.1-sol': 'GPT-6.1 Sol · Expert',
};

interface Attachment {
    id: number;
    original_name: string;
    url: string | null;
    kind: string;
    mime_type: string | null;
}

interface Version {
    id: number;
    version: number;
    reason: string;
    created_at: string;
}

interface FullMeeting extends Meeting {
    participants: Participant[];
    tags: Tag[];
    decisions: Decision[];
    action_items: ActionItem[];
    summaries: Summary[];
    attachments: Attachment[];
    versions: Version[];
    approved_by?: { id: number; name: string } | null;
    template?: { id: number; name: string } | null;
    finalized_at: string | null;
}

const props = defineProps<{
    meeting: FullMeeting;
    can: { update: boolean; finalize: boolean; generateAi?: boolean; manage?: boolean; share?: boolean };
    users?: { id: number; name: string }[];
    divisions?: Division[];
}>();

const page = usePage<SharedData>();
const user = computed(() => page.props.auth.user);
const errors = computed(() => (page.props.errors ?? {}) as Record<string, string>);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dokumen', href: '/notulen' },
    { title: props.meeting.title, href: `/notulen/${props.meeting.id}` },
];

const aiConsent = ref(false);
const editingTaskId = ref<number | null>(null);
const feedbackTaskId = ref<number | null>(null);
const feedbackPendingStatus = ref<string | null>(null);
const shareOpen = ref(false);
const copiedSummaryId = ref<number | null>(null);
let copyTimer: ReturnType<typeof setTimeout> | null = null;

const shareForm = useForm({
    recipients: '',
    message: '',
    include_pdf: true,
    confirm_share: false,
});

const taskForm = reactive({
    title: '',
    description: '',
    pic_id: '',
    division_id: '',
    due_date: '',
    response_hours: '24',
    status: 'new',
});

const editTaskForm = reactive({
    title: '',
    description: '',
    pic_id: '',
    division_id: '',
    due_date: '',
    response_hours: '24',
    status: 'new',
});

const attachmentForm = reactive<{ file: File | null; url: string; name: string }>({
    file: null,
    url: '',
    name: '',
});
const attachmentInput = ref<HTMLInputElement | null>(null);

const confirmState = reactive<{
    open: boolean;
    title: string;
    description: string;
    label: string;
    tone: ConfirmTone;
    action: (() => void) | null;
}>({
    open: false,
    title: '',
    description: '',
    label: 'Lanjutkan',
    tone: 'default',
    action: null,
});

const canManage = computed(() => props.can.manage ?? props.can.update);
const selectedFeedbackTask = computed(() => props.meeting.action_items.find((task) => task.id === feedbackTaskId.value) ?? null);
const requiresShareConfirmation = computed(() => ['restricted', 'secret'].includes(props.meeting.confidentiality));
const taskUsers = computed(() => props.users ?? []);
const taskDivisions = computed(() => props.divisions ?? []);
const canGenerate = computed(() => Boolean(props.can.generateAi) && props.meeting.status !== 'locked');

const responseHourOptions = [
    { value: '1', label: '1 jam' },
    { value: '4', label: '4 jam' },
    { value: '24', label: '24 jam' },
    { value: '48', label: '48 jam' },
];

const summaryStatusLabels: Record<string, string> = {
    draft: 'Draf',
    approved: 'Disetujui',
    rejected: 'Ditolak',
};

const summaryGenerationLabels: Record<string, string> = {
    queued: 'Menunggu',
    processing: 'Diproses',
    completed: 'Selesai',
    failed: 'Gagal',
};

const aiSummaries = ref<Summary[]>([...props.meeting.summaries]);
const aiPollAttempts = ref(0);
let aiPollTimer: ReturnType<typeof setInterval> | null = null;

const hasPendingAiSummary = computed(() => aiSummaries.value.some((summary) => ['queued', 'processing'].includes(summary.generation_status)));
const doneTaskCount = computed(() => props.meeting.action_items.filter((task) => task.status === 'done').length);
const taskProgress = computed(() => {
    if (props.meeting.action_items.length === 0) {
        return 0;
    }

    return Math.round((doneTaskCount.value / props.meeting.action_items.length) * 100);
});
const participants = computed(() =>
    props.meeting.participants.map((participant) => ({
        id: participant.id,
        userId: participant.user?.id ?? null,
        name: participant.user?.name ?? participant.name ?? participant.email ?? 'Tanpa nama',
        attendance: participant.attendance,
    })),
);
const presentCount = computed(() => participants.value.filter((participant) => participant.attendance === 'present').length);

watch(
    () => props.meeting.summaries,
    (summaries) => {
        aiSummaries.value = summaries;
    },
);

async function fetchAiSummaries() {
    try {
        const response = await fetch(route('meetings.ai.status', props.meeting.id), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            return;
        }

        const payload = (await response.json()) as { summaries: Summary[] };
        aiSummaries.value = payload.summaries;
    } catch {
        return;
    }
}

function stopAiPolling() {
    if (aiPollTimer) {
        clearInterval(aiPollTimer);
        aiPollTimer = null;
    }
}

function startAiPolling() {
    if (aiPollTimer) {
        return;
    }

    aiPollAttempts.value = 0;

    aiPollTimer = setInterval(async () => {
        aiPollAttempts.value += 1;

        await fetchAiSummaries();

        if (!hasPendingAiSummary.value || aiPollAttempts.value >= 120) {
            stopAiPolling();
        }
    }, 2500);
}

watch(
    hasPendingAiSummary,
    (pending) => {
        if (pending) {
            startAiPolling();
        } else {
            stopAiPolling();
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    stopAiPolling();

    if (copyTimer) {
        clearTimeout(copyTimer);
    }
});

function initials(name?: string | null): string {
    if (!name) {
        return '-';
    }

    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function tagHref(tag: Tag): string | undefined {
    if (!tag.target_id) {
        return undefined;
    }

    if (tag.type === 'division') {
        return route('divisions.show-id', tag.target_id);
    }

    if (tag.type === 'person') {
        return route('people.show', tag.target_id);
    }

    return route('topics.show-id', tag.target_id);
}

const attachmentUrl = (attachment: Attachment) => route('attachments.download', attachment.id);

function askConfirm(options: { title: string; description: string; label: string; tone?: ConfirmTone }, action: () => void) {
    Object.assign(confirmState, {
        open: true,
        title: options.title,
        description: options.description,
        label: options.label,
        tone: options.tone ?? 'default',
        action,
    });
}

function runConfirm() {
    const action = confirmState.action;
    confirmState.open = false;
    confirmState.action = null;
    action?.();
}

function finalize() {
    const isMeeting = props.meeting.document_type === 'meeting';

    askConfirm(
        {
            title: isMeeting ? 'Finalkan notulen?' : 'Finalkan dokumen?',
            description: 'Setelah difinalkan, isi dokumen dikunci untuk perubahan. Pastikan keputusan dan action item sudah lengkap.',
            label: isMeeting ? 'Finalkan notulen' : 'Finalkan dokumen',
        },
        () => router.post(route('meetings.finalize', props.meeting.id), {}, { preserveScroll: true }),
    );
}

function lockMeeting() {
    router.post(route('meetings.lock', props.meeting.id), {}, { preserveScroll: true });
}

function unlockMeeting() {
    router.post(route('meetings.unlock', props.meeting.id), {}, { preserveScroll: true });
}

function generateAi(tier: AiTier = 'auto') {
    if (props.meeting.confidentiality === 'secret' && !aiConsent.value) {
        if (!window.confirm('Notulen ini rahasia. Setujui pemrosesan AI secara eksplisit?')) {
            return;
        }

        aiConsent.value = true;
    }

    router.post(route('meetings.ai.generate', props.meeting.id), { ai_consent: aiConsent.value, model_tier: tier }, { preserveScroll: true });
}

function summaryToText(summary: Summary): string {
    const lines: string[] = [];

    if (summary.content.ringkasan) {
        lines.push(summary.content.ringkasan);
    }

    if (summary.content.poin?.length) {
        lines.push('', 'Poin utama');

        for (const point of summary.content.poin) {
            lines.push(`- ${point}`);
        }
    }

    if (summary.content.keputusan?.length) {
        lines.push('', 'Keputusan');

        for (const decision of summary.content.keputusan) {
            lines.push(`- ${decision}`);
        }
    }

    if (summary.content.action_items?.length) {
        lines.push('', 'Action item');

        for (const item of summary.content.action_items) {
            const owner = item.pic_name ?? item.division_name;
            const due = item.due_date ? `, tenggat ${formatDate(item.due_date)}` : '';
            lines.push(`- ${item.title}${owner ? ` (${owner})` : ''}${due}`);
        }
    }

    return lines.join('\n');
}

async function copySummary(summary: Summary) {
    try {
        await navigator.clipboard.writeText(summaryToText(summary));
        copiedSummaryId.value = summary.id;

        if (copyTimer) {
            clearTimeout(copyTimer);
        }

        copyTimer = setTimeout(() => {
            copiedSummaryId.value = null;
        }, 2000);
    } catch {
        copiedSummaryId.value = null;
    }
}

function openShare() {
    shareForm.clearErrors();
    shareOpen.value = true;
}

function submitShare() {
    shareForm.post(route('meetings.share', props.meeting.id), {
        preserveScroll: true,
        onSuccess: () => {
            shareOpen.value = false;
            shareForm.reset();
        },
    });
}

function approveSummary(summary: Summary) {
    router.post(route('ai-summaries.approve', summary.id), {}, { preserveScroll: true });
}

function rejectSummary(summary: Summary) {
    router.post(route('ai-summaries.reject', summary.id), {}, { preserveScroll: true });
}

function applySummaryActions(summary: Summary) {
    router.post(route('ai-summaries.apply', summary.id), {}, { preserveScroll: true });
}

function updateTaskStatus(task: ActionItem, status: string) {
    if (task.status === 'new' && status === 'in_progress') {
        feedbackPendingStatus.value = 'in_progress';
        feedbackTaskId.value = task.id;
        return;
    }

    router.patch(route('action-items.status', task.id), { status }, { preserveScroll: true });
}

function canEditTask(task: ActionItem) {
    return canManage.value || task.pic?.id === user.value.id;
}

function openFeedback(task: ActionItem) {
    feedbackPendingStatus.value = null;
    feedbackTaskId.value = task.id;
}

function addTask() {
    router.post(
        route('action-items.store', props.meeting.id),
        { ...taskForm },
        {
            preserveScroll: true,
            onSuccess: () => {
                Object.assign(taskForm, {
                    title: '',
                    description: '',
                    pic_id: '',
                    division_id: '',
                    due_date: '',
                    response_hours: '24',
                    status: 'new',
                });
            },
        },
    );
}

function startEditTask(task: ActionItem) {
    editingTaskId.value = task.id;
    Object.assign(editTaskForm, {
        title: task.title,
        description: task.description ?? '',
        pic_id: task.pic?.id ? String(task.pic.id) : '',
        division_id: task.division?.id ? String(task.division.id) : '',
        due_date: task.due_date ? String(task.due_date).slice(0, 10) : '',
        response_hours: String(task.response_hours ?? 24),
        status: task.status,
    });
}

function saveEditTask(task: ActionItem) {
    router.patch(
        route('action-items.update', task.id),
        { ...editTaskForm },
        {
            preserveScroll: true,
            onSuccess: () => {
                editingTaskId.value = null;
            },
        },
    );
}

function deleteTask(task: ActionItem) {
    askConfirm(
        {
            title: 'Hapus action item?',
            description: `"${task.title}" akan dihapus dari dokumen ini. Tindakan ini tidak dapat dibatalkan.`,
            label: 'Hapus action item',
            tone: 'danger',
        },
        () => router.delete(route('action-items.destroy', task.id), { preserveScroll: true }),
    );
}

function onFileChange(event: Event) {
    const input = event.target as HTMLInputElement;
    attachmentForm.file = input.files?.[0] ?? null;
}

function clearAttachmentFile() {
    attachmentForm.file = null;

    if (attachmentInput.value) {
        attachmentInput.value.value = '';
    }
}

function uploadAttachment() {
    router.post(
        route('attachments.store', props.meeting.id),
        {
            file: attachmentForm.file,
            url: attachmentForm.url || null,
            name: attachmentForm.name || null,
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                clearAttachmentFile();
                attachmentForm.url = '';
                attachmentForm.name = '';
            },
        },
    );
}

function deleteAttachment(attachment: Attachment) {
    askConfirm(
        {
            title: 'Hapus lampiran?',
            description: `"${attachment.original_name}" akan dihapus dari dokumen ini. Tindakan ini tidak dapat dibatalkan.`,
            label: 'Hapus lampiran',
            tone: 'danger',
        },
        () => router.delete(route('attachments.destroy', attachment.id), { preserveScroll: true }),
    );
}

function restoreVersion(version: Version) {
    askConfirm(
        {
            title: `Pulihkan versi ${version.version}?`,
            description: 'Isi dokumen saat ini akan diganti dengan isi versi tersebut. Buat salinan bila perlu.',
            label: 'Pulihkan versi',
            tone: 'danger',
        },
        () => router.post(route('meetings.versions.restore', { meeting: props.meeting.id, version: version.id }), {}, { preserveScroll: true }),
    );
}
</script>

<template>
    <Head :title="props.meeting.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-[1440px] flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader :title="props.meeting.title">
                <template #actions>
                    <Button v-if="props.can.share" variant="outline" @click="openShare">
                        <Share2 class="size-4" />
                        Bagikan
                    </Button>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button variant="outline">
                                <Download class="size-4" />
                                Ekspor
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-52">
                            <DropdownMenuItem as-child>
                                <a
                                    :href="route('meetings.export.pdf', { meeting: props.meeting.id, inline: 1 })"
                                    target="_blank"
                                    rel="noopener"
                                    class="flex w-full items-center gap-2"
                                >
                                    <Printer class="size-4" />
                                    Cetak
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child>
                                <a :href="route('meetings.export.pdf', props.meeting.id)" class="flex w-full items-center gap-2">
                                    <Download class="size-4" />
                                    PDF
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child>
                                <a :href="route('meetings.export.word', props.meeting.id)" class="flex w-full items-center gap-2">
                                    <Download class="size-4" />
                                    Word (.docx)
                                </a>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <Button v-if="props.can.update" as-child variant="outline">
                        <Link :href="route('meetings.edit', props.meeting.id)">
                            <Pencil class="size-4" />
                            Sunting
                        </Link>
                    </Button>
                    <Button v-if="props.can.finalize && props.meeting.status === 'draft'" @click="finalize">
                        <CheckCircle2 class="size-4" />
                        {{ props.meeting.document_type === 'meeting' ? 'Finalkan notulen' : 'Finalkan dokumen' }}
                    </Button>
                    <DropdownMenu v-if="user.role === 'admin' && ['final', 'locked'].includes(props.meeting.status)">
                        <DropdownMenuTrigger as-child>
                            <Button variant="ghost" size="icon" aria-label="Aksi dokumen lainnya">
                                <MoreHorizontal class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-48">
                            <DropdownMenuItem v-if="props.meeting.status === 'final'" @click="lockMeeting">
                                <Lock class="size-4" />
                                Kunci dokumen
                            </DropdownMenuItem>
                            <DropdownMenuItem v-else @click="unlockMeeting">
                                <Unlock class="size-4" />
                                Buka kunci
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </template>
            </PageHeader>

            <div v-if="errors.meeting" class="rounded-lg border border-destructive/30 bg-destructive/10 p-3.5 text-sm text-destructive">
                {{ errors.meeting }}
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold" :class="documentTypeClasses[props.meeting.document_type]">
                    {{ documentTypeLabels[props.meeting.document_type] ?? props.meeting.document_type }}
                </span>
                <StatusBadge kind="meeting" :value="props.meeting.status" />
                <StatusBadge kind="confidentiality" :value="props.meeting.confidentiality" />
                <span class="rounded-full bg-muted px-2.5 py-1 text-[11px] font-semibold text-muted-foreground">
                    {{ meetingTypeLabels[props.meeting.meeting_type] }}
                </span>
                <span v-if="props.meeting.nomor_notulensi" class="text-xs text-muted-foreground">
                    Nomor: <span class="font-medium text-foreground">{{ props.meeting.nomor_notulensi }}</span>
                </span>
                <span v-if="props.meeting.approved_by" class="flex items-center gap-1.5 text-xs text-muted-foreground">
                    <CheckCircle2 class="size-3.5 text-success" />
                    Difinalkan oleh {{ props.meeting.approved_by.name }} · {{ formatDateTime(props.meeting.finalized_at) }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground">
                <span class="inline-flex items-center gap-1.5">
                    <CalendarClock class="size-4" aria-hidden="true" />
                    {{ formatDateTime(props.meeting.scheduled_at) }}
                </span>
                <span v-if="props.meeting.division" class="inline-flex items-center gap-1.5">
                    <Users class="size-4" aria-hidden="true" />
                    {{ props.meeting.division.name }}
                </span>
                <span v-if="props.meeting.location" class="inline-flex items-center gap-1.5">
                    <MapPin class="size-4" aria-hidden="true" />
                    {{ props.meeting.location }}
                </span>
                <span class="inline-flex items-center gap-2">
                    <AvatarGroup :people="participants" :max="5" size="xs" />
                    <span>{{ participants.length }} peserta</span>
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <UserRound class="size-4" aria-hidden="true" />
                    {{ props.meeting.document_type === 'meeting' ? 'Notulis' : 'Pembuat' }} {{ props.meeting.creator?.name ?? '-' }}
                </span>
            </div>

            <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
                <div class="min-w-0 space-y-6">
                    <section class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h2 class="flex items-center gap-2 text-base font-semibold">
                                <FileText class="size-4 text-muted-foreground" />
                                Isi dokumen
                            </h2>
                            <span class="text-xs text-muted-foreground">Mode baca</span>
                        </div>
                        <MeetingEditor :model-value="props.meeting.content" :editable="false" />
                    </section>

                    <section class="overflow-hidden rounded-lg border border-ai/25 bg-ai-surface/60 shadow-card" aria-labelledby="ai-summary-heading">
                        <div class="flex flex-col gap-4 border-b border-ai/15 p-5 md:flex-row md:items-start md:justify-between md:p-6">
                            <div class="flex gap-3">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-md bg-ai/10 text-ai">
                                    <ScanText class="size-5" aria-hidden="true" />
                                </span>
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h2 id="ai-summary-heading" class="text-base font-semibold">Resume AI</h2>
                                        <span class="rounded-full bg-card/80 px-2.5 py-0.5 text-[11px] font-medium text-ai ring-1 ring-ai/20"
                                            >Dibuat oleh AI</span
                                        >
                                    </div>
                                    <p class="mt-1 text-sm leading-6 text-muted-foreground">
                                        Ringkasan otomatis dari isi notulen. Periksa kembali sebelum dipakai.
                                    </p>
                                </div>
                            </div>
                            <div class="flex shrink-0 flex-wrap items-center gap-2">
                                <Button v-if="hasPendingAiSummary" variant="outline" size="sm" disabled>
                                    <Loader2 class="size-4 animate-spin motion-reduce:animate-none" />
                                    Memproses
                                </Button>
                                <DropdownMenu v-else-if="canGenerate">
                                    <DropdownMenuTrigger as-child>
                                        <Button variant="outline" size="sm">
                                            <ScanText class="size-4" />
                                            {{ aiSummaries.length ? 'Buat ulang' : 'Buat resume' }}
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" class="w-64">
                                        <DropdownMenuItem class="flex-col items-start gap-0.5" @click="generateAi('auto')">
                                            <span class="font-medium">Auto · DeepSeek 4.1 Flash</span>
                                            <span class="text-xs text-muted-foreground">Cepat dan hemat untuk resume harian</span>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem class="flex-col items-start gap-0.5" @click="generateAi('expert')">
                                            <span class="font-medium">Expert · GPT-6.1 Sol</span>
                                            <span class="text-xs text-muted-foreground">Analisis lebih mendalam untuk rapat penting</span>
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>

                        <div class="space-y-4 p-5 md:p-6">
                            <div v-if="aiSummaries.length === 0" class="rounded-lg border border-dashed border-ai/25 bg-card/60 p-5">
                                <p class="text-sm font-medium">Belum ada resume</p>
                                <p class="mt-1 text-sm leading-6 text-muted-foreground">
                                    {{
                                        canGenerate
                                            ? 'Buat resume untuk merangkum poin penting, keputusan, dan action item.'
                                            : 'Resume belum tersedia untuk dokumen ini.'
                                    }}
                                </p>
                            </div>

                            <article v-for="summary in aiSummaries" :key="summary.id" class="rounded-lg border border-ai/15 bg-card/85 p-4">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                                    <span class="font-medium text-ai">Versi {{ summary.version }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ summaryStatusLabels[summary.status] ?? summary.status }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ summaryGenerationLabels[summary.generation_status] ?? summary.generation_status }}</span>
                                    <span v-if="summary.model" aria-hidden="true">·</span>
                                    <span v-if="summary.model">{{ summaryModelLabels[summary.model] ?? summary.model }}</span>
                                </div>

                                <div v-if="['queued', 'processing'].includes(summary.generation_status)" class="mt-3 space-y-2" aria-live="polite">
                                    <p class="flex items-center gap-2 text-xs text-muted-foreground">
                                        <Loader2 class="size-3.5 animate-spin motion-reduce:animate-none" />
                                        Sedang membuat resume
                                    </p>
                                    <Skeleton class="h-3 w-full" />
                                    <Skeleton class="h-3 w-5/6" />
                                    <Skeleton class="h-3 w-2/3" />
                                </div>

                                <p
                                    v-if="summary.generation_status === 'failed'"
                                    class="mt-3 rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
                                >
                                    Gagal membuat resume: {{ summary.error_message ?? 'Layanan AI tidak tersedia.' }}
                                </p>

                                <p v-if="summary.content.ringkasan" class="mt-3 text-sm leading-7 text-foreground">{{ summary.content.ringkasan }}</p>

                                <div v-if="summary.content.poin?.length" class="mt-4">
                                    <p class="text-xs font-semibold text-foreground">Poin utama</p>
                                    <ul class="mt-2 space-y-1.5">
                                        <li v-for="(point, index) in summary.content.poin" :key="index" class="flex gap-2 text-sm leading-6">
                                            <span class="mt-2 size-1.5 shrink-0 rounded-full bg-ai" aria-hidden="true"></span>
                                            <span>{{ point }}</span>
                                        </li>
                                    </ul>
                                </div>

                                <div v-if="summary.content.keputusan?.length" class="mt-4">
                                    <p class="text-xs font-semibold text-foreground">Keputusan</p>
                                    <ul class="mt-2 space-y-1.5">
                                        <li v-for="(decision, index) in summary.content.keputusan" :key="index" class="flex gap-2 text-sm leading-6">
                                            <span class="mt-2 size-1.5 shrink-0 rounded-full bg-ai" aria-hidden="true"></span>
                                            <span>{{ decision }}</span>
                                        </li>
                                    </ul>
                                </div>

                                <div v-if="summary.content.action_items?.length" class="mt-4">
                                    <p class="text-xs font-semibold text-foreground">Usulan action item</p>
                                    <ul class="mt-2 space-y-1.5">
                                        <li v-for="(item, index) in summary.content.action_items" :key="index" class="flex gap-2 text-sm leading-6">
                                            <span class="mt-2 size-1.5 shrink-0 rounded-full bg-ai" aria-hidden="true"></span>
                                            <span>{{ item.title }}</span>
                                        </li>
                                    </ul>
                                </div>

                                <div
                                    v-if="summary.status === 'draft' && summary.generation_status === 'completed' && canManage"
                                    class="mt-4 flex flex-wrap gap-2"
                                >
                                    <Button size="sm" @click="approveSummary(summary)">Setujui</Button>
                                    <Button size="sm" variant="outline" @click="rejectSummary(summary)">Tolak</Button>
                                    <Button
                                        v-if="summary.content.action_items?.length"
                                        size="sm"
                                        variant="outline"
                                        @click="applySummaryActions(summary)"
                                    >
                                        Terapkan action item
                                    </Button>
                                </div>

                                <div v-if="summary.generation_status === 'completed' && summary.content.ringkasan" class="mt-4 flex justify-end">
                                    <Button size="sm" variant="ghost" @click="copySummary(summary)">
                                        <Check v-if="copiedSummaryId === summary.id" class="size-4" />
                                        <Copy v-else class="size-4" />
                                        {{ copiedSummaryId === summary.id ? 'Tersalin' : 'Salin resume' }}
                                    </Button>
                                </div>
                            </article>
                        </div>
                    </section>

                    <Card>
                        <CardHeader class="flex-row items-start justify-between gap-3">
                            <div>
                                <CardTitle class="text-base">Keputusan</CardTitle>
                                <p class="text-sm text-muted-foreground">Hasil yang disepakati dalam dokumen ini.</p>
                            </div>
                            <span class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-muted-foreground">{{
                                props.meeting.decisions.length
                            }}</span>
                        </CardHeader>
                        <CardContent>
                            <p v-if="props.meeting.decisions.length === 0" class="text-sm text-muted-foreground">Belum ada keputusan tercatat.</p>
                            <ol v-else class="relative space-y-4 border-l border-border pl-5">
                                <li v-for="decision in props.meeting.decisions" :key="decision.id" class="relative">
                                    <span
                                        class="absolute -left-[27px] top-1.5 size-3 rounded-full border-2 border-card bg-primary"
                                        aria-hidden="true"
                                    ></span>
                                    <p class="text-sm leading-6">{{ decision.content }}</p>
                                    <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                        <span v-if="decision.topic" class="text-topic">#{{ decision.topic.name }}</span>
                                        <span v-if="decision.decided_at">{{ formatDate(decision.decided_at) }}</span>
                                    </div>
                                </li>
                            </ol>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader class="gap-3">
                            <div class="flex flex-row items-start justify-between gap-3">
                                <div>
                                    <CardTitle class="text-base">Action item</CardTitle>
                                    <p class="text-sm text-muted-foreground">PIC dan tenggat wajib sebelum finalisasi.</p>
                                </div>
                                <span class="shrink-0 rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-muted-foreground">
                                    {{ doneTaskCount }}/{{ props.meeting.action_items.length }}
                                </span>
                            </div>
                            <div v-if="props.meeting.action_items.length" class="flex items-center gap-3">
                                <div
                                    class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"
                                    role="progressbar"
                                    :aria-valuenow="taskProgress"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    aria-label="Progres action item"
                                >
                                    <div
                                        class="h-full origin-left rounded-full bg-success transition-transform duration-popover ease-ui motion-reduce:transition-none"
                                        :style="{ transform: `scaleX(${taskProgress / 100})` }"
                                    ></div>
                                </div>
                                <span class="text-xs text-muted-foreground">{{ taskProgress }}%</span>
                            </div>
                        </CardHeader>
                        <CardContent class="space-y-4">
                            <form
                                v-if="canManage && props.meeting.status === 'draft'"
                                class="grid gap-3 rounded-lg border border-border bg-muted/20 p-4 sm:grid-cols-2 xl:grid-cols-4"
                                @submit.prevent="addTask"
                            >
                                <div class="xl:col-span-2">
                                    <label for="task-title" class="sr-only">Judul tugas</label>
                                    <Input id="task-title" v-model="taskForm.title" required placeholder="Tugas baru" />
                                </div>
                                <div class="xl:col-span-2">
                                    <label for="task-description" class="sr-only">Deskripsi tugas</label>
                                    <Input id="task-description" v-model="taskForm.description" placeholder="Deskripsi singkat (opsional)" />
                                </div>
                                <div>
                                    <label for="task-pic" class="sr-only">PIC</label>
                                    <Select id="task-pic" v-model="taskForm.pic_id">
                                        <option value="">PIC</option>
                                        <option v-for="person in taskUsers" :key="person.id" :value="String(person.id)">{{ person.name }}</option>
                                    </Select>
                                </div>
                                <div>
                                    <label for="task-division" class="sr-only">Divisi</label>
                                    <Select id="task-division" v-model="taskForm.division_id">
                                        <option value="">Divisi</option>
                                        <option v-for="division in taskDivisions" :key="division.id" :value="String(division.id)">
                                            {{ division.name }}
                                        </option>
                                    </Select>
                                </div>
                                <div>
                                    <label for="task-due-date" class="sr-only">Tenggat</label>
                                    <Input id="task-due-date" v-model="taskForm.due_date" type="date" aria-label="Tenggat" />
                                </div>
                                <div>
                                    <label for="task-response-hours" class="sr-only">Batas respons</label>
                                    <Select id="task-response-hours" v-model="taskForm.response_hours" aria-label="Batas respons">
                                        <option v-for="option in responseHourOptions" :key="option.value" :value="option.value">
                                            Batas respons {{ option.label }}
                                        </option>
                                    </Select>
                                </div>
                                <Button type="submit">
                                    <Plus class="size-4" />
                                    Tambah
                                </Button>
                            </form>

                            <div
                                v-if="props.meeting.action_items.length === 0"
                                class="rounded-lg border border-dashed border-border px-4 py-8 text-center"
                            >
                                <ListChecks class="mx-auto size-6 text-muted-foreground" aria-hidden="true" />
                                <p class="mt-2 text-sm font-medium">Belum ada action item</p>
                                <p class="mt-1 text-xs text-muted-foreground">Tambahkan tugas, PIC, dan tenggat agar tindak lanjut tidak terlewat.</p>
                            </div>

                            <div v-else class="space-y-2">
                                <div v-for="task in props.meeting.action_items" :key="task.id" class="rounded-lg border border-border bg-card p-3.5">
                                    <div v-if="editingTaskId === task.id" class="space-y-3">
                                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                            <div class="xl:col-span-2">
                                                <label for="edit-task-title" class="sr-only">Judul tugas</label>
                                                <Input id="edit-task-title" v-model="editTaskForm.title" />
                                            </div>
                                            <div>
                                                <label for="edit-task-pic" class="sr-only">PIC</label>
                                                <Select id="edit-task-pic" v-model="editTaskForm.pic_id">
                                                    <option value="">PIC</option>
                                                    <option v-for="person in taskUsers" :key="person.id" :value="String(person.id)">
                                                        {{ person.name }}
                                                    </option>
                                                </Select>
                                            </div>
                                            <div>
                                                <label for="edit-task-division" class="sr-only">Divisi</label>
                                                <Select id="edit-task-division" v-model="editTaskForm.division_id">
                                                    <option value="">Divisi</option>
                                                    <option v-for="division in taskDivisions" :key="division.id" :value="String(division.id)">
                                                        {{ division.name }}
                                                    </option>
                                                </Select>
                                            </div>
                                            <div>
                                                <label for="edit-task-due-date" class="sr-only">Tenggat</label>
                                                <Input id="edit-task-due-date" v-model="editTaskForm.due_date" type="date" />
                                            </div>
                                            <div>
                                                <label for="edit-task-response-hours" class="sr-only">Batas respons</label>
                                                <Select
                                                    id="edit-task-response-hours"
                                                    v-model="editTaskForm.response_hours"
                                                    aria-label="Batas respons"
                                                >
                                                    <option v-for="option in responseHourOptions" :key="option.value" :value="option.value">
                                                        Batas respons {{ option.label }}
                                                    </option>
                                                </Select>
                                            </div>
                                            <div>
                                                <label for="edit-task-status" class="sr-only">Status</label>
                                                <Select id="edit-task-status" v-model="editTaskForm.status">
                                                    <option value="new">Baru</option>
                                                    <option value="in_progress">Berjalan</option>
                                                    <option value="done">Selesai</option>
                                                    <option value="cancelled">Dibatalkan</option>
                                                </Select>
                                            </div>
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <Button size="sm" @click="saveEditTask(task)">Simpan</Button>
                                            <Button size="sm" variant="ghost" @click="editingTaskId = null">
                                                <X class="size-4" />
                                                Batal
                                            </Button>
                                        </div>
                                    </div>

                                    <div v-else class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                        <div class="flex min-w-0 gap-3">
                                            <span class="flex size-9 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                                                <ListChecks class="size-4" aria-hidden="true" />
                                            </span>
                                            <div class="min-w-0">
                                                <p class="text-sm font-semibold leading-6">{{ task.title }}</p>
                                                <p v-if="task.description" class="mt-0.5 text-xs leading-5 text-muted-foreground">
                                                    {{ task.description }}
                                                </p>
                                                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                                    <span class="inline-flex items-center gap-1.5">
                                                        <span
                                                            class="flex size-5 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                                        >
                                                            {{ initials(task.pic?.name ?? task.pic_name ?? task.division?.name) }}
                                                        </span>
                                                        {{ task.pic?.name ?? task.pic_name ?? task.division?.name ?? 'Belum ada PIC' }}
                                                    </span>
                                                    <span v-if="task.division?.name && (task.pic?.name || task.pic_name)">{{
                                                        task.division.name
                                                    }}</span>
                                                    <span
                                                        class="inline-flex items-center gap-1"
                                                        :class="task.is_overdue ? 'font-medium text-destructive' : ''"
                                                    >
                                                        <AlertCircle v-if="task.is_overdue" class="size-3.5" aria-hidden="true" />
                                                        {{ task.is_overdue ? 'Lewat tenggat' : 'Tenggat' }} {{ formatDate(task.due_date) }}
                                                    </span>
                                                    <span
                                                        class="inline-flex items-center gap-1"
                                                        :class="task.is_response_overdue ? 'font-medium text-destructive' : ''"
                                                    >
                                                        <Clock3 class="size-3.5" aria-hidden="true" />
                                                        <template v-if="task.response_due_at">
                                                            {{ task.is_response_overdue ? 'Lewat batas respons' : 'Batas respons' }}
                                                            {{ formatDateTime(task.response_due_at) }}
                                                        </template>
                                                        <template v-else> Batas respons {{ task.response_hours ?? 24 }} jam </template>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                                            <Button size="sm" variant="outline" class="h-8" @click="openFeedback(task)">
                                                <MessageSquare class="size-3.5" aria-hidden="true" />
                                                {{ task.feedback?.length ?? 0 }} respons
                                            </Button>
                                            <template v-if="canEditTask(task)">
                                                <label :for="`task-status-${task.id}`" class="sr-only">Status {{ task.title }}</label>
                                                <Select
                                                    :id="`task-status-${task.id}`"
                                                    :model-value="task.status"
                                                    class="h-8 w-32 text-xs"
                                                    @update:model-value="updateTaskStatus(task, String($event))"
                                                >
                                                    <option value="new">Baru</option>
                                                    <option value="in_progress">Berjalan</option>
                                                    <option value="done">Selesai</option>
                                                    <option value="cancelled">Dibatalkan</option>
                                                </Select>
                                            </template>
                                            <StatusBadge v-else kind="action" :value="task.status" />

                                            <div v-if="canManage" class="flex items-center">
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    class="size-8"
                                                    :aria-label="`Sunting ${task.title}`"
                                                    @click="startEditTask(task)"
                                                >
                                                    <Pencil class="size-4" />
                                                </Button>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    class="size-8"
                                                    :aria-label="`Hapus ${task.title}`"
                                                    @click="deleteTask(task)"
                                                >
                                                    <Trash2 class="size-4" />
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="text-base">Lampiran</CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-4">
                            <form
                                v-if="canManage"
                                class="space-y-3 rounded-lg border border-dashed border-border bg-muted/20 p-4"
                                @submit.prevent="uploadAttachment"
                            >
                                <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
                                    <div class="space-y-1.5">
                                        <span class="text-sm font-medium">Berkas</span>
                                        <div
                                            class="flex min-h-10 flex-wrap items-center gap-2 rounded-md border border-dashed border-border bg-card px-3 py-1.5"
                                        >
                                            <input
                                                ref="attachmentInput"
                                                id="attachment-file"
                                                type="file"
                                                class="peer sr-only"
                                                @change="onFileChange"
                                            />
                                            <label
                                                for="attachment-file"
                                                class="inline-flex cursor-pointer items-center gap-2 rounded-sm text-sm font-medium text-primary outline-none peer-focus-visible:ring-2 peer-focus-visible:ring-ring peer-focus-visible:ring-offset-2"
                                            >
                                                <Paperclip class="size-4" aria-hidden="true" />
                                                Pilih berkas
                                            </label>
                                            <span class="min-w-0 flex-1 truncate text-xs text-muted-foreground">
                                                {{ attachmentForm.file?.name ?? 'Belum ada berkas dipilih' }}
                                            </span>
                                            <button
                                                v-if="attachmentForm.file"
                                                type="button"
                                                class="rounded-sm p-1 text-muted-foreground transition-colors duration-fast hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                aria-label="Batalkan berkas"
                                                @click="clearAttachmentFile"
                                            >
                                                <X class="size-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                    <Button type="submit">
                                        <FileUp class="size-4" />
                                        Unggah
                                    </Button>
                                </div>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <div>
                                        <label for="attachment-url" class="sr-only">Tautan lampiran</label>
                                        <Input id="attachment-url" v-model="attachmentForm.url" type="url" placeholder="https://" />
                                    </div>
                                    <div>
                                        <label for="attachment-name" class="sr-only">Nama lampiran</label>
                                        <Input id="attachment-name" v-model="attachmentForm.name" placeholder="Nama lampiran (opsional)" />
                                    </div>
                                </div>
                            </form>

                            <p v-if="props.meeting.attachments.length === 0" class="text-sm text-muted-foreground">Belum ada lampiran.</p>
                            <div v-else class="space-y-2">
                                <div
                                    v-for="attachment in props.meeting.attachments"
                                    :key="attachment.id"
                                    class="flex items-center justify-between gap-3 rounded-md border border-border p-2.5"
                                >
                                    <a
                                        :href="attachmentUrl(attachment)"
                                        target="_blank"
                                        rel="noopener"
                                        class="flex min-w-0 items-center gap-2.5 text-sm hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    >
                                        <span class="flex size-8 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                                            <Paperclip class="size-4" aria-hidden="true" />
                                        </span>
                                        <span class="truncate">{{ attachment.original_name }}</span>
                                    </a>
                                    <div class="flex shrink-0 items-center gap-1.5">
                                        <span class="rounded-full bg-muted px-2 py-1 text-[11px] font-medium text-muted-foreground">{{
                                            attachment.kind
                                        }}</span>
                                        <Button
                                            v-if="canManage"
                                            size="icon"
                                            variant="ghost"
                                            class="size-8"
                                            :aria-label="`Hapus ${attachment.original_name}`"
                                            @click="deleteAttachment(attachment)"
                                        >
                                            <Trash2 class="size-4" />
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <aside class="min-w-0 space-y-4">
                    <Card>
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-sm">
                                <Info class="size-4 text-muted-foreground" />
                                Informasi
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl class="space-y-3 text-sm">
                                <div class="flex gap-3">
                                    <CalendarClock class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <div class="min-w-0">
                                        <dt class="text-xs text-muted-foreground">
                                            {{ props.meeting.document_type === 'meeting' ? 'Jadwal rapat' : 'Tanggal dokumen' }}
                                        </dt>
                                        <dd class="mt-0.5">{{ formatDateTime(props.meeting.scheduled_at) }}</dd>
                                    </div>
                                </div>
                                <div v-if="props.meeting.location" class="flex gap-3">
                                    <MapPin class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <div class="min-w-0">
                                        <dt class="text-xs text-muted-foreground">Lokasi</dt>
                                        <dd class="mt-0.5">{{ props.meeting.location }}</dd>
                                    </div>
                                </div>
                                <div v-if="props.meeting.meeting_link" class="flex gap-3">
                                    <ExternalLink class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <div class="min-w-0">
                                        <dt class="text-xs text-muted-foreground">Tautan rapat</dt>
                                        <dd class="mt-0.5">
                                            <a
                                                :href="props.meeting.meeting_link"
                                                target="_blank"
                                                rel="noopener"
                                                class="break-all text-primary underline underline-offset-2"
                                            >
                                                Buka tautan
                                            </a>
                                        </dd>
                                    </div>
                                </div>
                                <div class="flex gap-3">
                                    <UserRound class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <div class="min-w-0">
                                        <dt class="text-xs text-muted-foreground">
                                            {{ props.meeting.document_type === 'meeting' ? 'Notulis' : 'Pembuat' }}
                                        </dt>
                                        <dd class="mt-0.5">{{ props.meeting.creator?.name ?? '-' }}</dd>
                                    </div>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">Divisi</dt>
                                    <dd class="mt-0.5">{{ props.meeting.division?.name ?? 'Tanpa divisi' }}</dd>
                                </div>
                                <div v-if="props.meeting.template">
                                    <dt class="text-xs text-muted-foreground">Template</dt>
                                    <dd class="mt-0.5">{{ props.meeting.template.name }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">Kerahasiaan</dt>
                                    <dd class="mt-0.5">{{ confidentialityLabels[props.meeting.confidentiality] }}</dd>
                                </div>
                            </dl>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader class="flex-row items-center justify-between pb-3">
                            <CardTitle class="flex items-center gap-2 text-sm">
                                <Users class="size-4 text-muted-foreground" />
                                Peserta
                            </CardTitle>
                            <span class="text-xs text-muted-foreground">{{ presentCount }}/{{ participants.length }} hadir</span>
                        </CardHeader>
                        <CardContent>
                            <div v-if="participants.length" class="space-y-3">
                                <AvatarGroup :people="participants" :max="6" />
                                <ul class="space-y-2">
                                    <li v-for="participant in participants" :key="participant.id" class="flex items-center gap-2 text-sm">
                                        <span
                                            class="flex size-7 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                        >
                                            {{ initials(participant.name) }}
                                        </span>
                                        <Link
                                            v-if="participant.userId"
                                            :href="route('people.show', participant.userId)"
                                            class="min-w-0 flex-1 truncate hover:text-primary hover:underline"
                                        >
                                            {{ participant.name }}
                                        </Link>
                                        <span v-else class="min-w-0 flex-1 truncate">{{ participant.name }}</span>
                                        <AttendanceBadge :value="participant.attendance" />
                                    </li>
                                </ul>
                            </div>
                            <p v-else class="text-sm text-muted-foreground">Belum ada peserta.</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-sm">
                                <Tags class="size-4 text-muted-foreground" />
                                Tag & topik
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div v-if="props.meeting.tags.length" class="flex flex-wrap gap-1.5">
                                <TagChip
                                    v-for="tag in props.meeting.tags"
                                    :key="tag.id"
                                    :kind="tag.type"
                                    :label="tag.target_name ?? 'Tanpa nama'"
                                    :href="tagHref(tag)"
                                />
                            </div>
                            <p v-else class="text-sm text-muted-foreground">Belum ada tag.</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-sm">
                                <History class="size-4 text-muted-foreground" />
                                Riwayat versi
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p v-if="props.meeting.versions.length === 0" class="text-sm text-muted-foreground">Belum ada snapshot versi.</p>
                            <div v-else class="space-y-3">
                                <div v-for="version in props.meeting.versions" :key="version.id" class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium">Versi {{ version.version }}</p>
                                        <p class="truncate text-xs text-muted-foreground">{{ version.reason }}</p>
                                        <p class="mt-0.5 text-xs text-muted-foreground">{{ formatDateTime(version.created_at) }}</p>
                                    </div>
                                    <Button v-if="canManage" size="sm" variant="outline" @click="restoreVersion(version)">Pulihkan</Button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </aside>
            </div>
        </div>

        <Dialog v-model:open="shareOpen">
            <DialogContent class="sm:max-w-lg">
                <form class="space-y-4" @submit.prevent="submitShare">
                    <DialogHeader>
                        <DialogTitle>Bagikan dokumen</DialogTitle>
                        <DialogDescription>Kirim tautan dan, jika dipilih, salinan PDF ke alamat email penerima.</DialogDescription>
                    </DialogHeader>

                    <div class="space-y-1.5">
                        <label for="share-recipients" class="text-sm font-medium">Email penerima</label>
                        <textarea
                            id="share-recipients"
                            v-model="shareForm.recipients"
                            rows="2"
                            class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-sm leading-6 shadow-sm transition-[border-color,box-shadow] duration-fast ease-ui placeholder:text-muted-foreground hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                            placeholder="nama@perusahaan.com, rekan@perusahaan.com"
                            aria-describedby="share-recipients-hint share-recipients-error"
                        />
                        <p id="share-recipients-hint" class="text-xs text-muted-foreground">Pisahkan dengan koma. Maksimal 10 penerima.</p>
                        <p v-if="shareForm.errors.recipients" id="share-recipients-error" class="text-xs font-medium text-destructive">
                            {{ shareForm.errors.recipients }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <label for="share-message" class="text-sm font-medium">Pesan (opsional)</label>
                        <textarea
                            id="share-message"
                            v-model="shareForm.message"
                            rows="3"
                            class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-sm leading-6 shadow-sm transition-[border-color,box-shadow] duration-fast ease-ui placeholder:text-muted-foreground hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                            placeholder="Tambahkan catatan untuk penerima"
                        />
                        <p v-if="shareForm.errors.message" class="text-xs font-medium text-destructive">{{ shareForm.errors.message }}</p>
                    </div>

                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="shareForm.include_pdf" type="checkbox" class="size-4 rounded border-input accent-primary" />
                        Lampirkan salinan PDF
                    </label>

                    <div
                        v-if="requiresShareConfirmation"
                        class="space-y-2 rounded-md border border-warning/30 bg-warning/10 p-3 text-xs text-warning-strong"
                    >
                        <p>
                            Dokumen ini berlabel <strong>{{ confidentialityLabels[props.meeting.confidentiality] }}</strong
                            >. Pastikan seluruh penerima berhak menerima dokumen.
                        </p>
                        <label class="flex items-center gap-2">
                            <input v-model="shareForm.confirm_share" type="checkbox" class="size-4 rounded border-input accent-primary" />
                            Saya mengonfirmasi penerima berhak.
                        </label>
                        <p v-if="shareForm.errors.confirm_share" class="font-medium">{{ shareForm.errors.confirm_share }}</p>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" @click="shareOpen = false">Batal</Button>
                        <Button type="submit" :loading="shareForm.processing">
                            <Share2 class="size-4" />
                            Kirim email
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ActionItemFeedbackDialog
            :open="feedbackTaskId !== null"
            :task="selectedFeedbackTask"
            :can-respond="selectedFeedbackTask ? canEditTask(selectedFeedbackTask) : false"
            :pending-status="feedbackPendingStatus"
            @update:open="
                (open) => {
                    if (!open) {
                        feedbackTaskId = null;
                        feedbackPendingStatus = null;
                    }
                }
            "
        />

        <Dialog v-model:open="confirmState.open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{ confirmState.title }}</DialogTitle>
                    <DialogDescription>{{ confirmState.description }}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="confirmState.open = false">Batal</Button>
                    <Button :variant="confirmState.tone === 'danger' ? 'destructive' : 'default'" @click="runConfirm">{{
                        confirmState.label
                    }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
````

<a id="file-55"></a>
### 55. `resources/js/pages/QuickNotes/Index.vue`

> Catatan: Daftar Quick Note: filter, pencarian, statistik, chip penerima, dan indikator respons.

````vue
<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import QuickNoteMentionChip from '@/components/QuickNoteMentionChip.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/labels';
import type { BreadcrumbItem, Division, QuickNote } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Clock3, MessageSquare, Plus, Search, StickyNote, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}

const props = defineProps<{
    notes: Paginated<QuickNote>;
    filters: { scope: string; search: string; division: string };
    divisions: Division[];
    stats: { visible: number; mine: number; pending: number; overdue: number };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Quick Note', href: '/quick-notes' }];

const scope = ref(props.filters.scope ?? 'all');
const search = ref(props.filters.search ?? '');
const division = ref(props.filters.division ?? '');

const tabs = [
    { value: 'all', label: 'Semua' },
    { value: 'mentions', label: 'Untuk saya' },
    { value: 'mine', label: 'Catatan saya' },
];

const activeTab = computed(() => tabs.find((tab) => tab.value === scope.value) ?? tabs[0]);

function applyFilters() {
    router.get(
        route('quick-notes.index'),
        { scope: scope.value, search: search.value || undefined, division: division.value || undefined },
        { preserveState: true, replace: true },
    );
}

function setScope(value: string) {
    scope.value = value;
    applyFilters();
}

function resetSearch() {
    search.value = '';
    applyFilters();
}

function applyDivisionFilter() {
    applyFilters();
}

function pendingMentions(note: QuickNote) {
    return (note.mentions ?? []).filter((mention) => !mention.responded_at).length;
}

function overdueMentions(note: QuickNote) {
    return (note.mentions ?? []).filter((mention) => mention.is_overdue).length;
}
</script>

<template>
    <Head title="Quick Note" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader
                title="Quick Note"
                description="Catat inspirasi atau temuan cepat, lalu tag orang yang perlu merespons dengan batas waktu yang jelas."
            >
                <template #actions>
                    <Button as-child>
                        <Link :href="route('quick-notes.create')">
                            <Plus class="size-4" />
                            Catatan baru
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-label="Ringkasan Quick Note">
                <div class="rounded-lg border border-border bg-card p-4">
                    <p class="text-xs text-muted-foreground">Catatan terlihat</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums">{{ props.stats.visible }}</p>
                </div>
                <div class="rounded-lg border border-border bg-card p-4">
                    <p class="text-xs text-muted-foreground">Catatan saya</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums">{{ props.stats.mine }}</p>
                </div>
                <div class="rounded-lg border border-border bg-card p-4">
                    <p class="text-xs text-muted-foreground">Menunggu respons saya</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums">{{ props.stats.pending }}</p>
                </div>
                <div class="rounded-lg border border-border bg-card p-4">
                    <p class="text-xs text-muted-foreground">Lewat batas</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums" :class="props.stats.overdue > 0 ? 'text-destructive-strong' : ''">
                        {{ props.stats.overdue }}
                    </p>
                </div>
            </section>

            <section class="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 md:flex-row md:items-center md:justify-between">
                <div class="flex flex-wrap gap-1" role="tablist" aria-label="Filter Quick Note">
                    <button
                        v-for="tab in tabs"
                        :key="tab.value"
                        type="button"
                        role="tab"
                        :aria-selected="scope === tab.value"
                        class="inline-flex min-h-9 items-center rounded-md px-3 text-sm font-medium transition-colors duration-fast focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :class="
                            scope === tab.value
                                ? 'bg-secondary text-secondary-foreground'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        "
                        @click="setScope(tab.value)"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <div class="flex w-full flex-col gap-2 sm:flex-row md:w-auto">
                    <div class="w-full sm:w-48">
                        <label for="quick-note-division" class="sr-only">Filter divisi</label>
                        <Select
                            id="quick-note-division"
                            v-model="division"
                            wrapper-class="w-full"
                            aria-label="Filter divisi"
                            @update:model-value="applyDivisionFilter"
                        >
                            <option value="">Semua divisi</option>
                            <option v-for="item in props.divisions" :key="item.id" :value="String(item.id)">{{ item.name }}</option>
                        </Select>
                    </div>

                    <div class="relative w-full sm:w-64">
                        <label for="quick-note-search" class="sr-only">Cari catatan</label>
                        <Search
                            class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            id="quick-note-search"
                            v-model="search"
                            type="search"
                            placeholder="Cari catatan"
                            class="pl-9 pr-9 [&::-webkit-search-cancel-button]:hidden"
                            @keydown.enter.prevent="applyFilters"
                        />
                        <button
                            v-if="search"
                            type="button"
                            class="absolute right-2 top-1/2 -translate-y-1/2 rounded-sm p-1 text-muted-foreground transition-colors duration-fast hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            aria-label="Hapus pencarian"
                            @click="resetSearch"
                        >
                            <X class="size-4" />
                        </button>
                    </div>
                </div>
            </section>

            <div class="flex items-end justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-foreground">{{ activeTab.label }}</h2>
                    <p class="text-xs text-muted-foreground">{{ props.notes.total }} catatan</p>
                </div>
            </div>

            <EmptyState
                v-if="props.notes.data.length === 0"
                :icon="StickyNote"
                title="Belum ada Quick Note"
                description="Catatan cepat yang Anda buat atau yang menyebut Anda akan muncul di sini."
            >
                <Button as-child class="mt-3">
                    <Link :href="route('quick-notes.create')">
                        <Plus class="size-4" />
                        Buat Quick Note
                    </Link>
                </Button>
            </EmptyState>

            <div v-else class="space-y-3">
                <Link
                    v-for="note in props.notes.data"
                    :key="note.id"
                    :href="route('quick-notes.show', note.id)"
                    class="group block rounded-lg border border-border bg-card p-4 transition-colors duration-fast ease-ui hover:border-primary/30 hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring md:p-5"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex min-w-0 gap-3">
                            <img
                                v-if="note.photo_url"
                                :src="note.photo_url"
                                alt=""
                                loading="lazy"
                                class="hidden size-16 shrink-0 rounded-md border border-border object-cover sm:block"
                            />
                            <div class="min-w-0 space-y-1.5">
                                <h3 class="line-clamp-2 text-base font-semibold leading-6 text-foreground transition-colors group-hover:text-primary">
                                    {{ note.title }}
                                </h3>
                                <p class="line-clamp-2 text-sm leading-6 text-muted-foreground">
                                    {{ note.content_text || 'Belum ada isi catatan.' }}
                                </p>
                            </div>
                        </div>
                        <span
                            v-if="overdueMentions(note)"
                            class="inline-flex shrink-0 items-center gap-1 rounded-full border border-destructive/30 bg-destructive/10 px-2.5 py-1 text-xs font-medium text-destructive-strong"
                        >
                            {{ overdueMentions(note) }} lewat batas
                        </span>
                    </div>

                    <div v-if="note.mentions?.length" class="mt-3 flex flex-wrap gap-1.5">
                        <QuickNoteMentionChip v-for="mention in note.mentions" :key="mention.id" :mention="mention" />
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-border pt-3 text-xs text-muted-foreground">
                        <span class="inline-flex items-center gap-1.5">
                            <Clock3 class="size-3.5" aria-hidden="true" />
                            {{ formatDateTime(note.created_at) }}
                        </span>
                        <span>oleh {{ note.creator?.name ?? 'Pengguna' }}</span>
                        <span>{{ note.division?.name ?? 'Tanpa divisi' }}</span>
                        <span v-if="pendingMentions(note)" class="inline-flex items-center gap-1.5">
                            <MessageSquare class="size-3.5" aria-hidden="true" />
                            {{ pendingMentions(note) }} menunggu respons
                        </span>
                    </div>
                </Link>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-muted-foreground">
                    Menampilkan {{ props.notes.from ?? 0 }}–{{ props.notes.to ?? 0 }} dari {{ props.notes.total }} catatan
                </p>
                <Pagination :links="props.notes.links" />
            </div>
        </div>
    </AppLayout>
</template>
````

<a id="file-56"></a>
### 56. `resources/js/pages/QuickNotes/Create.vue`

> Catatan: Halaman buat dan sunting Quick Note dengan composer yang sama.

````vue
<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import QuickNoteComposer from '@/components/QuickNoteComposer.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Division } from '@/types';
import { Head } from '@inertiajs/vue3';

const props = defineProps<{
    users: { id: number; name: string; email?: string; division_id?: number | null }[];
    divisions: Division[];
    topics: { id: number; name: string }[];
    responseOptions: { value: number; label: string }[];
    emptyContent: Record<string, unknown>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Quick Note', href: '/quick-notes' },
    { title: 'Catatan baru', href: '/quick-notes/buat' },
];
</script>

<template>
    <Head title="Quick Note baru" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader
                title="Quick Note baru"
                description="Catat ide atau temuan cepat, lalu tentukan siapa yang perlu merespons dan dalam berapa jam."
            />

            <QuickNoteComposer
                :users="props.users"
                :divisions="props.divisions"
                :topics="props.topics"
                :response-options="props.responseOptions"
                :empty-content="props.emptyContent"
            />
        </div>
    </AppLayout>
</template>
````

<a id="file-57"></a>
### 57. `resources/js/pages/QuickNotes/Edit.vue`

> Catatan: Halaman buat dan sunting Quick Note dengan composer yang sama.

````vue
<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import QuickNoteComposer from '@/components/QuickNoteComposer.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Division, QuickNote } from '@/types';
import { Head } from '@inertiajs/vue3';

const props = defineProps<{
    note: QuickNote;
    users: { id: number; name: string; email?: string; division_id?: number | null }[];
    divisions: Division[];
    topics: { id: number; name: string }[];
    responseOptions: { value: number; label: string }[];
    emptyContent: Record<string, unknown>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Quick Note', href: '/quick-notes' },
    { title: props.note.title, href: `/quick-notes/${props.note.id}` },
    { title: 'Sunting', href: `/quick-notes/${props.note.id}/sunting` },
];
</script>

<template>
    <Head :title="`Sunting ${props.note.title}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader
                title="Sunting Quick Note"
                description="Perbarui isi catatan, penerima, atau batas respons. Respons yang sudah masuk tetap tersimpan."
            />

            <QuickNoteComposer
                :note="props.note"
                :users="props.users"
                :divisions="props.divisions"
                :topics="props.topics"
                :response-options="props.responseOptions"
                :empty-content="props.emptyContent"
            />
        </div>
    </AppLayout>
</template>
````

<a id="file-58"></a>
### 58. `resources/js/pages/QuickNotes/Show.vue`

> Catatan: Detail Quick Note: isi read-only, chip tag dengan batas respons, panel respons, dan ringkasan.

````vue
<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import MeetingEditor from '@/components/MeetingEditor.vue';
import PageHeader from '@/components/PageHeader.vue';
import QuickNoteMentionChip from '@/components/QuickNoteMentionChip.vue';
import QuickNoteResponseDialog from '@/components/QuickNoteResponseDialog.vue';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/labels';
import type { BreadcrumbItem, QuickNote, QuickNoteMention, QuickNoteResponseStatus } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { CheckCircle2, Clock3, MessageSquare, Pencil, Trash2, Users } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    note: QuickNote;
    can: { update: boolean; delete: boolean };
    currentUserId: number;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Quick Note', href: '/quick-notes' },
    { title: props.note.title, href: `/quick-notes/${props.note.id}` },
];

const mentions = computed(() => props.note.mentions ?? []);

const contentWithResponseHours = computed(() => {
    const content = JSON.parse(JSON.stringify(props.note.content ?? { type: 'doc', content: [{ type: 'paragraph' }] })) as {
        type?: string;
        attrs?: Record<string, unknown>;
        content?: unknown[];
    };
    const hoursByUser = new Map<number, number>();

    for (const mention of mentions.value) {
        if (mention.user_id) {
            hoursByUser.set(mention.user_id, mention.response_hours);
        }
    }

    const walk = (node: { type?: string; attrs?: Record<string, unknown>; content?: unknown[] }) => {
        if (node.type === 'mention' && node.attrs?.type === 'person') {
            const hours = hoursByUser.get(Number(node.attrs.id));

            if (hours) {
                node.attrs = { ...node.attrs, responseHours: hours };
            }
        }

        for (const child of node.content ?? []) {
            if (child && typeof child === 'object') {
                walk(child as { type?: string; attrs?: Record<string, unknown>; content?: unknown[] });
            }
        }
    };

    walk(content);

    return content;
});
const respondedCount = computed(() => mentions.value.filter((mention) => mention.responded_at).length);
const pendingCount = computed(() => mentions.value.filter((mention) => !mention.responded_at).length);
const overdueCount = computed(() => mentions.value.filter((mention) => mention.is_overdue).length);
const responseProgress = computed(() => {
    if (mentions.value.length === 0) {
        return 0;
    }

    return Math.round((respondedCount.value / mentions.value.length) * 100);
});

const responseOpen = ref(false);
const activeMention = ref<QuickNoteMention | null>(null);
const deleteOpen = ref(false);

function openResponse(mention: QuickNoteMention) {
    activeMention.value = mention;
    responseOpen.value = true;
}

function isMyMention(mention: QuickNoteMention): boolean {
    return mention.user_id === props.currentUserId;
}

function statusTone(status: QuickNoteResponseStatus | null): string {
    switch (status) {
        case 'done':
            return 'border-success/25 bg-success/10 text-success-strong';
        case 'blocked':
        case 'need_help':
            return 'border-warning/30 bg-warning/10 text-warning-strong';
        case 'in_progress':
            return 'border-info/25 bg-info/10 text-info-strong';
        default:
            return 'border-border bg-muted/50 text-muted-foreground';
    }
}

function deleteNote() {
    router.delete(route('quick-notes.destroy', props.note.id), {
        onSuccess: () => {
            deleteOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="props.note.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader :title="props.note.title">
                <template #actions>
                    <Button v-if="props.can.update" variant="outline" as-child>
                        <Link :href="route('quick-notes.edit', props.note.id)">
                            <Pencil class="size-4" />
                            Sunting
                        </Link>
                    </Button>
                    <Button v-if="props.can.delete" variant="ghost" class="text-destructive-strong" @click="deleteOpen = true">
                        <Trash2 class="size-4" />
                        Hapus
                    </Button>
                </template>
            </PageHeader>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground">
                <span>Dibuat oleh {{ props.note.creator?.name ?? 'Pengguna' }}</span>
                <span class="inline-flex items-center gap-1.5">
                    <Clock3 class="size-4" aria-hidden="true" />
                    {{ formatDateTime(props.note.created_at) }}
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <Users class="size-4" aria-hidden="true" />
                    {{ mentions.length }} penerima
                </span>
                <span v-if="overdueCount" class="font-medium text-destructive-strong">{{ overdueCount }} lewat batas</span>
            </div>

            <div v-if="mentions.length" class="flex flex-wrap gap-1.5">
                <QuickNoteMentionChip v-for="mention in mentions" :key="mention.id" :mention="mention" />
            </div>

            <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                <div class="min-w-0 space-y-6">
                    <section class="space-y-2">
                        <h2 class="text-sm font-semibold text-foreground">Isi catatan</h2>
                        <MeetingEditor
                            :model-value="contentWithResponseHours"
                            :users="[]"
                            :divisions="[]"
                            :topics="[]"
                            :editable="false"
                            :show-tag-picker="false"
                        />
                    </section>

                    <section class="rounded-lg border border-border bg-card" aria-labelledby="quick-note-recipients-heading">
                        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-border p-5">
                            <div>
                                <h2 id="quick-note-recipients-heading" class="flex items-center gap-2 text-sm font-semibold">
                                    <MessageSquare class="size-4 text-muted-foreground" />
                                    Penerima dan respons
                                </h2>
                                <p class="mt-1 text-xs text-muted-foreground">Batas respons tampil di samping setiap tag.</p>
                            </div>
                            <span class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground">
                                {{ respondedCount }}/{{ mentions.length }} merespons
                            </span>
                        </div>

                        <div v-if="mentions.length === 0" class="p-5 text-sm text-muted-foreground">
                            Catatan ini belum memiliki penerima yang di-tag.
                        </div>

                        <ul v-else class="divide-y divide-border">
                            <li v-for="mention in mentions" :key="mention.id" class="space-y-3 p-5">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="flex min-w-0 items-start gap-3">
                                        <span
                                            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                            aria-hidden="true"
                                        >
                                            {{ getInitials(mention.user?.name ?? 'Pengguna') }}
                                        </span>
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-medium">{{ mention.user?.name ?? 'Pengguna' }}</p>
                                            <div class="mt-1.5">
                                                <QuickNoteMentionChip :mention="mention" />
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                                        <span
                                            v-if="mention.response_status_label"
                                            class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs font-medium"
                                            :class="statusTone(mention.response_status)"
                                        >
                                            <CheckCircle2 v-if="mention.response_status === 'done'" class="size-3.5" aria-hidden="true" />
                                            {{ mention.response_status_label }}
                                        </span>
                                        <Button
                                            v-if="isMyMention(mention)"
                                            size="sm"
                                            :variant="mention.is_overdue ? 'destructive' : 'default'"
                                            @click="openResponse(mention)"
                                        >
                                            {{ mention.responded_at ? 'Perbarui respons' : 'Beri respons' }}
                                        </Button>
                                    </div>
                                </div>

                                <div class="grid gap-2 text-xs text-muted-foreground sm:grid-cols-2">
                                    <p>
                                        Batas respons:
                                        <span :class="mention.is_overdue ? 'font-medium text-destructive-strong' : 'text-foreground'">
                                            {{ mention.due_at ? formatDateTime(mention.due_at) : `${mention.response_hours} jam` }}
                                        </span>
                                    </p>
                                    <p v-if="mention.responded_at">
                                        Direspons:
                                        <span class="text-foreground">{{ formatDateTime(mention.responded_at) }}</span>
                                        <span v-if="mention.response_time_hours !== null">
                                            ({{ mention.response_time_hours < 1 ? '< 1 jam' : `${mention.response_time_hours} jam` }})
                                        </span>
                                    </p>
                                    <p v-else>
                                        Status:
                                        <span :class="mention.is_overdue ? 'font-medium text-destructive-strong' : 'text-foreground'">
                                            {{ mention.is_overdue ? 'Lewat batas' : 'Menunggu respons' }}
                                        </span>
                                    </p>
                                </div>

                                <p v-if="mention.response_body" class="rounded-md bg-muted/40 p-3 text-sm leading-6 text-foreground">
                                    {{ mention.response_body }}
                                </p>
                            </li>
                        </ul>
                    </section>
                </div>

                <aside class="min-w-0 space-y-4 lg:sticky lg:top-20">
                    <section class="rounded-lg border border-border bg-card p-5">
                        <h2 class="text-sm font-semibold">Ringkasan respons</h2>
                        <div class="mt-3 flex items-center gap-3">
                            <div
                                class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                :aria-valuenow="responseProgress"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                aria-label="Progres respons Quick Note"
                            >
                                <div
                                    class="h-full origin-left rounded-full bg-success transition-transform duration-popover ease-ui motion-reduce:transition-none"
                                    :style="{ transform: `scaleX(${responseProgress / 100})` }"
                                ></div>
                            </div>
                            <span class="text-xs tabular-nums text-muted-foreground">{{ responseProgress }}%</span>
                        </div>
                        <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-md bg-muted/40 p-2.5">
                                <dt class="text-[11px] text-muted-foreground">Merrespons</dt>
                                <dd class="mt-0.5 text-lg font-semibold tabular-nums">{{ respondedCount }}</dd>
                            </div>
                            <div class="rounded-md bg-muted/40 p-2.5">
                                <dt class="text-[11px] text-muted-foreground">Menunggu</dt>
                                <dd class="mt-0.5 text-lg font-semibold tabular-nums">{{ pendingCount }}</dd>
                            </div>
                            <div class="rounded-md bg-muted/40 p-2.5">
                                <dt class="text-[11px] text-muted-foreground">Lewat</dt>
                                <dd class="mt-0.5 text-lg font-semibold tabular-nums" :class="overdueCount ? 'text-destructive-strong' : ''">
                                    {{ overdueCount }}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section class="rounded-lg border border-border bg-card p-5">
                        <h2 class="text-sm font-semibold">Informasi</h2>
                        <dl class="mt-3 space-y-2 text-sm">
                            <div>
                                <dt class="text-xs text-muted-foreground">Dibuat</dt>
                                <dd class="mt-0.5">{{ formatDateTime(props.note.created_at) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">Diperbarui</dt>
                                <dd class="mt-0.5">{{ formatDateTime(props.note.updated_at) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">Visibilitas</dt>
                                <dd class="mt-0.5 text-muted-foreground">Pembuat, penerima tag, dan admin.</dd>
                            </div>
                        </dl>
                    </section>
                </aside>
            </div>
        </div>

        <QuickNoteResponseDialog v-model:open="responseOpen" :note-id="props.note.id" :mention="activeMention" />

        <ConfirmDialog
            v-model:open="deleteOpen"
            title="Hapus Quick Note?"
            description="Catatan beserta data responsnya akan dihapus permanen."
            confirm-label="Hapus catatan"
            @confirm="deleteNote"
        />
    </AppLayout>
</template>
````

<a id="file-59"></a>
### 59. `resources/js/pages/Topics/Index.vue`

> Catatan: Statistik topik, pencarian, timeline keputusan, dan resume AI dengan aksen terpisah.

````vue
<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { CheckCircle2, FileText, Hash, Search, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface TopicRow {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    meetings_count: number;
    decisions_count: number;
}

const props = defineProps<{
    topics: TopicRow[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Topik', href: '/topik' }];

const query = ref('');
const filteredTopics = computed(() => {
    const normalized = query.value.trim().toLowerCase();

    if (!normalized) {
        return props.topics;
    }

    return props.topics.filter(
        (topic) => topic.name.toLowerCase().includes(normalized) || (topic.description ?? '').toLowerCase().includes(normalized),
    );
});

const totalMeetings = computed(() => props.topics.reduce((total, topic) => total + topic.meetings_count, 0));
const totalDecisions = computed(() => props.topics.reduce((total, topic) => total + topic.decisions_count, 0));

function resetSearch() {
    query.value = '';
}
</script>

<template>
    <Head title="Topik" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader title="Topik" description="Telusuri keputusan dan notulen lintas divisi berdasarkan topik." />

            <section class="grid gap-3 sm:grid-cols-3" aria-label="Ringkasan topik">
                <div class="rounded-lg border border-border bg-card p-4">
                    <p class="text-xs text-muted-foreground">Topik aktif</p>
                    <p class="mt-1 text-2xl font-medium tabular-nums">{{ props.topics.length }}</p>
                </div>
                <div class="rounded-lg border border-border bg-card p-4">
                    <p class="text-xs text-muted-foreground">Kaitan notulen</p>
                    <p class="mt-1 text-2xl font-medium tabular-nums">{{ totalMeetings }}</p>
                </div>
                <div class="rounded-lg border border-border bg-card p-4">
                    <p class="text-xs text-muted-foreground">Keputusan tercatat</p>
                    <p class="mt-1 text-2xl font-medium tabular-nums">{{ totalDecisions }}</p>
                </div>
            </section>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="relative w-full sm:max-w-sm">
                    <label for="topic-search" class="sr-only">Cari topik</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <Input
                        id="topic-search"
                        v-model="query"
                        type="search"
                        placeholder="Cari topik"
                        class="pl-9 pr-9 [&::-webkit-search-cancel-button]:hidden"
                    />
                    <button
                        v-if="query"
                        type="button"
                        class="absolute right-2 top-1/2 -translate-y-1/2 rounded-sm p-1 text-muted-foreground transition-colors duration-fast hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        aria-label="Hapus pencarian"
                        @click="resetSearch"
                    >
                        <X class="size-4" />
                    </button>
                </div>
                <p class="text-xs text-muted-foreground" aria-live="polite">{{ filteredTopics.length }} dari {{ props.topics.length }} topik</p>
            </div>

            <EmptyState
                v-if="props.topics.length === 0"
                title="Belum ada topik"
                description="Admin dapat menambahkan topik melalui menu Administrasi."
            />

            <EmptyState v-else-if="filteredTopics.length === 0" title="Topik tidak ditemukan" description="Coba kata kunci lain.">
                <Button variant="outline" class="mt-3" @click="resetSearch">Reset pencarian</Button>
            </EmptyState>

            <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <Link
                    v-for="topic in filteredTopics"
                    :key="topic.id"
                    :href="route('topics.show', topic.slug)"
                    class="group block rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                >
                    <Card class="h-full transition-colors duration-fast ease-ui group-hover:border-primary/40">
                        <CardContent class="flex h-full flex-col gap-3 p-5">
                            <div class="flex items-start gap-3">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-md bg-topic-surface text-topic">
                                    <Hash class="size-5" aria-hidden="true" />
                                </span>
                                <div class="min-w-0">
                                    <p
                                        class="truncate text-sm font-semibold text-foreground transition-colors duration-fast group-hover:text-primary"
                                    >
                                        {{ topic.name }}
                                    </p>
                                    <p class="mt-1 line-clamp-2 text-sm leading-6 text-muted-foreground">
                                        {{ topic.description || 'Belum ada deskripsi.' }}
                                    </p>
                                </div>
                            </div>
                            <div
                                class="mt-auto flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-border pt-3 text-xs text-muted-foreground"
                            >
                                <span class="inline-flex items-center gap-1.5">
                                    <FileText class="size-3.5" aria-hidden="true" />
                                    <span class="tabular-nums">{{ topic.meetings_count }}</span> notulen
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <CheckCircle2 class="size-3.5" aria-hidden="true" />
                                    <span class="tabular-nums">{{ topic.decisions_count }}</span> keputusan
                                </span>
                            </div>
                        </CardContent>
                    </Card>
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
````

<a id="file-60"></a>
### 60. `resources/js/pages/Topics/Show.vue`

> Catatan: Statistik topik, pencarian, timeline keputusan, dan resume AI dengan aksen terpisah.

````vue
<script setup lang="ts">
import DocumentTypeBadge from '@/components/DocumentTypeBadge.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatDateTime, meetingTypeLabels } from '@/lib/labels';
import { type BreadcrumbItem, type Decision, type Meeting } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { CalendarDays, CheckCircle2, FileText, Hash, ScanText } from 'lucide-vue-next';

interface Topic {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    status: string;
}

interface Summary {
    id: number;
    content: { ringkasan?: string } & Record<string, unknown>;
    version: number;
    approved_at: string | null;
}

const props = defineProps<{
    topic: Topic;
    meetings: Meeting[];
    decisions: (Decision & { meeting?: { id: number; title: string; scheduled_at: string | null } | null })[];
    summaries: Summary[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Topik', href: '/topik' },
    { title: props.topic.name, href: `/topik/${props.topic.slug}` },
];
</script>

<template>
    <Head :title="`#${props.topic.name}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader :title="`#${props.topic.name}`" :description="props.topic.description ?? 'Belum ada deskripsi topik.'">
                <template #actions>
                    <Button variant="outline" as-child>
                        <Link :href="route('meetings.index', { topic: props.topic.id })">
                            <FileText class="size-4" />
                            Semua dokumen
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-topic-surface px-2.5 py-1 text-xs font-semibold text-topic">
                    <Hash class="size-3.5" aria-hidden="true" />
                    Topik
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-xs text-muted-foreground">
                    <FileText class="size-3.5" aria-hidden="true" />
                    {{ props.meetings.length }} notulen
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-xs text-muted-foreground">
                    <CheckCircle2 class="size-3.5" aria-hidden="true" />
                    {{ props.decisions.length }} keputusan
                </span>
            </div>

            <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
                <div class="min-w-0 space-y-6">
                    <Card>
                        <CardHeader class="pb-3">
                            <CardTitle as="h2" class="text-base">Notulen dengan topik ini</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <EmptyState
                                v-if="props.meetings.length === 0"
                                title="Belum ada notulen"
                                description="Topik ini belum dipakai pada notulen yang dapat Anda akses."
                            />

                            <div v-else class="space-y-2">
                                <Link
                                    v-for="meeting in props.meetings"
                                    :key="meeting.id"
                                    :href="route('meetings.show', meeting.id)"
                                    class="group flex flex-col gap-2 rounded-lg border border-border p-3.5 transition-colors duration-fast ease-ui hover:bg-muted/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-sm font-semibold text-foreground transition-colors duration-fast group-hover:text-primary"
                                        >
                                            {{ meeting.title }}
                                        </p>
                                        <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                            <DocumentTypeBadge :type="meeting.document_type" />
                                            <span class="text-xs text-muted-foreground">{{
                                                meetingTypeLabels[meeting.meeting_type] ?? meeting.meeting_type
                                            }}</span>
                                            <span aria-hidden="true">·</span>
                                            <span class="inline-flex items-center gap-1">
                                                <CalendarDays class="size-3.5" aria-hidden="true" />
                                                {{ formatDateTime(meeting.scheduled_at) }}
                                            </span>
                                            <span v-if="meeting.division" aria-hidden="true">·</span>
                                            <span v-if="meeting.division">{{ meeting.division.name }}</span>
                                        </div>
                                    </div>
                                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                                        <StatusBadge kind="meeting" :value="meeting.status" />
                                        <StatusBadge kind="confidentiality" :value="meeting.confidentiality" />
                                    </div>
                                </Link>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader class="flex-row items-start justify-between gap-3 pb-3">
                            <div>
                                <CardTitle as="h2" class="text-base">Keputusan</CardTitle>
                                <p class="text-sm text-muted-foreground">Keputusan lintas notulen yang membahas topik ini.</p>
                            </div>
                            <span class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-muted-foreground">{{
                                props.decisions.length
                            }}</span>
                        </CardHeader>
                        <CardContent>
                            <EmptyState
                                v-if="props.decisions.length === 0"
                                title="Belum ada keputusan"
                                description="Keputusan akan muncul di sini setelah dicatat pada notulen terkait."
                            />

                            <ol v-else class="relative space-y-4 border-l border-border pl-5">
                                <li v-for="decision in props.decisions" :key="decision.id" class="relative">
                                    <span
                                        class="absolute -left-[27px] top-1.5 size-3 rounded-full border-2 border-card bg-topic"
                                        aria-hidden="true"
                                    ></span>
                                    <p class="text-sm leading-6">{{ decision.content }}</p>
                                    <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                                        <span v-if="decision.decided_at">{{ formatDate(decision.decided_at) }}</span>
                                        <span v-if="decision.meeting" aria-hidden="true">·</span>
                                        <Link
                                            v-if="decision.meeting"
                                            :href="route('meetings.show', decision.meeting.id)"
                                            class="text-primary underline underline-offset-2"
                                        >
                                            {{ decision.meeting.title }}
                                        </Link>
                                    </div>
                                </li>
                            </ol>
                        </CardContent>
                    </Card>
                </div>

                <aside class="min-w-0 space-y-4">
                    <section class="overflow-hidden rounded-lg border border-ai/25 bg-ai-surface/60 shadow-card" aria-labelledby="topic-ai-heading">
                        <div class="flex gap-3 border-b border-ai/15 p-5">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-md bg-ai/10 text-ai">
                                <ScanText class="size-5" aria-hidden="true" />
                            </span>
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 id="topic-ai-heading" class="text-sm font-semibold">Resume lintas notulen</h2>
                                    <span class="rounded-full bg-card/80 px-2 py-0.5 text-[11px] font-medium text-ai ring-1 ring-ai/20"
                                        >Dibuat oleh AI</span
                                    >
                                </div>
                                <p class="mt-1 text-xs leading-5 text-muted-foreground">Ringkasan dari notulen yang telah disetujui.</p>
                            </div>
                        </div>
                        <div class="space-y-3 p-5">
                            <p v-if="props.summaries.length === 0" class="text-sm leading-6 text-muted-foreground">
                                Belum ada resume lintas notulen yang disetujui.
                            </p>
                            <article v-for="summary in props.summaries" :key="summary.id" class="rounded-md border border-ai/15 bg-card/85 p-3.5">
                                <p class="text-xs text-muted-foreground">
                                    Versi {{ summary.version }} · disetujui {{ formatDate(summary.approved_at) }}
                                </p>
                                <p class="mt-1.5 text-sm leading-6">{{ summary.content.ringkasan }}</p>
                            </article>
                        </div>
                    </section>
                </aside>
            </div>
        </div>
    </AppLayout>
</template>
````

---

<a id="bagian-7"></a>
## Bagian 7: Rekomendasi UX tambahan yang belum diterapkan

### Prioritas tinggi

1. **Peserta dan tag topik pada daftar notulen**
   - Manfaat: daftar langsung menunjukkan siapa yang terlibat dan konteks topik.
   - Kendala: `MeetingController@index` belum eager-load `participants` dan `tags`.
   - Perkiraan usaha: sedang (backend + UI).

2. **Filter peserta dan sorting server-side**
   - Manfaat: pencarian dokumen lebih presisi untuk manajemen.
   - Kendala: query parameter dan validasi belum tersedia di backend.
   - Perkiraan usaha: sedang.

3. **Edit dan versioning hasil resume AI**
   - Manfaat: pengguna dapat memperbaiki hasil AI sebelum disetujui.
   - Kendala: belum ada endpoint simpan/versi resume hasil edit manual.
   - Perkiraan usaha: besar.

### Prioritas menengah

4. **Indikator kolaborator aktif di halaman detail**
   - Manfaat: pengguna tahu siapa yang sedang membuka/mengedit dokumen.
   - Kendala: perlu awareness Hocuspocus yang dipetakan ke UI.
   - Perkiraan usaha: sedang.

5. **Komentar inline dan notifikasi mention**
   - Manfaat: diskusi tidak keluar dari konteks dokumen.
   - Kendala: model data komentar dan notifikasi mention belum ada.
   - Perkiraan usaha: besar.

6. **Chip filter cepat (status/kerahasiaan) di daftar notulen**
   - Manfaat: filter satu klik untuk kasus yang sering dipakai.
   - Kendala: filter kerahasiaan belum didukung query backend.
   - Perkiraan usaha: kecil–sedang.

### Prioritas rendah (bisa UI-only)

7. **Toggle tampilan daftar/grid** pada halaman notulen.
8. **Preview isi template** saat membuat dokumen, memakai data `sections`/`description` yang sudah tersedia.
9. **Relative date** ("Hari ini", "Besok", "Minggu lalu") pada baris daftar.
10. **Toast konsisten** untuk aksi ekspor, bagikan, dan finalisasi.
11. **Lazy-load editor** di halaman detail dengan `defineAsyncComponent` + skeleton untuk mengecilkan bundle awal.
12. **Pecah chunk Tiptap** via `manualChunks` untuk menghilangkan peringatan bundle > 500 kB.

### Aksesibilitas dan kualitas

13. Audit `axe`/Lighthouse untuk kontras, label, dan urutan fokus pada dialog, dropdown, dan mention popover.
14. Tambahkan *skip link* ke konten utama.
15. Style cetak khusus notulen (menyembunyikan toolbar, sidebar, dan aksi).

Catatan: butir 1–6 memerlukan perubahan backend/API sehingga tidak diterapkan pada tahap UI/UX ini sesuai batasan brief. Butir 7–15 dapat dikerjakan tanpa mengubah logika bisnis.
