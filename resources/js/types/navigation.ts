import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
    /** Page not built yet: shown in the nav but not clickable. */
    comingSoon?: boolean;
    /** Sub-pages without their own item that keep this one highlighted. */
    activeFor?: NonNullable<InertiaLinkProps['href']>[];
};
