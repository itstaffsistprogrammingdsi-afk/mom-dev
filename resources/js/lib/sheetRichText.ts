import type { JSONContent } from '@tiptap/core';

export type SheetCellBlocks = JSONContent[];

export interface SheetFormatState {
    bold: boolean;
    italic: boolean;
    bulletList: boolean;
    orderedList: boolean;
    taskList: boolean;
    canUndo: boolean;
    canRedo: boolean;
}

export function defaultSheetFormatState(): SheetFormatState {
    return {
        bold: false,
        italic: false,
        bulletList: false,
        orderedList: false,
        taskList: false,
        canUndo: false,
        canRedo: false,
    };
}

export const SHEET_RICH_COLUMNS = new Set([0, 1, 2, 7]);

export function isRichSheetColumn(columnIndex: number): boolean {
    return SHEET_RICH_COLUMNS.has(columnIndex);
}

export function emptyParagraph(): JSONContent {
    return { type: 'paragraph' };
}

export function normalizeCellBlocks(value: unknown): SheetCellBlocks {
    if (Array.isArray(value)) {
        const blocks = value.filter((node): node is JSONContent =>
            Boolean(node && typeof node === 'object' && typeof (node as { type?: unknown }).type === 'string'),
        );

        if (blocks.length > 0) {
            return blocks;
        }
    }

    return [emptyParagraph()];
}

export function hasCellContent(blocks: SheetCellBlocks): boolean {
    let found = false;

    const walk = (node: unknown): void => {
        if (found || !node || typeof node !== 'object') {
            return;
        }

        const item = node as { type?: string; text?: unknown; content?: unknown[] };

        if (item.type === 'text' && typeof item.text === 'string' && item.text.trim() !== '') {
            found = true;

            return;
        }

        if (Array.isArray(item.content)) {
            item.content.forEach(walk);
        }
    };

    blocks.forEach(walk);

    return found;
}

export function blocksToPlainText(blocks: SheetCellBlocks): string {
    const lines: string[] = [];

    const inlineText = (nodes: unknown): string => {
        if (!Array.isArray(nodes)) {
            return '';
        }

        return nodes
            .map((node) => {
                if (!node || typeof node !== 'object') {
                    return '';
                }

                const item = node as { type?: string; text?: unknown; content?: unknown[] };

                if (typeof item.text === 'string') {
                    return item.text;
                }

                if (item.type === 'hardBreak') {
                    return '\n';
                }

                return inlineText(item.content);
            })
            .join('');
    };

    const pushList = (node: { content?: unknown[] }, ordered: boolean): void => {
        if (!Array.isArray(node.content)) {
            return;
        }

        node.content.forEach((item, index) => {
            if (!item || typeof item !== 'object') {
                return;
            }

            const entry = item as { content?: unknown[] };
            const text = inlineText(entry.content).trim();

            if (text !== '') {
                lines.push(`${ordered ? `${index + 1}.` : '•'} ${text}`);
            }
        });
    };

    blocks.forEach((block) => {
        if (!block || typeof block !== 'object') {
            return;
        }

        if (block.type === 'paragraph' || block.type === 'heading') {
            lines.push(inlineText(block.content));

            return;
        }

        if (block.type === 'bulletList') {
            pushList(block, false);

            return;
        }

        if (block.type === 'orderedList') {
            pushList(block, true);

            return;
        }

        if (block.type === 'taskList' && Array.isArray(block.content)) {
            block.content.forEach((item) => {
                if (!item || typeof item !== 'object') {
                    return;
                }

                const entry = item as { attrs?: { checked?: boolean }; content?: unknown[] };
                const text = inlineText(entry.content).trim();

                if (text !== '') {
                    lines.push(`${entry.attrs?.checked ? '☑' : '☐'} ${text}`);
                }
            });

            return;
        }

        const fallback = inlineText(block.content);

        if (fallback !== '') {
            lines.push(fallback);
        }
    });

    return lines.join('\n');
}

export function plainTextToBlocks(value: string): SheetCellBlocks {
    const lines = value.split(/\r?\n/);

    return lines.map((line) => ({
        type: 'paragraph',
        ...(line ? { content: [{ type: 'text', text: line }] } : {}),
    }));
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

function safeHref(value: unknown): string | null {
    if (typeof value !== 'string') {
        return null;
    }

    const href = value.trim();

    if (href === '' || href.startsWith('//') || href.includes('\\')) {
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

function renderInline(nodes: unknown): string {
    if (!Array.isArray(nodes)) {
        return '';
    }

    return nodes
        .map((node) => {
            if (!node || typeof node !== 'object') {
                return '';
            }

            const item = node as JSONContent;

            if (item.type === 'hardBreak') {
                return '<br>';
            }

            if (item.type === 'mention' || item.type === 'topicMention') {
                const label = String(item.attrs?.label ?? '');

                if (label === '') {
                    return '';
                }

                return escapeHtml(`${item.type === 'topicMention' || item.attrs?.type === 'topic' ? '#' : '@'}${label}`);
            }

            if (typeof item.text !== 'string') {
                return renderInline(item.content);
            }

            let html = escapeHtml(item.text);

            for (const mark of item.marks ?? []) {
                if (!mark || typeof mark !== 'object') {
                    continue;
                }

                switch (mark.type) {
                    case 'bold':
                        html = `<strong>${html}</strong>`;
                        break;
                    case 'italic':
                        html = `<em>${html}</em>`;
                        break;
                    case 'underline':
                        html = `<u>${html}</u>`;
                        break;
                    case 'strike':
                        html = `<s>${html}</s>`;
                        break;
                    case 'code':
                        html = `<code>${html}</code>`;
                        break;
                    case 'highlight':
                        html = `<mark>${html}</mark>`;
                        break;
                    case 'link': {
                        const href = safeHref((mark.attrs as { href?: unknown } | undefined)?.href);

                        if (href) {
                            html = `<a href="${escapeHtml(href)}" target="_blank" rel="noopener noreferrer">${html}</a>`;
                        }

                        break;
                    }
                }
            }

            return html;
        })
        .join('');
}

function renderBlock(node: JSONContent): string {
    const content = node.content ?? [];

    switch (node.type) {
        case 'paragraph': {
            const html = renderInline(content);

            return html === '' ? '' : `<p>${html}</p>`;
        }
        case 'heading': {
            const level = Math.min(6, Math.max(1, Number(node.attrs?.level ?? 2)));

            return `<h${level}>${renderInline(content)}</h${level}>`;
        }
        case 'bulletList':
            return `<ul>${content.map(renderBlock).join('')}</ul>`;
        case 'orderedList':
            return `<ol>${content.map(renderBlock).join('')}</ol>`;
        case 'listItem':
            return `<li>${content.map(renderBlock).join('')}</li>`;
        case 'taskList':
            return `<ul data-type="taskList">${content.map(renderBlock).join('')}</ul>`;
        case 'taskItem': {
            const checked = Boolean(node.attrs?.checked);
            const body = content.map((child) => (child.type === 'paragraph' ? renderInline(child.content) : renderBlock(child))).join('');

            return `<li data-type="taskItem" data-checked="${checked}"><span class="sheet-task-mark">${checked ? '☑' : '☐'}</span> ${body}</li>`;
        }
        case 'blockquote':
            return `<blockquote>${content.map(renderBlock).join('')}</blockquote>`;
        case 'codeBlock':
            return `<pre><code>${escapeHtml(blocksToPlainText([node]))}</code></pre>`;
        case 'horizontalRule':
            return '<hr>';
        default:
            return renderInline(content) || content.map(renderBlock).join('');
    }
}

export function renderCellHtml(blocks: SheetCellBlocks): string {
    return normalizeCellBlocks(blocks).map(renderBlock).join('');
}
