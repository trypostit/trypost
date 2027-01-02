<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { IconLogout } from '@tabler/icons-vue';

import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { clearSession } from '@/lib/app/clearSession';
import { logout } from '@/routes';

const page = usePage();

const clearUserSession = (): void => {
    clearSession(page.props.auth.user.id);
};
</script>

<template>
    <DropdownMenuItem as-child>
        <Link
            :href="logout()"
            as="button"
            class="block w-full cursor-pointer"
            data-testid="logout-button"
            @click="clearUserSession"
        >
            <IconLogout class="size-4" />
            {{ $t('sidebar.log_out') }}
        </Link>
    </DropdownMenuItem>
</template>
