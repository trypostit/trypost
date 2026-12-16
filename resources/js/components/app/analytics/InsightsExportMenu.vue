<script setup lang="ts">
import {
    IconChevronDown,
    IconDownload,
    IconFileText,
    IconMarkdown,
} from '@tabler/icons-vue';
import { computed } from 'vue';

import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { download as channelDownload } from '@/routes/app/channels/insights';
import { download } from '@/routes/app/insights';

const props = defineProps<{
    query: Record<string, string | string[]>;
    channelId?: string;
    unavailable?: boolean;
    leavesOutYouTube?: boolean;
}>();

const hrefFor = (format: string): string =>
    props.channelId
        ? channelDownload.url(
              { account: props.channelId, format },
              { query: props.query },
          )
        : download.url(format, { query: props.query });

const formats = computed(() => [
    {
        format: 'csv',
        label: 'analytics.insights.export.csv',
        icon: IconFileText,
        href: hrefFor('csv'),
    },
    {
        format: 'md',
        label: 'analytics.insights.export.markdown',
        icon: IconMarkdown,
        href: hrefFor('md'),
    },
]);
</script>

<template>
    <TooltipProvider v-if="unavailable" :delay-duration="200">
        <Tooltip>
            <TooltipTrigger as-child>
                <span
                    tabindex="0"
                    class="inline-flex rounded-md"
                    data-testid="insights-export-unavailable"
                >
                    <Button
                        variant="outline"
                        class="max-sm:size-8 max-sm:px-0"
                        data-testid="insights-export"
                        disabled
                    >
                        <IconDownload aria-hidden="true" />
                        <span class="max-sm:sr-only">{{
                            $t('analytics.insights.export.button')
                        }}</span>
                        <IconChevronDown
                            class="text-muted-foreground max-sm:hidden"
                            aria-hidden="true"
                        />
                    </Button>
                </span>
            </TooltipTrigger>
            <TooltipContent class="max-w-64">
                {{ $t('analytics.insights.export.youtube_unavailable') }}
            </TooltipContent>
        </Tooltip>
    </TooltipProvider>
    <DropdownMenu v-else>
        <DropdownMenuTrigger as-child>
            <Button
                variant="outline"
                class="data-[state=open]:bg-accent max-sm:size-8 max-sm:px-0"
                data-testid="insights-export"
            >
                <IconDownload aria-hidden="true" />
                <span class="max-sm:sr-only">{{
                    $t('analytics.insights.export.button')
                }}</span>
                <IconChevronDown
                    class="text-muted-foreground max-sm:hidden"
                    aria-hidden="true"
                />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-56">
            <DropdownMenuItem
                v-for="item in formats"
                :key="item.format"
                as-child
            >
                <a
                    :href="item.href"
                    download
                    :data-testid="`insights-export-${item.format}`"
                >
                    <component :is="item.icon" aria-hidden="true" />
                    {{ $t(item.label) }}
                </a>
            </DropdownMenuItem>
            <template v-if="leavesOutYouTube">
                <DropdownMenuSeparator />
                <p
                    class="px-2 py-1.5 text-xs text-muted-foreground"
                    data-testid="insights-export-youtube-left-out"
                >
                    {{ $t('analytics.insights.export.youtube_left_out') }}
                </p>
            </template>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
