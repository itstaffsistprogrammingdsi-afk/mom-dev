import assert from 'node:assert/strict';
import test from 'node:test';

import {
    createEncryption,
    decryptContent,
    encryptContent,
    rewrapDek,
    unwrapDek,
} from '../resources/js/lib/e2e.ts';
import { sanitizeE2eContent } from '../resources/js/lib/tiptap.ts';

const content = {
    type: 'doc',
    content: [
        {
            type: 'paragraph',
            content: [{ type: 'text', text: 'Rahasia akuisisi' }],
        },
    ],
};

test('encrypt/decrypt round trip', async () => {
    const { dek, material } = await createEncryption('password-yang-panjang');
    const wrapper = await encryptContent(dek, content);

    assert.equal(wrapper.__mom_e2e, 1);
    assert.equal(wrapper.v, 1);
    assert.equal(JSON.stringify(wrapper).includes('Rahasia akuisisi'), false);

    const opened = await unwrapDek(material, 'password-yang-panjang');
    assert.deepEqual(await decryptContent(opened, wrapper), content);
});

test('wrong password cannot unwrap the data key', async () => {
    const { material } = await createEncryption('password-yang-panjang');

    await assert.rejects(() => unwrapDek(material, 'password-yang-salah'));
});

test('tampered ciphertext fails authentication', async () => {
    const { dek, material } = await createEncryption('password-yang-panjang');
    const wrapper = await encryptContent(dek, content);
    const bytes = Buffer.from(wrapper.ciphertext, 'base64');
    bytes[0] ^= 0xff;
    const tampered = { ...wrapper, ciphertext: bytes.toString('base64') };

    const opened = await unwrapDek(material, 'password-yang-panjang');

    await assert.rejects(() => decryptContent(opened, tampered));
});

test('password change keeps the same data key working', async () => {
    const { dek, material } = await createEncryption('password-lama-panjang');
    const wrapper = await encryptContent(dek, content);
    const rewrapped = await rewrapDek(dek, 'password-baru-panjang');

    await assert.rejects(() => unwrapDek(rewrapped, 'password-lama-panjang'));

    const opened = await unwrapDek(rewrapped, 'password-baru-panjang');
    assert.deepEqual(await decryptContent(opened, wrapper), content);
    assert.notEqual(material.wrapped_key, rewrapped.wrapped_key);
});

test('sanitizer removes javascript links', () => {
    const sanitized = sanitizeE2eContent({
        type: 'doc',
        content: [{
            type: 'paragraph',
            content: [{
                type: 'text',
                text: 'Klik',
                marks: [{ type: 'link', attrs: { href: 'javascript:alert(1)' } }],
            }],
        }],
    });

    assert.equal(sanitized.content?.[0]?.content?.[0]?.marks, undefined);
});

test('sanitizer keeps safe links and drops external images', () => {
    const sanitized = sanitizeE2eContent({
        type: 'doc',
        content: [
            {
                type: 'paragraph',
                content: [{
                    type: 'text',
                    text: 'Situs',
                    marks: [{ type: 'link', attrs: { href: 'https://example.com' } }],
                }],
            },
            { type: 'image', attrs: { src: 'https://evil.example/x.png', alt: 'x' } },
            { type: 'image', attrs: { src: '/company-logo.png', alt: 'logo' } },
            { type: 'script', attrs: { src: 'https://evil.example/x.js' } },
        ],
    });

    const nodes = sanitized.content ?? [];
    assert.equal(nodes[0]?.content?.[0]?.marks?.[0]?.attrs?.href, 'https://example.com');
    assert.equal(nodes.some((node) => node.type === 'image' && node.attrs?.src === 'https://evil.example/x.png'), false);
    assert.equal(nodes.some((node) => node.type === 'image' && node.attrs?.src === '/company-logo.png'), true);
    assert.equal(nodes.some((node) => node.type === 'script'), false);
});

test('sanitizer rejects backslash path bypass for links and images', () => {
    const sanitized = sanitizeE2eContent({
        type: 'doc',
        content: [
            {
                type: 'paragraph',
                content: [{
                    type: 'text',
                    text: 'Klik',
                    marks: [{ type: 'link', attrs: { href: '/\\evil.example/phish' } }],
                }],
            },
            { type: 'image', attrs: { src: '/\\evil.example/track.png', alt: 'x' } },
        ],
    });

    assert.equal(sanitized.content?.[0]?.content?.[0]?.marks, undefined);
    assert.equal(sanitized.content?.some((node) => node.type === 'image'), false);
});

test('sanitizer preserves table widths and mention attributes', () => {
    const sanitized = sanitizeE2eContent({
        type: 'doc',
        content: [{
            type: 'table',
            content: [{
                type: 'tableRow',
                content: [{
                    type: 'tableCell',
                    attrs: { colwidth: [180], malicious: 'x' },
                    content: [{
                        type: 'paragraph',
                        content: [{
                            type: 'mention',
                            attrs: { id: 7, label: 'Budi', type: 'person', responseHours: '24' },
                        }],
                    }],
                }],
            }],
        }],
    });

    const cell = sanitized.content?.[0]?.content?.[0]?.content?.[0];
    const mention = cell?.content?.[0]?.content?.[0];

    assert.deepEqual(cell?.attrs?.colwidth, [180]);
    assert.equal(cell?.attrs?.malicious, undefined);
    assert.deepEqual(mention?.attrs, { id: 7, label: 'Budi', type: 'person', responseHours: '24' });
});
