const keys = new Map<string, CryptoKey>();
const pending = new Map<string, CryptoKey>();

function cacheKey(userId: number, meetingId: number): string {
    return `${userId}:${meetingId}`;
}

function pendingKey(userId: number, ciphertext: string): string {
    return `${userId}:${ciphertext}`;
}

export function setDek(userId: number, meetingId: number, key: CryptoKey): void {
    keys.set(cacheKey(userId, meetingId), key);
}

export function getDek(userId: number, meetingId: number): CryptoKey | null {
    return keys.get(cacheKey(userId, meetingId)) ?? null;
}

export function clearDek(userId: number, meetingId: number): void {
    keys.delete(cacheKey(userId, meetingId));
}

export function clearAllDeks(): void {
    keys.clear();
    pending.clear();
}

export function setPendingDek(userId: number, ciphertext: string, key: CryptoKey): void {
    pending.set(pendingKey(userId, ciphertext), key);
}

export function takePendingDek(userId: number, ciphertext: string): CryptoKey | null {
    const key = pending.get(pendingKey(userId, ciphertext)) ?? null;

    if (key) {
        pending.delete(pendingKey(userId, ciphertext));
    }

    return key;
}

export function clearPendingDek(userId: number, ciphertext: string): void {
    pending.delete(pendingKey(userId, ciphertext));
}
