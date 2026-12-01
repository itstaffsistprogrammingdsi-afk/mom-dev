const DICEBEAR_THUMBS = 'https://api.dicebear.com/9.x/thumbs/svg';

const PALETTE = 'b6e3f4,c0aede,d1d4f9,ffd5dc,ffdfbf';

interface AvatarUser {
    id: number | string;
    avatar?: string | null;
}

/**
 * Foto profil asli (mis. dari Google) dipakai lebih dulu. Jika belum ada,
 * avatar dibuat otomatis dan deterministik dari id user agar tidak mengirim
 * data pribadi ke layanan pihak ketiga.
 */
export function userAvatarUrl(user: AvatarUser): string {
    if (user.avatar) {
        return user.avatar;
    }

    const params = new URLSearchParams({
        seed: String(user.id),
        backgroundColor: PALETTE,
    });

    return `${DICEBEAR_THUMBS}?${params.toString()}`;
}
