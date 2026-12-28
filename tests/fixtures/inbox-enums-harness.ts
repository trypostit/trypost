/**
 * Prints the inbox values of `resources/js/types/app/inbox.ts` as JSON, so
 * `InboxEnumParityTest.php` can hold them to the PHP enums they mirror.
 * Node strips the types, so the source is loaded as-is.
 */
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const [sourceFile] = process.argv.slice(2);

const inbox = await import(pathToFileURL(path.resolve(sourceFile)).href);

console.log(
    JSON.stringify({
        origins: Object.values(inbox.InboxOrigin),
        views: Object.values(inbox.InboxView),
        tabs: Object.values(inbox.InboxTab),
        conversationKinds: Object.values(inbox.InboxConversationKind),
        directions: Object.values(inbox.InboxMessageDirection),
        reviewReplyStates: Object.values(inbox.InboxReviewReplyState),
        replyLengthUnits: Object.values(inbox.InboxTextLengthUnit),
        deliveryStatuses: Object.values(inbox.InboxDeliveryStatus),
        deliveryErrors: Object.values(inbox.InboxDeliveryError),
        statusFilters: Object.values(inbox.InboxStatusFilter),
        sorts: Object.values(inbox.InboxSort),
        postsFilters: Object.values(inbox.InboxPostsFilter),
        dateRanges: Object.values(inbox.InboxDateRange),
        resolveScopes: Object.values(inbox.InboxResolveScope),
        directContentTypes: Object.values(inbox.InboxDirectMessageContentType),
        syncErrorCategories: Object.values(inbox.InboxSyncErrorCategory),
        scoreLevels: Object.values(inbox.InboxScoreLevel),
    }),
);
