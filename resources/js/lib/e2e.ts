import type { JSONContent } from '@tiptap/core';

export const E2E_VERSION = 1;
export const E2E_KDF_ITERATIONS = 310_000;
export const E2E_PASSWORD_MIN_LENGTH = 12;

const SALT_BYTES = 16;
const NONCE_BYTES = 12;
const WRAPPED_KEY_BYTES = 60;

export interface E2eWrapper {
    __mom_e2e: 1;
    v: 1;
    nonce: string;
    ciphertext: string;
}

export interface E2eKeyMaterial {
    wrapped_key: string;
    kdf_salt: string;
    kdf_iterations: number;
    version: number;
}

export interface E2eDraft {
    enabled: boolean;
    password: string;
    confirm: string;
}

export function isCryptoAvailable(): boolean {
    return typeof crypto !== 'undefined' && typeof crypto.subtle !== 'undefined' && typeof crypto.subtle.deriveKey === 'function';
}

export function isE2eWrapper(value: unknown): value is E2eWrapper {
    if (!value || typeof value !== 'object') {
        return false;
    }

    const wrapper = value as Record<string, unknown>;

    return wrapper.__mom_e2e === 1 && wrapper.v === 1 && typeof wrapper.nonce === 'string' && typeof wrapper.ciphertext === 'string';
}

export async function createEncryption(password: string): Promise<{ dek: CryptoKey; material: E2eKeyMaterial }> {
    ensureCrypto();

    const dek = await crypto.subtle.generateKey(
        { name: 'AES-GCM', length: 256 },
        true,
        ['encrypt', 'decrypt', 'wrapKey'],
    );

    return {
        dek,
        material: await rewrapDek(dek, password),
    };
}

export async function rewrapDek(dek: CryptoKey, password: string): Promise<E2eKeyMaterial> {
    ensureCrypto();
    assertPassword(password);

    const salt = crypto.getRandomValues(new Uint8Array(SALT_BYTES));
    const kek = await deriveKek(password, salt, E2E_KDF_ITERATIONS);
    const iv = crypto.getRandomValues(new Uint8Array(NONCE_BYTES));
    const wrapped = new Uint8Array(await crypto.subtle.wrapKey('raw', dek, kek, { name: 'AES-GCM', iv }));

    if (wrapped.length !== WRAPPED_KEY_BYTES - NONCE_BYTES) {
        throw new Error('Unexpected wrapped key length.');
    }

    return {
        wrapped_key: bytesToBase64(concatBytes(iv, wrapped)),
        kdf_salt: bytesToBase64(salt),
        kdf_iterations: E2E_KDF_ITERATIONS,
        version: E2E_VERSION,
    };
}

export async function unwrapDek(material: E2eKeyMaterial, password: string): Promise<CryptoKey> {
    ensureCrypto();
    assertPassword(password);

    const blob = base64ToBytes(material.wrapped_key);

    if (blob.length !== WRAPPED_KEY_BYTES) {
        throw new Error('Invalid wrapped key.');
    }

    if (material.version !== E2E_VERSION) {
        throw new Error('Unsupported encryption version.');
    }

    const iv = blob.slice(0, NONCE_BYTES);
    const wrapped = blob.slice(NONCE_BYTES);
    const kek = await deriveKek(password, base64ToBytes(material.kdf_salt), material.kdf_iterations);

    return crypto.subtle.unwrapKey(
        'raw',
        wrapped,
        kek,
        { name: 'AES-GCM', iv },
        { name: 'AES-GCM', length: 256 },
        true,
        ['encrypt', 'decrypt', 'wrapKey'],
    );
}

export async function encryptContent(dek: CryptoKey, content: JSONContent): Promise<E2eWrapper> {
    ensureCrypto();

    const iv = crypto.getRandomValues(new Uint8Array(NONCE_BYTES));
    const plaintext = new TextEncoder().encode(JSON.stringify(content));
    const ciphertext = new Uint8Array(await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, dek, plaintext));

    return {
        __mom_e2e: 1,
        v: 1,
        nonce: bytesToBase64(iv),
        ciphertext: bytesToBase64(ciphertext),
    };
}

export async function decryptContent(dek: CryptoKey, wrapper: E2eWrapper): Promise<JSONContent> {
    ensureCrypto();

    if (!isE2eWrapper(wrapper)) {
        throw new Error('Invalid encrypted payload.');
    }

    const iv = base64ToBytes(wrapper.nonce);
    const ciphertext = base64ToBytes(wrapper.ciphertext);

    if (iv.length !== NONCE_BYTES || ciphertext.length < 16) {
        throw new Error('Invalid encrypted payload.');
    }

    const plaintext = new Uint8Array(await crypto.subtle.decrypt({ name: 'AES-GCM', iv }, dek, ciphertext));

    return JSON.parse(new TextDecoder().decode(plaintext)) as JSONContent;
}

export async function notifyEncryptionUnlocked(meetingId: number): Promise<void> {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

    try {
        await fetch(route('meetings.encryption.unlock', meetingId), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
    } catch {
        // Audit failure must never block the local unlock flow.
    }
}

async function deriveKek(password: string, salt: Uint8Array, iterations: number): Promise<CryptoKey> {
    const base = await crypto.subtle.importKey(
        'raw',
        new TextEncoder().encode(password),
        'PBKDF2',
        false,
        ['deriveKey'],
    );

    return crypto.subtle.deriveKey(
        { name: 'PBKDF2', salt, iterations, hash: 'SHA-256' },
        base,
        { name: 'AES-GCM', length: 256 },
        false,
        ['wrapKey', 'unwrapKey'],
    );
}

function assertPassword(password: string): void {
    if (password.length < E2E_PASSWORD_MIN_LENGTH) {
        throw new Error('Password is too short.');
    }
}

function ensureCrypto(): void {
    if (!isCryptoAvailable()) {
        throw new Error('Web Crypto is not available in this browser.');
    }
}

function concatBytes(first: Uint8Array, second: Uint8Array): Uint8Array {
    const merged = new Uint8Array(first.length + second.length);
    merged.set(first);
    merged.set(second, first.length);

    return merged;
}

function bytesToBase64(bytes: Uint8Array): string {
    let binary = '';

    for (const byte of bytes) {
        binary += String.fromCharCode(byte);
    }

    return btoa(binary);
}

function base64ToBytes(value: string): Uint8Array {
    const binary = atob(value);

    return Uint8Array.from(binary, (character) => character.charCodeAt(0));
}
