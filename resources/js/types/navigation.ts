import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
};

/** Una categoria del menu, che si apre e si chiude. */
export type NavGroup<Item extends NavItem = NavItem> = {
    title: string;
    icon: LucideIcon;
    items: Item[];
};
