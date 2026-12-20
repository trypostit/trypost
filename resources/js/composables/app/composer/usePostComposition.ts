import { computed, ref } from 'vue';

import { getContentTypeOptions } from '@/composables/usePlatformLogo';
import { derivedContentTypeFor } from '@/lib/app/derivedContentType';
import {
    isEditedMedia,
    replacedEdit,
    uneditedMedia,
    withMediaEdits,
    withoutCover,
    withoutOriginal,
} from '@/lib/app/mediaEdits';
import { blank, filled } from '@/lib/helpers';
import type { MediaItem } from '@/types/app/media';
import { type QueuePositionValue } from '@/types/app/post';
import type {
    ComposerAccount,
    ComposerInitialChannel,
    ComposerInitialDraft,
    ComposerInitialPost,
    DestinationDraft,
    DestinationOverride,
    NetworkGroup,
    PostComposition,
} from '@/types/app/post-composition';
import { Platform, type PlatformValue } from '@/types/platform';
import { PostStatus } from '@/types/post-status';

/** Platforms whose settings hold account-owned values (board, channel, creator); they never fan out. */
export const ACCOUNT_SCOPED_SETTINGS: readonly string[] = [
    Platform.Pinterest,
    Platform.Discord,
    Platform.TikTok,
];

const owns = (value: object, key: string): boolean =>
    Object.prototype.hasOwnProperty.call(value, key);

const initialChannel = (
    initial?: ComposerInitialPost | null,
    initialDraft?: ComposerInitialDraft | null,
): ComposerInitialChannel | undefined => {
    if (filled(initial)) {
        return initial;
    }

    return initialDraft?.channel;
};

const initialOverrides = (
    initial?: ComposerInitialPost | null,
    initialDraft?: ComposerInitialDraft | null,
): Record<string, DestinationOverride> => {
    const channel = initialChannel(initial, initialDraft);

    if (!filled(channel)) {
        return {};
    }

    return {
        [channel.social_account_id]: {
            content_type: channel.content_type,
            meta: channel.meta,
        },
    };
};

export const usePostComposition = (
    accounts: () => ComposerAccount[],
    initial?: ComposerInitialPost | null,
    initialDraft?: ComposerInitialDraft | null,
    defaultMetaFor: (account: ComposerAccount) => Record<string, any> = () => ({}),
) => {
    const content = ref(initial?.content ?? initialDraft?.content ?? '');
    const media = ref<MediaItem[]>(initial?.media ?? initialDraft?.media ?? []);
    const scheduledAt = ref(
        initial?.scheduled_at ?? initialDraft?.scheduled_at ?? '',
    );
    const labelIds = ref(initial?.label_ids ?? initialDraft?.label_ids ?? []);
    const selectedAccountIds = ref<string[]>(
        initial ? [initial.social_account_id] : [],
    );
    const overrides = ref<Record<string, DestinationOverride>>(
        initialOverrides(initial, initialDraft),
    );

    const selectedAccounts = computed(() =>
        selectedAccountIds.value
            .map((id) => accounts().find((account) => account.id === id))
            .filter((account): account is ComposerAccount => Boolean(account)),
    );

    /** A network's media: its own list once customized, else the shared items with its edits. */
    const destinationMedia = (override: DestinationOverride): MediaItem[] => {
        if (owns(override, 'media')) {
            return override.media ?? [];
        }

        return withMediaEdits(media.value, override.media_edits ?? []);
    };

    const resolvedDestination = (
        account: ComposerAccount,
    ): DestinationDraft & { content: string; media: MediaItem[] } => {
        const override = overrides.value[account.id] ?? {};
        const meta = override.meta ?? defaultMetaFor(account);
        const resolvedMedia = destinationMedia(override);

        return {
            social_account_id: account.id,
            content_type:
                derivedContentTypeFor(account.platform, resolvedMedia) ??
                override.content_type ??
                getContentTypeOptions(account.platform)[0]?.value ??
                '',
            meta,
            content: owns(override, 'content')
                ? (override.content ?? '')
                : content.value,
            media: resolvedMedia,
        };
    };

    const networkGroups = computed<NetworkGroup[]>(() => {
        const members = new Map<PlatformValue, ComposerAccount[]>();
        const ordered = accounts().filter((account) =>
            selectedAccountIds.value.includes(account.id),
        );

        for (const account of ordered) {
            members.set(account.platform, [
                ...(members.get(account.platform) ?? []),
                account,
            ]);
        }

        return [...members].map(([platform, accounts]) => ({
            key: platform,
            platform,
            accounts,
            anchor: accounts[0],
        }));
    });

    const groupFor = (key: string | null): NetworkGroup | undefined =>
        networkGroups.value.find((group) => group.key === key);

    const ownsKey = (accountId: string, key: keyof DestinationOverride): boolean =>
        owns(overrides.value[accountId] ?? {}, key);

    const firstOwner = (
        group: NetworkGroup,
        key: keyof DestinationOverride,
    ): ComposerAccount | undefined =>
        group.accounts.find((account) => ownsKey(account.id, key));

    const customizing = computed(
        () =>
            networkGroups.value.length > 1 &&
            selectedAccountIds.value.some((id) => ownsKey(id, 'content')),
    );

    const writeOverride = (accountId: string, patch: DestinationOverride): void => {
        overrides.value = {
            ...overrides.value,
            [accountId]: { ...(overrides.value[accountId] ?? {}), ...patch },
        };
    };

    /**
     * A network's media changed while the text is shared (an import landing in
     * its card): with one network it is the shared media; with several, the
     * shared media takes the items as added and the network keeps its edits.
     */
    const writeUncustomizedMedia = (
        group: NetworkGroup,
        items: MediaItem[],
    ): void => {
        if (networkGroups.value.length < 2) {
            media.value = items;

            return;
        }

        const edits = items.filter(isEditedMedia);
        group.accounts.forEach((account) =>
            writeOverride(account.id, { media_edits: edits }),
        );
        media.value = items.map(uneditedMedia);
    };

    /**
     * A network's post type changed: its covers start over, since a cover
     * picked for one type (a feed video's own ratio) may not fit another (a
     * Reel's 9:16). With one network the covers sit in the shared media;
     * otherwise in the network's own list or its edits.
     */
    const dropGroupCovers = (key: string): void => {
        const group = groupFor(key);

        if (!group) {
            return;
        }

        if (networkGroups.value.length === 1) {
            media.value = media.value.map(withoutCover);
        }

        group.accounts.forEach((account) => {
            const override = overrides.value[account.id] ?? {};
            const patch: DestinationOverride = {};

            if (owns(override, 'media')) {
                patch.media = (override.media ?? []).map(withoutCover);
            }

            if (owns(override, 'media_edits')) {
                patch.media_edits = (override.media_edits ?? []).map(withoutCover);
            }

            if (filled(patch)) {
                writeOverride(account.id, patch);
            }
        });
    };

    /**
     * A shared item was replaced (an Edit in Canva landing at step 1): each
     * network that edited it keeps its edit on the new file.
     */
    const replaceEditedMedia = (replaces: string, item: MediaItem): void => {
        overrides.value = Object.fromEntries(
            Object.entries(overrides.value).map(([accountId, override]) => {
                if (!owns(override, 'media_edits')) {
                    return [accountId, override];
                }

                return [
                    accountId,
                    {
                        ...override,
                        media_edits: (override.media_edits ?? []).map((edit) =>
                            replacedEdit(edit, replaces, item),
                        ),
                    },
                ];
            }),
        );
    };

    const setGroupOverride = <K extends keyof DestinationOverride>(
        key: string,
        field: K,
        value: DestinationOverride[K],
        accountId: string | null = null,
    ): void => {
        const group = groupFor(key);
        if (!group) {
            return;
        }

        if (
            field === 'meta' &&
            ACCOUNT_SCOPED_SETTINGS.includes(group.platform)
        ) {
            const target =
                group.accounts.find((account) => account.id === accountId) ??
                group.anchor;
            writeOverride(target.id, { meta: value } as DestinationOverride);

            return;
        }

        if (field === 'content' && !customizing.value) {
            content.value = (value as string | undefined) ?? '';

            return;
        }
        if (field === 'media' && !customizing.value) {
            writeUncustomizedMedia(group, (value as MediaItem[] | undefined) ?? []);

            return;
        }

        group.accounts.forEach((account) =>
            writeOverride(account.id, { [field]: value } as DestinationOverride),
        );
    };

    /** A field as another channel of the network takes it: a media list is copied, so two channels never share one array. */
    const copiedField = <K extends keyof DestinationOverride>(
        source: DestinationOverride,
        field: K,
    ): DestinationOverride[K] => {
        const value = source[field];

        if (Array.isArray(value)) {
            return [...value] as DestinationOverride[K];
        }

        return value;
    };

    /** The media a group's posts get while the text is shared: the shared items with the group's edits. */
    const editedSharedMedia = (group: NetworkGroup): MediaItem[] => {
        const owner = firstOwner(group, 'media_edits');

        if (!owner) {
            return media.value;
        }

        return withMediaEdits(
            media.value,
            overrides.value[owner.id]?.media_edits ?? [],
        );
    };

    const unifyGroup = (group: NetworkGroup): void => {
        const fields: (keyof DestinationOverride)[] = [
            'content',
            'media',
            'media_edits',
            'content_type',
            ...(ACCOUNT_SCOPED_SETTINGS.includes(group.platform)
                ? []
                : (['meta'] as const)),
        ];
        const next = { ...overrides.value };

        fields.forEach((field) => {
            const owner = firstOwner(group, field);
            const source = owner ? (next[owner.id] ?? {}) : null;

            group.accounts.forEach((account) => {
                const own: DestinationOverride = { ...(next[account.id] ?? {}) };
                if (source && owns(source, field)) {
                    Object.assign(own, {
                        [field]: copiedField(source, field),
                    });
                } else {
                    delete own[field];
                }
                next[account.id] = own;
            });
        });
        overrides.value = next;
    };

    const promoteSingleGroup = (group: NetworkGroup): void => {
        const contentOwner = firstOwner(group, 'content');
        const mediaOwner = firstOwner(group, 'media');

        if (contentOwner) {
            content.value = overrides.value[contentOwner.id]?.content ?? '';
        }
        if (mediaOwner) {
            media.value = overrides.value[mediaOwner.id]?.media ?? [];
        } else {
            media.value = editedSharedMedia(group);
        }

        const next = { ...overrides.value };
        group.accounts.forEach((account) => {
            const rest = { ...(next[account.id] ?? {}) };
            delete rest.content;
            delete rest.media;
            delete rest.media_edits;
            next[account.id] = rest;
        });
        overrides.value = next;
    };

    const seedGroups = (): void => {
        networkGroups.value.forEach((group) => {
            const contentOwner = firstOwner(group, 'content');
            const mediaOwner = firstOwner(group, 'media');
            const groupContent = contentOwner
                ? (overrides.value[contentOwner.id]?.content ?? '')
                : content.value;
            const groupMedia = mediaOwner
                ? (overrides.value[mediaOwner.id]?.media ?? [])
                : editedSharedMedia(group);

            group.accounts.forEach((account) =>
                writeOverride(account.id, {
                    content: groupContent,
                    media: [...groupMedia],
                }),
            );
        });
    };

    /**
     * A second network joins a post edited for one: the edits stay with the
     * network they were made on, and the shared media goes back to the items
     * as they were added, which is what the new network starts from.
     */
    const keepEditsWith = (group: NetworkGroup): void => {
        const edits = media.value.filter(isEditedMedia);

        if (blank(edits)) {
            return;
        }

        group.accounts.forEach((account) =>
            writeOverride(account.id, { media_edits: edits }),
        );
        media.value = media.value.map(uneditedMedia);
    };

    const normalizeGroups = (): void => {
        const groups = networkGroups.value;

        if (groups.length === 1) {
            promoteSingleGroup(groups[0]);
        } else if (customizing.value) {
            seedGroups();
        }

        groups.forEach(unifyGroup);
    };

    const customize = (): void => {
        if (networkGroups.value.length < 2) {
            return;
        }

        seedGroups();
        networkGroups.value.forEach(unifyGroup);
    };

    /**
     * Back to step 1 drops everything set per network, its media edits
     * included, as the Back dialog says.
     */
    const discardCustomization = (): void => {
        overrides.value = {};
    };

    const toggleAccount = (id: string): void => {
        if (initial) {
            return;
        }

        const [single] = networkGroups.value;
        const wasSingle = networkGroups.value.length === 1;

        if (selectedAccountIds.value.includes(id)) {
            selectedAccountIds.value = selectedAccountIds.value.filter(
                (selected) => selected !== id,
            );
            const next = { ...overrides.value };
            delete next[id];
            overrides.value = next;
        } else if (accounts().some((account) => account.id === id)) {
            selectedAccountIds.value = [...selectedAccountIds.value, id];
        } else {
            return;
        }

        if (wasSingle && networkGroups.value.length > 1 && !customizing.value) {
            keepEditsWith(single);
        }

        if (wasSingle && blank(networkGroups.value)) {
            media.value = media.value.map(uneditedMedia);
        }

        normalizeGroups();
    };

    const materialize = (
        status: PostComposition['status'],
        queue: QueuePositionValue | null = null,
    ): PostComposition => ({
        content: content.value,
        media: media.value.map(withoutOriginal),
        scheduled_at:
            status === PostStatus.Scheduled && !queue ? scheduledAt.value || null : null,
        queue: status === PostStatus.Scheduled ? queue : null,
        status,
        label_ids: [...labelIds.value],
        destinations: selectedAccounts.value.map((account) => {
            const destination = resolvedDestination(account);

            return {
                ...destination,
                media: destination.media.map(withoutOriginal),
            };
        }),
    });

    return {
        content,
        media,
        scheduledAt,
        labelIds,
        selectedAccountIds,
        selectedAccounts,
        overrides,
        toggleAccount,
        resolvedDestination,
        materialize,
        networkGroups,
        customizing,
        setGroupOverride,
        replaceEditedMedia,
        dropGroupCovers,
        normalizeGroups,
        customize,
        discardCustomization,
    };
};
