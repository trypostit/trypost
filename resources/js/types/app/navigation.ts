import type { NavItem } from '@/types';

export interface MainNavItem extends Omit<NavItem, 'title'> {
    titleKey: string;
}
