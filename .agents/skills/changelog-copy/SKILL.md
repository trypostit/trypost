---
name: changelog-copy
description: "Use this skill to write or rewrite the title and body of a TryPost \"What's New\" changelog entry (resources/changelog/*/entry.md). Trigger on requests like 'write the changelog', 'improve the changelog text', 'the changelog title is bad', or when the /changelog command reaches its copy step. Covers the title formula, the opening line, the bullet format, tone, what to leave out, and a worked example with the drafts that were rejected. Not for the cover image (see the /changelog command), in-app UI strings (in-app-copy) or marketing pages (copywriting)."
metadata:
  author: trypost
---

# Changelog copy

A changelog entry tells a customer what is new: what they can now do, and why it helps.
Write it like a short announcement from a product team. It is not an in-app instruction
and not a pep talk. The style follows Featurebase's changelog
(https://feedback.featurebase.app/en/changelog), adapted to TryPost.

Entries are English only, never lang keys.

## Title

**Feature name, a colon, then the benefit, and one emoji at the end.**

- Formula: `<Feature> on <Network>: <Benefit> <emoji>`, or `<Feature>: <Benefit> <emoji>` when no
  network is involved.
  - `First comments on Instagram: Keep your caption clean 💬`
- Sentence case, with the word after the colon capitalized. Product, network and feature names
  keep their own capitals (Instagram, Reels, Canva).
- The benefit says what the user gets, not what the feature does: "Keep your caption clean",
  not "Publish a comment after your post".
- About 60 characters, emoji included.
- One emoji, at the end, that matches the feature (💬 comments, 📊 insights, 🗓️ calendar, 🎉 a big
  launch). Never two.
- Not used: "Introducing…", "…is here", "New:", Title Case, exclamation marks.

## Body

**One opening line, then 3 to 5 bullets. 50 to 110 words.**

### Opening line

One sentence, "You can now…", ending with what makes it easy, and an exclamation mark.
This is the only exclamation in the entry.

> You can now publish your Instagram first comment straight from TryPost!

### Bullets

`- **Short label** - one sentence.`

- **Label:** 2 to 4 words, a noun phrase or a plain statement of the benefit ("Written with your
  post", "Published for you", "Planned ahead"). No colon after it; a spaced hyphen ` - ` separates
  it from the sentence.
- **Sentence:** what it means for the user, often ending with a "so…" or "without…" clause that
  names the benefit ("so you don't have to come back to Instagram").
- One bullet says **where it works**: the post types, networks or plans it covers, with real
  numbers ("up to 3 collaborators", "Reels, feed posts and carousels"). Leave out what it does
  not cover unless users would expect it; the composer tells them.
- Order: how it fits the user's flow, what TryPost does for them, where it works, the bigger
  win (planning, saving time).

### Tone

- "You" for the user, "TryPost" for the product (not "we", except in a big launch).
- Confident and plain. The excitement is in the opening line's exclamation and the emoji, never
  in adjectives ("amazing", "powerful", "seamless", "game-changer").
- Use the names the user sees on screen. Mention a button only when it is how they find the
  feature.

### Leave out

- How it works inside: permissions, scopes, retries, checkpoints, API names.
- Details that are obvious or don't help ("the preview shows the comment under your post":
  every post has a preview).
- Inspirational filler with no information ("let the caption tell the story", "no more
  rushing back…" as the whole lead).
- PR numbers, apologies, internal names, "we're excited to announce".

## Verify before saving

- Every claim must be checked against the code or the lang files: which post types, which
  networks, which limits. "Reels, feed posts and carousels" was checked against
  `ContentType` and the network's `replies.standalone_types` (Stories take no comment).
- Run the text through the `humanizer` skill.
- `php artisan changelog:sync` must pass.

## Worked example: Instagram first comments (December 2026)

Approved:

```markdown
---
title: "First comments on Instagram: Keep your caption clean 💬"
date: 2026-12-19
tags: [new]
---

You can now publish your Instagram first comment straight from TryPost!

- **Written with your post** - add the first comment while you write the caption, so everything is ready in one place.
- **Published for you** - TryPost posts it right after your post goes live, so you don't have to come back to Instagram.
- **Reels, feed posts and carousels** - all three can have a first comment.
- **Planned ahead** - schedule the post and its comment together, for any day and time.
```

The title needs quotes in the front matter because it contains a colon.

Rejected along the way, and why:

- "Add a first comment to your Instagram posts": a plain instruction with no benefit and no emoji.
- A bullet "**See it first:** the preview shows the comment under your post": describes the UI and
  says nothing new.
- "No more rushing back to Instagram the minute your post goes live… let the caption tell the
  story": too inspirational, takes too long to say what is new.
- Two features in one entry (Instagram first comments and Threads threads): one entry announces
  one feature; lead with the network most customers use.
