<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { IconLogout, IconUser } from '@tabler/icons-vue';
import { computed } from 'vue';

import { Avatar } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useLogout } from '@/composables/app/useLogout';
import { logout } from '@/routes';
import { edit as profileEdit } from '@/routes/app/profile';
import type { SharedData, User } from '@/types';

const page = usePage<SharedData>();
const user = computed((): User => page.props.auth.user);

const { clearSession } = useLogout();
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <button
                type="button"
                :aria-label="user.name"
                class="flex size-8 shrink-0 cursor-pointer items-center justify-center overflow-hidden rounded-lg border border-border bg-card text-foreground transition-control hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring data-[state=open]:bg-accent"
                data-testid="welcome-account-menu"
            >
                <Avatar
                    :src="user.photo_url"
                    :name="user.name"
                    class="size-full rounded-none"
                    fallback-class="bg-transparent text-xs font-semibold"
                />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent
            align="end"
            class="w-64"
            data-testid="welcome-account-menu-content"
        >
            <div class="grid min-w-0 gap-0.5 px-2 py-1.5">
                <span class="truncate text-sm font-semibold text-foreground">
                    {{ user.name }}
                </span>
                <span
                    class="truncate text-xs text-muted-foreground"
                    data-testid="welcome-account-email"
                >
                    {{ user.email }}
                </span>
            </div>
            <DropdownMenuSeparator />
            <DropdownMenuItem as-child>
                <Link
                    :href="profileEdit.url()"
                    class="block w-full cursor-pointer"
                    data-testid="welcome-account-profile"
                >
                    <IconUser class="size-4" />
                    {{ $t('settings.sidebar.items.profile') }}
                </Link>
            </DropdownMenuItem>
            <DropdownMenuItem as-child>
                <Link
                    :href="logout()"
                    as="button"
                    class="block w-full cursor-pointer"
                    data-testid="welcome-account-logout"
                    @click="clearSession"
                >
                    <IconLogout class="size-4" />
                    {{ $t('sidebar.log_out') }}
                </Link>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
