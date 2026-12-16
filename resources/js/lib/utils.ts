import type { InertiaLinkProps } from '@inertiajs/vue3';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(href: NonNullable<InertiaLinkProps['href']>) {
    return typeof href === 'string' ? href : href?.url;
}

export function normalizeScore(value: unknown): string {
    const input = String(value ?? '')
        .trim()
        .replace(',', '.');

    if (
        !input ||
        !/^\d{1,3}(?:\.\d{1,2})?$/.test(input) ||
        Number(input) > 100
    ) {
        return input;
    }

    return String(Number(input));
}
