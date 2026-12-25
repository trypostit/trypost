<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import {
    IconAlertTriangle,
    IconCircleCheck,
    IconCopy,
    IconExternalLink,
    IconLoader2,
} from '@tabler/icons-vue';
import { trans } from 'laravel-vue-i18n';
import { computed, onMounted, onUnmounted, ref } from 'vue';

import ChannelChargeDialog from '@/components/app/billing/ChannelChargeDialog.vue';
import ConnectHelpMenu, {
    type ConnectHelpLink,
} from '@/components/app/channels/ConnectHelpMenu.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { Button } from '@/components/ui/button';
import { DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { useWorkspaceEcho } from '@/composables/app/echo/useWorkspaceEcho';
import dayjs from '@/dayjs';
import { filled, isString } from '@/lib/helpers';
import { connect as connectTelegram } from '@/routes/app/social/telegram';
import type { PendingChannelCharge } from '@/types/app/plan';

const props = defineProps<{
    reconnectId?: string;
}>();

const emit = defineEmits<{
    connected: [{ accountId: string | null; created: boolean }];
    cancel: [];
}>();

type Phase = 'loading' | 'ready' | 'expired' | 'error';

interface ConnectResponse {
    code: string;
    nonce: string;
    bot_username: string;
    bot_url: string | null;
    expires_at: string;
}

const BOT_PLACEHOLDER = '{bot}';

const HTTP_CONFLICT = 409;

const HELP_LINKS: readonly ConnectHelpLink[] = [
    {
        label: 'accounts.telegram.help.channel_admins',
        testId: 'telegram-connect-help-channel-admins',
        href: 'https://telegram.org/faq_channels#q-what-can-administrators-do',
    },
    {
        label: 'accounts.telegram.help.group_admins',
        testId: 'telegram-connect-help-group-admins',
        href: 'https://telegram.org/faq#q-can-i-assign-administrators',
    },
    {
        label: 'accounts.telegram.help.bot_privacy',
        testId: 'telegram-connect-help-bot-privacy',
        href: 'https://telegram.org/faq#q-if-i-add-a-bot-to-my-group-can-it-read-my-messages',
    },
];

const phase = ref<Phase>('loading');
const code = ref('');
const nonce = ref('');
const botUsername = ref('');
const botUrl = ref<string | null>(null);
const errorMessage = ref('');

interface ConnectErrorBody {
    message?: string;
    charge?: PendingChannelCharge;
}

const errorBody = (error: unknown): ConnectErrorBody => {
    const data = (error as { response?: { data?: unknown } })?.response?.data;

    if (!isString(data)) {
        return {};
    }

    try {
        return JSON.parse(data) as ConnectErrorBody;
    } catch {
        return {};
    }
};

const errorStatus = (error: unknown): number | undefined =>
    (error as { response?: { status?: number } })?.response?.status;

const httpConnect = useHttp<{ confirm_charge: boolean }, ConnectResponse>({
    confirm_charge: false,
});

const pendingCharge = ref<PendingChannelCharge | null>(null);

let expiryTimer: ReturnType<typeof setTimeout> | null = null;
let isUnmounted = false;

const clearExpiry = () => {
    if (expiryTimer !== null) {
        clearTimeout(expiryTimer);
        expiryTimer = null;
    }
};

useWorkspaceEcho<{ nonce: string; account_id: string | null; created: boolean }>(
    '.telegram.channel.connected',
    (payload) => {
        if (phase.value !== 'ready' || payload.nonce !== nonce.value) {
            return;
        }

        clearExpiry();
        nonce.value = '';
        emit('connected', {
            accountId: payload.account_id ?? null,
            created: Boolean(payload.created),
        });
    },
);

const CONNECT_ERROR_KEYS: Record<string, string> = {
    network_taken: 'accounts.telegram.network_taken',
    wrong_chat: 'accounts.telegram.wrong_chat',
    busy: 'accounts.telegram.busy',
    not_covered: 'accounts.telegram.not_covered',
    charge_refused: 'billing.channels.errors.charge_refused',
    past_due: 'billing.channels.errors.past_due',
};

const connectErrorKey = (reason: string): string => {
    if (reason in CONNECT_ERROR_KEYS) {
        return CONNECT_ERROR_KEYS[reason];
    }

    return 'accounts.telegram.error_generic';
};

useWorkspaceEcho<{ nonce: string; reason: string }>(
    '.telegram.connect.failed',
    (payload) => {
        if (phase.value !== 'ready' || payload.nonce !== nonce.value) {
            return;
        }

        phase.value = 'error';
        clearExpiry();
        errorMessage.value = trans(connectErrorKey(payload.reason));
    },
);

const start = async (withConfirmedCharge = false): Promise<void> => {
    phase.value = 'loading';
    errorMessage.value = '';
    code.value = '';
    pendingCharge.value = null;
    httpConnect.confirm_charge = withConfirmedCharge;

    try {
        const response = await httpConnect.post(
            connectTelegram.url(
                props.reconnectId
                    ? { query: { reconnect: props.reconnectId } }
                    : undefined,
            ),
        );
        if (isUnmounted) {
            return;
        }

        if (httpConnect.hasErrors) {
            showRefusal();

            return;
        }

        code.value = response.code;
        nonce.value = response.nonce;
        botUsername.value = response.bot_username;
        botUrl.value = response.bot_url;
        phase.value = 'ready';

        clearExpiry();
        expiryTimer = setTimeout(
            () => {
                if (phase.value === 'ready') {
                    phase.value = 'expired';
                }
            },
            Math.max(0, dayjs(response.expires_at).diff(dayjs())),
        );
    } catch (error) {
        const body = errorBody(error);

        if (errorStatus(error) === HTTP_CONFLICT && filled(body.charge)) {
            pendingCharge.value = body.charge;

            return;
        }

        phase.value = 'error';
        errorMessage.value = errorText(body.message);
    }
};

const errorText = (message: string | undefined): string => {
    if (filled(message)) {
        return message;
    }

    return trans('accounts.telegram.error_generic');
};

const showRefusal = (): void => {
    phase.value = 'error';
    errorMessage.value = errorText(httpConnect.errors.confirm_charge);
};

const regenerate = (): void => {
    start();
};

const confirmCharge = (): void => {
    start(true);
};

const cancelCharge = (): void => {
    pendingCharge.value = null;
    emit('cancel');
};

const command = computed(() => `/connect ${code.value}`);


const canRegenerate = computed(() =>
    ['ready', 'expired', 'error'].includes(phase.value),
);

const splitAroundBot = (text: string): [string, string] => {
    const [before, ...after] = text.split(BOT_PLACEHOLDER);

    return [before, after.join('')];
};

onMounted(regenerate);

onUnmounted(() => {
    isUnmounted = true;
    clearExpiry();
});
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col">
        <div class="min-h-0 flex-1 overflow-y-auto">
            <div
                class="mx-auto flex w-full max-w-[720px] flex-col gap-8 px-4 pt-2 pb-8 sm:px-6"
            >
                <header class="flex flex-col gap-2 text-center max-sm:px-10">
                    <DialogTitle
                        class="font-sans text-xl leading-tight font-medium text-foreground"
                    >
                        {{ $t('accounts.telegram.title') }}
                    </DialogTitle>
                    <DialogDescription class="text-sm text-muted-foreground">
                        {{ $t('accounts.telegram.description') }}
                    </DialogDescription>
                </header>

                <section
                    class="mx-auto flex w-full max-w-[500px] min-w-0 flex-col gap-4 rounded-xl border border-border bg-card p-6"
                    data-testid="telegram-connect-steps"
                >
                    <h3
                        class="flex items-center gap-2 text-lg leading-tight font-medium text-foreground"
                        data-testid="telegram-connect-steps-title"
                    >
                        <PlatformLogo
                            platform="telegram"
                            :size="16"
                            :title="null"
                            aria-hidden="true"
                        />
                        {{ $t('accounts.telegram.steps') }}
                    </h3>

                    <div
                        v-if="phase === 'loading'"
                        class="flex items-center justify-center py-8"
                        data-testid="telegram-connect-loading"
                    >
                        <IconLoader2
                            class="size-5 animate-spin text-muted-foreground"
                            aria-hidden="true"
                        />
                    </div>

                    <template v-else>
                        <ol v-if="code" class="flex flex-col gap-3">
                            <li
                                class="flex gap-3 text-sm leading-[21px] text-foreground"
                            >
                                <span
                                    class="flex size-5 shrink-0 items-center justify-center rounded-full border border-border-strong text-xs font-medium"
                                    aria-hidden="true"
                                    >1</span
                                >
                                <span class="min-w-0">
                                    {{
                                        splitAroundBot(
                                            $t('accounts.telegram.step_admin', {
                                                bot: BOT_PLACEHOLDER,
                                            }),
                                        )[0]
                                    }}<strong
                                        v-if="botUsername"
                                        class="font-medium"
                                        data-testid="telegram-connect-bot"
                                        >@{{ botUsername }}</strong
                                    >{{
                                        splitAroundBot(
                                            $t('accounts.telegram.step_admin', {
                                                bot: BOT_PLACEHOLDER,
                                            }),
                                        )[1]
                                    }}
                                    <a
                                        v-if="botUrl"
                                        :href="botUrl"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-1 text-primary-text underline underline-offset-2 hover:text-primary-text-hover"
                                        data-testid="telegram-connect-open-bot"
                                    >
                                        {{ $t('accounts.telegram.open_bot') }}
                                        <IconExternalLink
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </a>
                                </span>
                            </li>
                            <li
                                class="flex gap-3 text-sm leading-[21px] text-foreground"
                            >
                                <span
                                    class="flex size-5 shrink-0 items-center justify-center rounded-full border border-border-strong text-xs font-medium"
                                    aria-hidden="true"
                                    >2</span
                                >
                                <div class="flex min-w-0 flex-1 flex-col gap-2">
                                    <span>{{
                                        $t('accounts.telegram.step_command')
                                    }}</span>
                                    <div
                                        class="flex min-w-0 items-center gap-2 rounded-lg border border-border bg-muted p-1.5 ps-3"
                                    >
                                        <code
                                            class="min-w-0 flex-1 overflow-x-auto py-1 font-mono text-xs leading-5 whitespace-nowrap text-foreground select-all"
                                            data-testid="telegram-connect-command"
                                            >{{ command }}</code
                                        >
                                        <Button
                                            v-slot="{ copied }"
                                            :copy="command"
                                            variant="outline"
                                            size="sm"
                                            class="shrink-0"
                                            :aria-label="
                                                $t(
                                                    'accounts.telegram.copy_command',
                                                )
                                            "
                                            :disabled="phase !== 'ready'"
                                            data-testid="telegram-connect-copy"
                                        >
                                            <span
                                                v-if="copied"
                                                class="flex items-center gap-1 text-success-text"
                                                role="status"
                                                data-testid="telegram-connect-copied"
                                            >
                                                <IconCircleCheck
                                                    class="size-4"
                                                    aria-hidden="true"
                                                />
                                                {{ $t('common.actions.copied') }}
                                            </span>
                                            <template v-else>
                                                <IconCopy
                                                    class="size-4"
                                                    aria-hidden="true"
                                                />
                                                {{ $t('common.actions.copy') }}
                                            </template>
                                        </Button>
                                    </div>
                                </div>
                            </li>
                        </ol>

                        <div
                            :class="code ? 'border-t border-border pt-4' : ''"
                            aria-live="polite"
                        >
                            <p
                                v-if="phase === 'ready'"
                                class="flex items-center gap-2 text-sm text-muted-foreground"
                                data-testid="telegram-connect-waiting"
                            >
                                <IconLoader2
                                    class="size-4 shrink-0 animate-spin"
                                    aria-hidden="true"
                                />
                                {{ $t('accounts.telegram.waiting') }}
                            </p>
                            <p
                                v-else-if="phase === 'expired'"
                                class="flex items-start gap-2 rounded-lg border border-warning/30 bg-warning/10 p-3 text-sm text-foreground"
                                data-testid="telegram-connect-expired"
                            >
                                <IconAlertTriangle
                                    class="mt-0.5 size-4 shrink-0 text-warning"
                                    aria-hidden="true"
                                />
                                {{ $t('accounts.telegram.expired') }}
                            </p>
                            <p
                                v-else
                                class="flex items-start gap-2 rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive-text"
                                role="alert"
                                data-testid="telegram-connect-error"
                            >
                                <IconAlertTriangle
                                    class="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ errorMessage }}
                            </p>
                        </div>
                    </template>
                </section>
            </div>
        </div>

        <footer
            class="flex shrink-0 items-center justify-between gap-3 border-t border-border px-4 py-4 sm:px-6"
        >
            <ConnectHelpMenu
                :links="HELP_LINKS"
                test-id="telegram-connect-help"
            />
            <Button
                v-if="canRegenerate"
                size="lg"
                :variant="phase === 'ready' ? 'outline' : 'default'"
                data-testid="telegram-connect-regenerate"
                @click="regenerate"
            >
                {{ $t('accounts.telegram.new_command') }}
            </Button>
        </footer>

        <ChannelChargeDialog
            :charge="pendingCharge"
            :processing="httpConnect.processing"
            @confirm="confirmCharge"
            @cancel="cancelCharge"
        />
    </div>
</template>
