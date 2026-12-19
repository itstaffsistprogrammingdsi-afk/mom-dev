const ROMAN_MONTHS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
const GENERATED_NUMBER_PATTERN = /^(\d{2})\/([IVX]+)\/([A-Za-z]+)\/(\d{4})$/;

export function divisionNumberInitials(name?: string | null): string {
    const words = (name ?? '')
        .trim()
        .split(/\s+/)
        .filter((word) => /[A-Za-z]/.test(word));
    const initials = words.map((word) => word.charAt(0).toUpperCase()).join('');

    return initials || 'UMUM';
}

export function isGeneratedMeetingNumber(value?: string | null): boolean {
    return GENERATED_NUMBER_PATTERN.test((value ?? '').trim());
}

export function replaceMeetingNumberDivision(value: string, divisionName?: string | null): string {
    const match = value.trim().match(GENERATED_NUMBER_PATTERN);

    if (!match) {
        return value;
    }

    return `${match[1]}/${match[2]}/${divisionNumberInitials(divisionName)}/${match[4]}`;
}

export function generateMeetingNumber(dateValue: string | null | undefined, divisionName?: string | null): string {
    const dateParts = (dateValue ?? '').trim().match(/^(\d{4})-(\d{2})-(\d{2})/);
    let year: string;
    let month: number;
    let day: string;

    if (dateParts) {
        year = dateParts[1];
        month = Number(dateParts[2]);
        day = dateParts[3];
    } else {
        const now = new Date();
        year = String(now.getFullYear());
        month = now.getMonth() + 1;
        day = String(now.getDate()).padStart(2, '0');
    }

    if (month < 1 || month > 12) {
        const now = new Date();
        year = String(now.getFullYear());
        month = now.getMonth() + 1;
        day = String(now.getDate()).padStart(2, '0');
    }

    return `${day}/${ROMAN_MONTHS[month - 1]}/${divisionNumberInitials(divisionName)}/${year}`;
}

export function resolveNotetakerDivisionName(options: {
    notetakerName: string;
    users: readonly { name: string; division_id?: number | null; division_name?: string | null }[];
    divisions: readonly { id: number; name: string }[];
    creatorDivisionName?: string | null;
    meetingDivisionName?: string | null;
}): string | null {
    const normalized = options.notetakerName.trim().toLowerCase();

    if (normalized !== '') {
        const matched = options.users.find((candidate) => candidate.name.trim().toLowerCase() === normalized);

        if (matched?.division_name) {
            return matched.division_name;
        }

        if (matched?.division_id) {
            const division = options.divisions.find((candidate) => candidate.id === matched.division_id);

            if (division) {
                return division.name;
            }
        }
    }

    if (options.creatorDivisionName) {
        return options.creatorDivisionName;
    }

    if (options.meetingDivisionName) {
        return options.meetingDivisionName;
    }

    return null;
}
