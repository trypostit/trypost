---
paths:
  - 'app/Actions/Media/**'
  - app/Models/Media.php
---

# Media

## Media rows have one owner; write via SyncOwnedMedia, delete via DeleteOwnedMedia
Every media row has exactly one owner (post_id, idea_id, rss_feed_item_id, a workspace temporary upload, or a mediable logo/avatar); the Media saving guard enforces it and owner FKs are restrictOnDelete, so never cascade media. posts.media / ideas.media are written only by SyncOwnedMedia (inside MediaCopyBatch::run) and by AdoptWorkspaceLibrary::adopt (the one-off library migration). Rows are deleted through DeleteOwnedMedia (locked in id order, files removed after commit by DeleteOrphanedMediaFiles); the only direct deleters are PurgeUserAccess (user avatars, files after commit) and HasMedia::clearMediaCollection (logo/avatar replacement). A temporary upload is adopted (moved) once; every later use copies it. The same holds for rows of an owner the batch deletes before commit (`MediaCopyBatch::releaseOwner`, used by RecoverEmptyDraft). The library collection ('assets') is read only by the adoption (media:adopt-library) — no code may write it; the fold_legacy_workspace_media_into_library migration moved the legacy 'ai-generated' workspace rows into it once.

## A save never resolves another workspace's media
Every save resolves media ids and upload tokens within the owner's workspace (ResolveWorkspaceMedia); only the owner's own stored items and same-workspace duplicate/recovery items pass through without a row. media:adopt-library relies on this: it computes the library rows other workspaces reference once per adoption window and trusts that map in the locked delete, which is only safe if no save can create a new cross-workspace reference.

## Thread reply media is owned by the post; write target meta before SyncOwnedMedia
Media in meta.thread_replies[*].media are medias rows owned by the post (post_id), like posts.media. SyncOwnedMedia::execute reads the post's stored thread replies, resolves/adopts/copies their items, writes the canonical items back to the post's meta, and keeps those rows when deleting the post's unused rows. So any caller that changes the post's meta must save it BEFORE calling SyncOwnedMedia (UpdatePost::updateChannelPost does), or new reply uploads are never adopted and old reply rows are not released.

## Inbox media is owned by its message or conversation
Inbox copies of network files (every network's avatars and media) are medias rows owned through the `mediable` morph by their InboxMessage (message media, avatar, meta.content) or InboxConversation (participant avatar, subject media when the conversation has no post), each reached as `media()`; the Media guard counts the morph as the owner and checks its workspace. StoreInboxMedia downloads through RemoteMediaImporter as a temporary upload and re-points it (`mediable` set to the row, like ImportRssFeedItemImage). Deleting an InboxMessage or InboxConversation model deletes its copies (and a conversation its messages' copies, which the database cascade deletes without events); every bulk delete path removes them first via DeleteOwnedMedia (forInboxMessages / forInboxConversations / forInboxChannel): DeleteChannelInbox, PruneInbox; PurgeWorkspace via forWorkspace. A query-builder delete of inbox rows (or a cascade from the channel) bypasses the model events, so it must go through DeleteOwnedMedia first.
