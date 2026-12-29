<script setup lang="ts">
import { IconPaperclip } from '@tabler/icons-vue';
import { computed } from 'vue';

import { safeHref } from '@/lib/app/safeHref';
import { filled } from '@/lib/helpers';
import type { InboxAttachmentContent } from '@/types/app/inbox';
import type { Translate } from '@/types/translate';

const props = defineProps<{
    attachment: InboxAttachmentContent;
}>();

interface AttachmentElement {
    tag: 'a' | 'span';
    attrs: { href?: string; target?: string; rel?: string };
}

const attachmentUrl = computed(() => safeHref(props.attachment.url));

const attachmentElement = computed((): AttachmentElement => {
    if (!filled(attachmentUrl.value)) {
        return { tag: 'span', attrs: {} };
    }

    return {
        tag: 'a',
        attrs: {
            href: attachmentUrl.value,
            target: '_blank',
            rel: 'noopener noreferrer',
        },
    };
});

const attachmentLabel = (translate: Translate): string => {
    const title = props.attachment.title;

    if (filled(title)) {
        return title;
    }

    return translate('inbox.direct_messages.content.open_attachment');
};
</script>

<template>
    <component
        :is="attachmentElement.tag"
        v-bind="attachmentElement.attrs"
        class="flex items-center gap-1.5 text-primary-text hover:underline"
        data-testid="inbox-direct-message-attachment"
    >
        <IconPaperclip class="size-4 shrink-0" />
        {{ attachmentLabel($t) }}
    </component>
</template>
