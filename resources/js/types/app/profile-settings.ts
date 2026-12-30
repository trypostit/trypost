import type { PasswordRequirement } from '@/components/app/auth/PasswordRequirements.vue';
import type { ConnectedAccount } from '@/components/app/settings/profile/ProfileLoginSettings.vue';
import type { ActiveSession } from '@/types/session';

export interface ProfileSettings {
    mustVerifyEmail: boolean;
    hasPassword: boolean;
    passwordRequirements: PasswordRequirement[];
    connectedAccounts: ConnectedAccount[];
    sessions: ActiveSession[];
    balanceLostWithAccount: string | null;
    tab: string;
}
