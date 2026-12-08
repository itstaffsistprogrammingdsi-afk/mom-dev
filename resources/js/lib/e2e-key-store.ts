const keys = new Map<string, CryptoKey>();

function cacheKey(userId: number, meetingId: number): string {
    return `${userId}:${meetingId}`;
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
}
