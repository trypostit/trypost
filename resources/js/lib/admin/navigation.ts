import { IconUsers } from '@tabler/icons-vue';
import type { Component } from 'vue';

import { index as usersIndex } from '@/routes/admin/users';

interface AdminNavItem {
    name: string;
    title: string;
    href: string;
    icon: Component;
    exact?: boolean;
    exclude?: string[];
}

interface AdminNavGroup {
    key: string;
    label: string;
    items: AdminNavItem[];
}

export const ADMIN_NAV_GROUPS: AdminNavGroup[] = [
    {
        key: 'people',
        label: 'People',
        items: [
            {
                name: 'users',
                title: 'Users',
                href: usersIndex.url(),
                icon: IconUsers,
            },
        ],
    },
];
