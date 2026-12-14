export function divisionAbbreviation(name: string, explicit?: string | null): string {
    const provided = explicit?.trim();

    if (provided) {
        return provided;
    }

    const cleaned = name.trim();

    if (cleaned === '') {
        return '';
    }

    const words = cleaned
        .replace(/&/g, ' ')
        .split(/[\s/\\-]+/)
        .filter((word) => word !== '');

    const acronyms = words.filter((word) => /^[A-Z0-9]{2,4}$/.test(word));

    if (acronyms.length === 1) {
        return acronyms[0];
    }

    if (words.length > 1) {
        return words
            .map((word) => word[0])
            .join('')
            .toUpperCase()
            .slice(0, 4);
    }

    const word = words[0] ?? cleaned;

    return word.length <= 4 ? word.toUpperCase() : word.slice(0, 3).toUpperCase();
}
