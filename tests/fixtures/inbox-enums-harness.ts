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
        origins: inbox.INBOX_ORIGINS,
        views: inbox.INBOX_VIEWS,
        tabs: inbox.INBOX_TABS,
        conversationKinds: inbox.INBOX_CONVERSATION_KINDS,
        directions: Object.values(inbox.InboxMessageDirection),
        reviewReplyStates: inbox.INBOX_REVIEW_REPLY_STATES,
        replyLengthUnits: inbox.INBOX_REPLY_LENGTH_UNITS,
        deliveryStatuses: inbox.INBOX_DELIVERY_STATUSES,
        deliveryErrors: inbox.INBOX_DELIVERY_ERRORS,
        statusFilters: inbox.INBOX_STATUS_FILTERS,
        sorts: inbox.INBOX_SORTS,
        postsFilters: inbox.INBOX_POSTS_FILTERS,
        dateRanges: inbox.INBOX_DATE_RANGES,
        resolveScopes: inbox.INBOX_RESOLVE_SCOPES,
        directContentTypes: Object.values(inbox.InboxDirectMessageContentType),
        syncErrorCategories: inbox.INBOX_SYNC_ERROR_CATEGORIES,
        scoreLevels: inbox.INBOX_SCORE_LEVELS,
    }),
);
