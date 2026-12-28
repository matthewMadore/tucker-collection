export type UseInitialsReturn = {
    getInitials: (fullName?: string) => string;
};

function getInitial(name: string): string {
    return Array.from(name)[0] ?? '';
}

export function getInitials(fullName?: string): string {
    if (!fullName) {
        return '';
    }

    const names = fullName.trim().split(/\s+/u).filter(Boolean);
    const first = names[0];

    if (first === undefined) {
        return '';
    }

    const last = names.length > 1 ? names[names.length - 1] : undefined;

    return `${getInitial(first)}${last === undefined ? '' : getInitial(last)}`.toUpperCase();
}

export function useInitials(): UseInitialsReturn {
    return { getInitials };
}
