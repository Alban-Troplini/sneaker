const labels: Record<string, string> = {
    admin: 'Amministratore',
    venditore: 'Venditore',
};

export function roleLabel(name: string): string {
    return labels[name] ?? name;
}
