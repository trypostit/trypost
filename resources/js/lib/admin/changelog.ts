import type { ChangelogReaction } from '@/types/changelog';

export const CHANGELOG_REACTIONS: Record<ChangelogReaction, { emoji: string; label: string; verb: string }> = {
    like: { emoji: '👍', label: 'Liked', verb: 'liked' },
    dislike: { emoji: '👎', label: 'Disliked', verb: 'disliked' },
};
