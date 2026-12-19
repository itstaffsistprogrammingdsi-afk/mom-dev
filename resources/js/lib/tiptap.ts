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

export function newBlockId(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return `b-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
}

/**
 * Ensure block nodes have a stable id so per-point comments keep their anchor.
 */
export function ensureBlockIds(content: unknown): JSONContent {
    if (!content || typeof content !== 'object') {
        return { type: 'doc', content: [{ type: 'paragraph' }] } as JSONContent;
    }

    const clone = JSON.parse(JSON.stringify(content)) as TipTapNode;

    const walk = (node: TipTapNode, insideTable: boolean): void => {
        const type = node.type;
        const isTable = type === 'table';
        const isRow = type === 'tableRow';
        const needsId = isRow || (!insideTable && (type === 'paragraph' || type === 'heading'));

        if (needsId) {
            const attrs = node.attrs && typeof node.attrs === 'object' ? (node.attrs as Record<string, unknown>) : {};
            const existing = attrs.blockId;

            if (typeof existing !== 'string' || existing.length < 6) {
                attrs.blockId = newBlockId();
            }

            node.attrs = attrs;
        }

        if (Array.isArray(node.content)) {
            for (const child of node.content) {
                if (child && typeof child === 'object') {
                    walk(child, insideTable || isTable);
                }
            }
        }
    };

    walk(clone, false);

    return clone as JSONContent;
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

const E2E_NODE_TYPES = new Set([
    'doc',
    'paragraph',
    'heading',
    'text',
    'hardBreak',
    'horizontalRule',
    'bulletList',
    'orderedList',
    'listItem',
    'taskList',
    'taskItem',
    'blockquote',
    'codeBlock',
    'table',
    'tableRow',
    'tableHeader',
    'tableCell',
    'mention',
    'topicMention',
    'image',
]);

const E2E_MARK_TYPES = new Set(['bold', 'italic', 'underline', 'strike', 'code', 'highlight', 'link']);
const E2E_MAX_DEPTH = 50;
const E2E_MAX_NODES = 20_000;

/**
 * Sanitizer for decrypted E2E content. The server never sees this payload,
 * so this allowlist is the only guard between ciphertext and the DOM.
 */
export function sanitizeE2eContent(content: unknown): JSONContent {
    const fallback = { type: 'doc', content: [{ type: 'paragraph' }] } as JSONContent;

    if (!content || typeof content !== 'object') {
        return fallback;
    }

    let nodeCount = 0;

    const walk = (value: unknown, depth: number): TipTapNode | null => {
        if (!value || typeof value !== 'object' || depth > E2E_MAX_DEPTH) {
            return null;
        }

        const source = value as TipTapNode;
        const type = typeof source.type === 'string' ? source.type : '';

        if (!E2E_NODE_TYPES.has(type) || ++nodeCount > E2E_MAX_NODES) {
            return null;
        }

        if (type === 'text') {
            if (typeof source.text !== 'string' || source.text === '') {
                return null;
            }

            const marks = sanitizeE2eMarks(source.marks);

            return marks.length > 0 ? { type, text: source.text, marks } : { type, text: source.text };
        }

        const result: TipTapNode = { type };
        const attrs = sanitizeE2eAttrs(type, source.attrs);

        if (attrs) {
            result.attrs = attrs;
        }

        if (Array.isArray(source.content)) {
            result.content = source.content
                .map((child) => walk(child, depth + 1))
                .filter((child): child is TipTapNode => child !== null);
        }

        if (type === 'image') {
            const imageAttrs = result.attrs as Record<string, unknown> | undefined;

            if (!imageAttrs || typeof imageAttrs.src !== 'string') {
                return null;
            }
        }

        return result;
    };

    const cleaned = walk(content, 0);

    if (!cleaned || cleaned.type !== 'doc') {
        return fallback;
    }

    if (!Array.isArray(cleaned.content) || cleaned.content.length === 0) {
        cleaned.content = [{ type: 'paragraph' }];
    }

    return cleaned as JSONContent;
}

function sanitizeE2eMarks(value: unknown): Record<string, unknown>[] {
    if (!Array.isArray(value)) {
        return [];
    }

    const marks: Record<string, unknown>[] = [];

    for (const item of value) {
        if (!item || typeof item !== 'object') {
            continue;
        }

        const mark = item as Record<string, unknown>;
        const type = typeof mark.type === 'string' ? mark.type : '';

        if (!E2E_MARK_TYPES.has(type)) {
            continue;
        }

        if (type !== 'link') {
            marks.push({ type });

            continue;
        }

        const href = safeLinkHref((mark.attrs as Record<string, unknown> | undefined)?.href);

        if (href) {
            marks.push({ type, attrs: { href } });
        }
    }

    return marks;
}

function sanitizeE2eAttrs(type: string, value: unknown): Record<string, unknown> | undefined {
    if (!value || typeof value !== 'object') {
        return undefined;
    }

    const source = value as Record<string, unknown>;
    const attrs: Record<string, unknown> = {};

    if (type === 'paragraph' || type === 'heading') {
        const align = source.textAlign;

        if (typeof align === 'string' && ['left', 'center', 'right', 'justify'].includes(align)) {
            attrs.textAlign = align;
        }
    }

    if (type === 'heading') {
        const level = Number(source.level);

        attrs.level = Number.isInteger(level) ? Math.min(6, Math.max(1, level)) : 2;
    }

    if (type === 'taskItem') {
        attrs.checked = source.checked === true;
    }

    if (type === 'tableCell' || type === 'tableHeader') {
        const widths = sanitizeColwidth(source.colwidth);

        if (widths) {
            attrs.colwidth = widths;
        }
    }

    if (type === 'mention' || type === 'topicMention') {
        const mentionType = type === 'topicMention' ? 'topic' : source.type;
        const id = source.id;
        const label = source.label;

        if (['person', 'division', 'topic'].includes(String(mentionType))) {
            attrs.type = mentionType;
        }

        if (typeof id === 'number' || typeof id === 'string') {
            attrs.id = id;
        }

        if (typeof label === 'string') {
            attrs.label = label;
        }

        if (typeof source.responseHours === 'string' || typeof source.responseHours === 'number') {
            attrs.responseHours = source.responseHours;
        }
    }

    if (type === 'image') {
        const src = safeImageSrc(source.src);

        if (src) {
            attrs.src = src;
        }

        if (typeof source.alt === 'string') {
            attrs.alt = source.alt;
        }

        if (typeof source.title === 'string') {
            attrs.title = source.title;
        }

        if (typeof source.photoId === 'string' || typeof source.photoId === 'number') {
            attrs.photoId = source.photoId;
        }
    }

    if (type === 'codeBlock' && typeof source.language === 'string') {
        attrs.language = source.language;
    }

    return Object.keys(attrs).length > 0 ? attrs : undefined;
}

function sanitizeColwidth(value: unknown): number[] | undefined {
    if (!Array.isArray(value)) {
        return undefined;
    }

    const widths = value
        .map((item) => Number(item))
        .filter((item) => Number.isFinite(item) && item > 0 && item <= 10_000)
        .slice(0, 12);

    return widths.length > 0 ? widths : undefined;
}

function safeLinkHref(value: unknown): string | null {
    if (typeof value !== 'string' || value.includes('\\')) {
        return null;
    }

    const href = value.trim();

    if (href === '' || href.startsWith('//')) {
        return null;
    }

    if (href.startsWith('/') || href.startsWith('#')) {
        return href;
    }

    try {
        const url = new URL(href);

        return ['http:', 'https:', 'mailto:'].includes(url.protocol) ? href : null;
    } catch {
        return null;
    }
}

function safeImageSrc(value: unknown): string | null {
    if (typeof value !== 'string' || value.includes('\\')) {
        return null;
    }

    const src = value.trim();

    if (src === '' || src.startsWith('//')) {
        return null;
    }

    if (src.startsWith('/')) {
        return src;
    }

    try {
        const url = new URL(src);

        if (!['http:', 'https:'].includes(url.protocol)) {
            return null;
        }

        if (typeof window === 'undefined') {
            return null;
        }

        return url.host === window.location.host ? src : null;
    } catch {
        return null;
    }
}
