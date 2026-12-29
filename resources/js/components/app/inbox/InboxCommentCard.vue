<script setup lang="ts">
import {
    IconCircleCheck,
    IconCircleCheckFilled,
    IconDotsVertical,
    IconExternalLink,
    IconLink,
    IconRefresh,
} from '@tabler/icons-vue';
import { computed, useTemplateRef } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import InboxCardFooter from '@/components/app/inbox/InboxCardFooter.vue';
import InboxMessageRow from '@/components/app/inbox/InboxMessageRow.vue';
import InboxReplyBox from '@/components/app/inbox/InboxReplyBox.vue';
import InboxReplyReconnect from '@/components/app/inbox/InboxReplyReconnect.vue';
import InboxSubjectCard from '@/components/app/inbox/InboxSubjectCard.vue';
import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import ConfirmDeleteModal from '@/components/ConfirmDeleteModal.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { useInboxReplies } from '@/composables/app/inbox/useInboxReplies';
import { useInboxReplyDeletes } from '@/composables/app/inbox/useInboxReplyDeletes';
import { useInboxResolutions } from '@/composables/app/inbox/useInboxResolutions';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { inboxChannelLabel } from '@/lib/app/inbox/channels';
import {
    inboxAuthorName,
    isInbound,
    isOutbound,
    isReviewMessage,
    type InboxCommentThread,
} from '@/lib/app/inbox/threads';
import { safeHref } from '@/lib/app/safeHref';
import { filled, transform } from '@/lib/helpers';
import { copyToClipboard } from '@/lib/utils';
import { destroy as destroyReply } from '@/routes/app/inbox/replies';
import {
    InboxConversationKind,
    InboxReviewReplyState,
    type InboxChannel,
    type InboxMessage,
    type InboxReviewMessage,
    type InboxThreadConversation,
    type ReplyTargetStep,
} from '@/types/app/inbox';
import type { PlatformValue } from '@/types/platform';
import type { Translate } from '@/types/translate';

const props = defineProps<{
    thread: InboxCommentThread;
    conversation: InboxThreadConversation | null;
    platform: PlatformValue;
    channel: InboxChannel | null;
    canReply: boolean;
    replyTargetId: string | null;
    autofocusReply?: boolean;
    showsSubject?: boolean;
}>();

const emit = defineEmits<{
    selectReplyTarget: [message: InboxMessage];
    moveReplyTarget: [direction: ReplyTargetStep];
}>();

/** The channel to reconnect before a reply can go out: its token is gone, so a reply could only fail. */
const disconnectedChannel = computed((): InboxChannel | null => {
    if (!props.canReply) {
        return null;
    }

    if (!filled(props.channel)) {
        return null;
    }

    if (props.channel.is_connected) {
        return null;
    }

    return props.channel;
});

const { retry, isSending, errorFor } = useInboxReplies();
const { toggleResolved, isPending } = useInboxResolutions();
const { deleteReply } = useInboxReplyDeletes();

const deleteModal = useTemplateRef('deleteModal');
const networkLabel = computed(() => getPlatformLabel(props.platform));

const root = computed(() => props.thread.root);
const rootUrl = computed(() => safeHref(root.value.platform_url));
const { avatarSrc } = useAvatarFallback();

const isResolved = computed(() => filled(root.value.resolved_at));
const VIEW_KEYS: Record<InboxThreadConversation['kind'], string> = {
    [InboxConversationKind.Comment]: 'inbox.message.view.comment',
    [InboxConversationKind.Review]: 'inbox.message.view.review',
    [InboxConversationKind.Mention]: 'inbox.message.view.mention',
};

const kindKey = computed((): InboxThreadConversation['kind'] => {
    if (!filled(props.conversation)) {
        return InboxConversationKind.Comment;
    }

    return props.conversation.kind;
});

const isReview = computed(() => kindKey.value === InboxConversationKind.Review);

const viewKey = computed((): string => VIEW_KEYS[kindKey.value]);

const reviewRating = computed((): number | null => {
    if (props.conversation?.kind !== InboxConversationKind.Review) {
        return null;
    }

    return props.conversation.rating;
});

const ratingFor = (message: InboxMessage): number | null => {
    if (message.id !== root.value.id) {
        return null;
    }

    return reviewRating.value;
};

const subjectConversation = computed((): InboxThreadConversation | null => {
    if (!props.showsSubject) {
        return null;
    }

    return props.conversation;
});

const reviewReplyOf = (message: InboxMessage): InboxReviewMessage | null => {
    if (!isOutbound(message)) {
        return null;
    }

    if (!isReviewMessage(message)) {
        return null;
    }

    return message;
};

const isRejectedReply = (message: InboxMessage): boolean => {
    const reply = reviewReplyOf(message);

    if (!filled(reply)) {
        return false;
    }

    return reply.review_reply_state === InboxReviewReplyState.Rejected;
};

const isStandingReply = (message: InboxMessage): boolean => {
    const reply = reviewReplyOf(message);

    if (!filled(reply)) {
        return false;
    }

    return reply.review_reply_state !== InboxReviewReplyState.Rejected;
};

const replacesReply = computed((): boolean => {
    if (!isReview.value) {
        return false;
    }

    return props.thread.messages.some(isStandingReply);
});

const rejectedReplyText = computed((): string | null => {
    if (!isReview.value) {
        return null;
    }

    return transform(
        props.thread.messages.findLast(isRejectedReply),
        (reply) => reply.body,
    );
});

const failedReply = computed(
    () =>
        props.thread.messages.findLast((message) => message.can_retry) ?? null,
);

const replyTarget = computed(
    () =>
        props.thread.messages.find(
            (message) => message.id === props.replyTargetId,
        ) ?? null,
);

const isMuted = computed((): boolean => {
    if (replyTarget.value) {
        return false;
    }

    return !props.thread.messages.some((message) => message.is_open);
});

const canRetryFailedReply = computed((): boolean => {
    if (!props.canReply) {
        return false;
    }

    return filled(failedReply.value);
});

const hasMenu = computed((): boolean => {
    if (filled(rootUrl.value)) {
        return true;
    }

    return canRetryFailedReply.value;
});

const cardClass = computed(() => ({
    'cursor-pointer outline-none focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring':
        props.canReply,
}));

const cardTabindex = computed((): number | undefined => {
    if (props.canReply) {
        return 0;
    }

    return undefined;
});

const cardLabel = (translate: Translate): string =>
    translate('inbox.message.card_label', {
        name: inboxAuthorName(props.thread.root, props.platform),
    });

const mutedAttribute = computed((): string => String(isMuted.value));

const resolvedAttribute = computed((): string => String(isResolved.value));

const resolveTooltipKey = computed((): string => {
    if (isResolved.value) {
        return 'inbox.message.unresolve';
    }

    return 'inbox.message.resolve';
});

const resolveButtonKey = computed((): string => {
    if (isResolved.value) {
        return 'inbox.message.resolved';
    }

    return 'inbox.message.resolve';
});

const connectsToNext = (index: number): boolean =>
    index < props.thread.messages.length - 1;

const isRoot = (message: InboxMessage): boolean => message.id === root.value.id;

const refusesReply = computed((): boolean => {
    if (!props.canReply) {
        return false;
    }

    if (!filled(replyTarget.value)) {
        return false;
    }

    return !replyTarget.value.accepts_replies;
});

/** Clicking our own reply aims the reply box at the comment it answered. */
const isParentComment = (
    candidate: InboxMessage,
    message: InboxMessage,
): boolean => {
    if (candidate.id !== message.parent_id) {
        return false;
    }

    return isInbound(candidate);
};

const answeredMessage = (message: InboxMessage): InboxMessage | null => {
    const parent = props.thread.messages.find((candidate) =>
        isParentComment(candidate, message),
    );

    if (filled(parent)) {
        return parent;
    }

    if (isInbound(root.value)) {
        return root.value;
    }

    return null;
};

const replyTargetOf = (message: InboxMessage): InboxMessage | null => {
    if (isInbound(message)) {
        return message;
    }

    return answeredMessage(message);
};

const chooseReplyTarget = (message: InboxMessage): void => {
    if (!props.canReply) {
        return;
    }

    const target = replyTargetOf(message);

    if (filled(target)) {
        emit('selectReplyTarget', target);
    }
};

const targetRoot = (): void => {
    chooseReplyTarget(root.value);
};

const retryReply = (message: InboxMessage): void => {
    retry(message.id);
};

const retryFailedReply = (): void => {
    if (filled(failedReply.value)) {
        retryReply(failedReply.value);
    }
};

const openDeleteDialog = (message: InboxMessage): void => {
    deleteModal.value?.open({
        url: destroyReply.url(message.id),
        request: () => deleteReply(message.id),
    });
};

const toggleResolvedState = (): void => {
    toggleResolved(root.value);
};

const copyLink = (): void => {
    if (filled(rootUrl.value)) {
        copyToClipboard(rootUrl.value);
    }
};

const moveReplyTarget = (direction: ReplyTargetStep): void => {
    emit('moveReplyTarget', direction);
};
</script>

<template>
    <div class="min-w-0" :data-testid="`inbox-comment-card-${root.id}`">
        <article
            class="min-w-0 overflow-hidden rounded-xl border border-border-strong bg-card transition-control"
            :class="cardClass"
            :tabindex="cardTabindex"
            role="group"
            :aria-label="cardLabel($t)"
            :data-muted="mutedAttribute"
            data-testid="inbox-comment-card"
            @click="targetRoot"
            @keydown.enter.self.prevent="targetRoot"
        >
            <div
                class="flex flex-col gap-4 px-4 pt-4 pb-2 transition-opacity"
                :class="{ 'opacity-60': isMuted }"
            >
                <InboxSubjectCard
                    v-if="subjectConversation"
                    :conversation="subjectConversation"
                    nested
                />
                <div class="flex flex-col">
                    <div
                        v-for="(message, index) in thread.messages"
                        :key="message.id"
                        @click.stop="chooseReplyTarget(message)"
                    >
                        <InboxMessageRow
                            :message="message"
                            :platform="platform"
                            :connects-to-next="connectsToNext(index)"
                            :can-reply="canReply"
                            :retrying="isSending(message.id)"
                            :retry-error="errorFor(message.id)"
                            :rating="ratingFor(message)"
                            :hides-actions="isRoot(message)"
                            @retry="retryReply"
                            @delete="openDeleteDialog"
                        />
                    </div>
                </div>
                <p
                    v-if="refusesReply"
                    class="text-sm text-muted-foreground"
                    data-testid="inbox-reply-unsupported"
                >
                    {{ $t('inbox.errors.tag_reply_unsupported') }}
                </p>
                <InboxReplyReconnect
                    v-else-if="disconnectedChannel"
                    :channel="disconnectedChannel"
                />
                <template v-else-if="canReply">
                    <InboxReplyBox
                        v-if="replyTarget"
                        :target="replyTarget"
                        :channel="channel"
                        :autofocus="autofocusReply"
                        :replaces-reply="replacesReply"
                        :initial-text="rejectedReplyText"
                        @move-reply-target="moveReplyTarget"
                    />
                </template>
            </div>
            <InboxCardFooter data-testid="inbox-comment-footer">
                <template v-if="channel" #meta>
                    <span
                        class="inline-flex min-w-0 items-center gap-2 text-sm text-muted-foreground"
                        data-testid="inbox-comment-channel"
                    >
                        <ChannelAvatar
                            :platform="channel.platform"
                            :name="inboxChannelLabel(channel)"
                            :src="avatarSrc(channel.avatar_url)"
                            :size="20"
                            ring="card"
                        />
                        <span class="truncate">{{
                            inboxChannelLabel(channel)
                        }}</span>
                    </span>
                </template>
                <InboxTooltip v-if="canReply" :label="$t(resolveTooltipKey)">
                    <Button
                        variant="outline"
                        :class="{ 'text-success-text': isResolved }"
                        :loading="isPending(root.id)"
                        :data-resolved="resolvedAttribute"
                        data-testid="inbox-resolve"
                        @click="toggleResolvedState"
                    >
                        <IconCircleCheckFilled
                            v-if="isResolved"
                            class="size-4"
                        />
                        <IconCircleCheck
                            v-else
                            class="size-4 text-muted-foreground"
                        />
                        {{ $t(resolveButtonKey) }}
                    </Button>
                </InboxTooltip>
                <Button
                    v-if="rootUrl"
                    as="a"
                    :href="rootUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    variant="outline"
                    data-testid="inbox-comment-view"
                >
                    <IconExternalLink class="size-4" />
                    {{ $t(viewKey) }}
                </Button>
                <DropdownMenu v-if="hasMenu">
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="outline"
                            size="icon"
                            class="data-[state=open]:bg-accent"
                            :aria-label="$t('posts.publish.actions.more')"
                            data-testid="inbox-comment-menu"
                        >
                            <IconDotsVertical class="size-4" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="end"
                        data-testid="inbox-comment-menu-content"
                    >
                        <DropdownMenuItem
                            v-if="rootUrl"
                            data-testid="inbox-comment-copy-link"
                            @select="copyLink"
                        >
                            <IconLink class="size-4" />
                            {{ $t('inbox.message.copy_link') }}
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="canRetryFailedReply"
                            data-testid="inbox-comment-retry"
                            @select="retryFailedReply"
                        >
                            <IconRefresh class="size-4" />
                            {{ $t('inbox.message.try_again') }}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </InboxCardFooter>
        </article>
        <ConfirmDeleteModal
            ref="deleteModal"
            :title="$t('inbox.message.delete_title')"
            :description="
                $t('inbox.message.delete_description', {
                    network: networkLabel,
                })
            "
            :action="$t('inbox.message.delete_action')"
            :cancel="$t('common.cancel')"
            action-test-id="inbox-delete-reply-confirm"
        />
    </div>
</template>
