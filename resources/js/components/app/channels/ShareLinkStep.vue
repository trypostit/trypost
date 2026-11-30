<script setup lang="ts">
import { Link, useHttp, usePage } from '@inertiajs/vue3';
import {
    IconBrandWhatsapp,
    IconCheck,
    IconCopy,
    IconMail,
    IconShare,
} from '@tabler/icons-vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import date from '@/date';
import { filled } from '@/lib/helpers';
import { copyToClipboard } from '@/lib/utils';
import {
    index as shareLinksIndex,
    store as storeShareLink,
} from '@/routes/app/share-links';
import { store as sendShareLinkEmail } from '@/routes/app/share-links/email';
import type { Auth } from '@/types';
import {
    SHARE_LINK_EXPIRY_OPTIONS,
    type ShareLink,
} from '@/types/app/share-link';

const COPIED_RESET_DELAY_MS = 2000;

const page = usePage();
const workspaceName = computed((): string => {
    const workspace = (page.props.auth as Auth).currentWorkspace;

    if (filled(workspace)) {
        return workspace.name;
    }

    return '';
});
const canShareNatively = typeof navigator.share === 'function';

const createForm = useHttp<{ label: string; expires_in: string }, ShareLink>({
    label: '',
    expires_in: String(SHARE_LINK_EXPIRY_OPTIONS[0]),
});
const emailForm = useHttp<{ email: string }, null>({ email: '' });

const link = ref<ShareLink | null>(null);
const copied = ref(false);
const writingEmail = ref(false);
const sentTo = ref('');

let copiedTimer: ReturnType<typeof setTimeout> | null = null;

const linkUrl = computed((): string => {
    const url = link.value?.url;

    if (filled(url)) {
        return url;
    }

    return '';
});
const whatsappUrl = computed(
    () =>
        `https://wa.me/?text=${encodeURIComponent(
            trans('share_links.generate.whatsapp_text', {
                workspace: workspaceName.value,
                url: linkUrl.value,
            }),
        )}`,
);
const hasSentEmail = computed(() => filled(sentTo.value));

const expiryLabel = (seconds: number): string =>
    trans(`share_links.generate.expiry_options.${seconds}`);

const readyDescription = (
    t: (key: string, replacements: Record<string, string>) => string,
): string =>
    t('share_links.generate.ready_description', {
        date: date.formatDateTime(link.value?.expires_at),
    });

const createLink = async (): Promise<void> => {
    const created = await createForm
        .post(storeShareLink.url())
        .catch(() => null);

    if (filled(created)) {
        link.value = created;
    }
};

const copyLink = async (): Promise<void> => {
    const didCopy = await copyToClipboard(linkUrl.value, undefined, {
        showSuccessToast: false,
    });

    if (!didCopy) {
        return;
    }

    copied.value = true;

    if (copiedTimer !== null) {
        clearTimeout(copiedTimer);
    }

    copiedTimer = setTimeout(() => {
        copied.value = false;
    }, COPIED_RESET_DELAY_MS);
};

const shareNatively = async (): Promise<void> => {
    await navigator
        .share({
            title: trans('share_links.page.title'),
            url: linkUrl.value,
        })
        .catch(() => undefined);
};

const startEmail = (): void => {
    writingEmail.value = true;
    sentTo.value = '';
};

const sendEmail = async (): Promise<void> => {
    const shareLink = link.value;

    if (!filled(shareLink)) {
        return;
    }

    const email = emailForm.email;
    const sent = await emailForm
        .post(sendShareLinkEmail.url(shareLink.id))
        .then(() => true)
        .catch(() => false);

    if (!sent) {
        return;
    }

    sentTo.value = email;
    emailForm.reset();
    writingEmail.value = false;
};
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col">
        <div class="min-h-0 flex-1 overflow-y-auto">
            <div
                class="mx-auto flex w-full max-w-[500px] flex-col gap-6 px-4 pt-2 pb-8 sm:px-6"
                data-testid="share-link-step"
            >
                <header class="flex flex-col gap-2 text-center max-sm:px-10">
                    <DialogTitle
                        class="font-sans text-xl leading-tight font-medium text-foreground"
                    >
                        <template v-if="link">
                            {{ $t('share_links.generate.ready_title') }}
                        </template>
                        <template v-else>
                            {{ $t('share_links.generate.title') }}
                        </template>
                    </DialogTitle>
                    <DialogDescription class="text-sm text-muted-foreground">
                        <template v-if="link">
                            {{ readyDescription($t) }}
                        </template>
                        <template v-else>
                            {{ $t('share_links.generate.description') }}
                        </template>
                    </DialogDescription>
                </header>

                <form
                    v-if="!link"
                    class="flex flex-col gap-4 rounded-xl border border-border bg-card p-6"
                    @submit.prevent="createLink"
                >
                    <div class="flex flex-col gap-2">
                        <Label for="share-link-label">
                            {{ $t('share_links.generate.label') }}
                        </Label>
                        <Input
                            id="share-link-label"
                            v-model="createForm.label"
                            data-testid="share-link-label"
                        />
                        <p class="text-xs text-muted-foreground">
                            {{ $t('share_links.generate.label_hint') }}
                        </p>
                        <InputError :message="createForm.errors.label" />
                    </div>

                    <div class="flex flex-col gap-2">
                        <Label for="share-link-expiry">
                            {{ $t('share_links.generate.expiry') }}
                        </Label>
                        <Select v-model="createForm.expires_in">
                            <SelectTrigger
                                id="share-link-expiry"
                                class="w-full"
                                data-testid="share-link-expiry"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="seconds in SHARE_LINK_EXPIRY_OPTIONS"
                                    :key="seconds"
                                    :value="String(seconds)"
                                    :data-testid="`share-link-expiry-${seconds}`"
                                >
                                    {{ expiryLabel(seconds) }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="createForm.errors.expires_in" />
                    </div>

                    <Button
                        type="submit"
                        size="lg"
                        :loading="createForm.processing"
                        data-testid="share-link-create"
                    >
                        {{ $t('share_links.generate.submit') }}
                    </Button>
                </form>

                <section
                    v-else
                    class="flex flex-col gap-4 rounded-xl border border-border bg-card p-6"
                    data-testid="share-link-result"
                >
                    <div class="flex items-center gap-2">
                        <Input
                            :model-value="linkUrl"
                            readonly
                            class="min-w-0 flex-1"
                            data-testid="share-link-url"
                        />
                        <Button data-testid="share-link-copy" @click="copyLink">
                            <IconCheck v-if="copied" class="size-4" />
                            <IconCopy v-else class="size-4" />
                            <template v-if="copied">
                                {{ $t('share_links.generate.copied') }}
                            </template>
                            <template v-else>
                                {{ $t('share_links.generate.copy') }}
                            </template>
                        </Button>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-if="canShareNatively"
                            variant="outline"
                            data-testid="share-link-native"
                            @click="shareNatively"
                        >
                            <IconShare class="size-4" />
                            {{ $t('share_links.generate.share') }}
                        </Button>
                        <Button as-child variant="outline">
                            <a
                                :href="whatsappUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                data-testid="share-link-whatsapp"
                            >
                                <IconBrandWhatsapp class="size-4" />
                                {{ $t('share_links.generate.whatsapp') }}
                            </a>
                        </Button>
                        <Button
                            variant="outline"
                            data-testid="share-link-email"
                            @click="startEmail"
                        >
                            <IconMail class="size-4" />
                            {{ $t('share_links.generate.email') }}
                        </Button>
                    </div>

                    <form
                        v-if="writingEmail"
                        class="flex flex-col gap-2"
                        @submit.prevent="sendEmail"
                    >
                        <Label for="share-link-email-input">
                            {{ $t('share_links.generate.email_label') }}
                        </Label>
                        <div class="flex items-center gap-2">
                            <Input
                                id="share-link-email-input"
                                v-model="emailForm.email"
                                type="email"
                                class="min-w-0 flex-1"
                                data-testid="share-link-email-input"
                            />
                            <Button
                                type="submit"
                                :loading="emailForm.processing"
                                data-testid="share-link-email-send"
                            >
                                {{ $t('share_links.generate.email_send') }}
                            </Button>
                        </div>
                        <InputError :message="emailForm.errors.email" />
                    </form>

                    <p
                        v-if="hasSentEmail"
                        class="flex items-center gap-1.5 text-sm text-muted-foreground"
                        data-testid="share-link-email-sent"
                    >
                        <IconCheck class="size-4 text-success" />
                        {{
                            $t('share_links.generate.email_sent', {
                                email: sentTo,
                            })
                        }}
                    </p>
                </section>

                <Link
                    :href="shareLinksIndex.url()"
                    class="text-center text-sm text-muted-foreground underline-offset-4 hover:underline"
                    data-testid="share-link-view-all"
                >
                    {{ $t('share_links.generate.view_all') }}
                </Link>
            </div>
        </div>
    </div>
</template>
