export function can(permissions: string[] | undefined, key: string): boolean {
    return permissions?.includes(key) ?? false;
}
