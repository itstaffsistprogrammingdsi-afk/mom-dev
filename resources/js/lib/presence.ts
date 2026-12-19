export interface PresenceUser {
    user_id: number;
    name: string;
    avatar?: string | null;
    initials: string;
    status: 'viewing' | 'editing';
    section?: string | null;
    context?: Record<string, unknown>;
    last_seen_at?: string | null;
    is_self: boolean;
}

function csrfToken(): string {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

export function createClientId(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return `client-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;
}

export async function fetchPresence(ids: number[]): Promise<Record<string, PresenceUser[]>> {
    if (ids.length === 0) {
        return {};
    }

    const params = new URLSearchParams();
    ids.forEach((id) => params.append('ids[]', String(id)));

    try {
        const response = await fetch(`/notulen/presence?${params.toString()}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            return {};
        }

        const payload = (await response.json()) as { presence?: Record<string, PresenceUser[]> };

        return payload.presence ?? {};
    } catch {
        return {};
    }
}

export async function heartbeatPresence(
    meetingId: number,
    clientId: string,
    payload: { status: 'viewing' | 'editing'; section?: string | null; context?: Record<string, unknown> },
): Promise<PresenceUser[]> {
    try {
        const response = await fetch(`/notulen/${meetingId}/presence`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ client_id: clientId, ...payload }),
        });

        if (!response.ok) {
            return [];
        }

        const data = (await response.json()) as { presence?: PresenceUser[] };

        return data.presence ?? [];
    } catch {
        return [];
    }
}

export function leavePresence(meetingId: number, clientId: string): void {
    try {
        void fetch(`/notulen/${meetingId}/presence`, {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ client_id: clientId }),
            keepalive: true,
        }).catch(() => undefined);
    } catch {
        // Ignore unload failures.
    }
}
