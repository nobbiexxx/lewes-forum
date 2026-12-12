# Lewes Forum

A WordPress plugin to restore the Lewes Forum while preserving its legacy post table and providing independent forum accounts.

## Data architecture

- Historical and new forum posts use the existing `{prefix}forum` table (on the Lewes site this is `WV5myY_forum`).
- Forum posts are never stored in `wp_posts`.
- Independent forum accounts use `{prefix}lewes_forum_users`; they do not use WordPress accounts.
- Reports, moderation state, audit history and votes use plugin-owned support tables.
- Plugin activation creates support tables only. It does not alter, migrate or delete legacy forum rows.

## Public archive reader

The `[lewes_forum]` shortcode currently provides:
- A paginated discussion list.
- Search across live posts.
- Individual discussion views.
- Live reply counts and last-activity dates.
- A reversible plugin-owned moderation hide state.

Every public archive query requires `Live = 1`. A thread is not shown unless its opening post is live; hidden replies are omitted. Email addresses, IP addresses and internal legacy user identifiers are never selected for public output.

The reader currently interprets the legacy relationship model as follows: opening post `originID` is NULL, zero or equal to its own ID; replies store the opening post ID in `originID`. Replies are displayed chronologically. This must be checked against the admin diagnostics before enabling the shortcode on the live site. Missing `originID` or `PrevRef` targets are tolerated and no automatic repair is performed.

## Installation

Upload this plugin to `wp-content/plugins/lewes-forum/` and activate it in WordPress. Add `[lewes_forum]` to a Divi page.

## Current development status

Implemented:
- Plugin-owned account, report, moderation, audit and vote table foundation.
- Read-only legacy table diagnostics in the WordPress admin.
- Public, read-only archive browsing with mandatory `Live = 1` filtering.

Not yet implemented:
- Independent registration, login, password reset and email verification.
- Creating new posts and replies using the legacy relationship model.
- User profile controls, reporting workflow, moderator tools and administrator moderation UI.
- Spam controls, rate limits and production security review.
- Visual matching against the supplied legacy forum screenshots.

Do not treat this build as a complete replacement forum or enable public posting yet.

## Safety

The legacy table is not modified by activation. Public output excludes legacy email, IP and internal user identifiers. Moderation hides are held in the plugin's own state table.
