<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { LogOut, Settings, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import { isAdminRole } from '@/lib/adminUsers';
import { useNavTarget } from '@/lib/navigation';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import type { User } from '@/types';

type Props = {
    user: User;
};

const handleLogout = () => {
    router.flushAll();
};

const props = defineProps<Props>();

const navTarget = useNavTarget();
const settingsTarget = computed(() => navTarget(edit()));

/** The superadmin's way into /admin from the user area; hidden inside the admin area. */
const page = usePage();
const adminTarget = computed(() => navTarget('/admin'));
const showAdminLink = computed(
    () => isAdminRole(props.user.role) && !page.url.startsWith('/admin'),
);
</script>

<template>
    <DropdownMenuLabel class="p-0 font-normal">
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup>
        <DropdownMenuItem
            v-if="showAdminLink && adminTarget.available"
            :as-child="true"
        >
            <Link
                class="block w-full cursor-pointer"
                :href="adminTarget.href"
                data-test="admin-area-menu-link"
            >
                <ShieldCheck class="mr-2 h-4 w-4" />
                Admin area
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="!settingsTarget.available" disabled>
            <Settings class="mr-2 h-4 w-4" />
            Settings
        </DropdownMenuItem>
        <DropdownMenuItem v-else :as-child="true">
            <Link
                class="block w-full cursor-pointer"
                :href="settingsTarget.href"
                prefetch
            >
                <Settings class="mr-2 h-4 w-4" />
                Settings
            </Link>
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <Link
            class="block w-full cursor-pointer"
            :href="logout()"
            @click="handleLogout"
            as="button"
            data-test="logout-button"
        >
            <LogOut class="mr-2 h-4 w-4" />
            Log out
        </Link>
    </DropdownMenuItem>
</template>
