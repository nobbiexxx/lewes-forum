# Lewes Forum

A WordPress plugin to restore the Lewes Forum experience while preserving the legacy forum archive.

## Data separation

- Historical posts remain in the existing `WV5myY_forum` table (resolved using the site's WordPress table prefix).
- New discussions and replies are stored in the plugin-owned `{prefix}lewes_forum_posts` table.
- A new reply to an archived discussion records the legacy thread/post IDs as references. It does not insert into or alter the historical table.
- Forum member accounts are independent of WordPress accounts and stored in `{prefix}lewes_forum_users`.
- Votes, reports, moderation state and audit history use dedicated plugin-owned tables.
- No forum posts are stored in `wp_posts`.

## Legacy relationship handling

The archive uses `ID`, `originID` and `PrevRef`. These are treated as references, not assumptions that every target exists. The archive adapter will tolerate missing targets and report them for diagnosis. It will not automatically repair, delete or hide records because a reference is missing.

## Installation

Upload this plugin to `wp-content/plugins/lewes-forum/` and activate it in WordPress.

Activation creates only plugin-owned `lewes_forum_*` tables. It does not alter, migrate or delete legacy forum records.

## Shortcode

Add `[lewes_forum]` to a Divi page.

## Development status

The current build is the database and shortcode foundation. Public archive browsing, independent registration/login, posting, reports and moderation are not yet implemented.

## Safety

The plugin must never expose legacy email addresses, IP addresses or internal user identifiers publicly. Historical data remains unchanged unless a separately reviewed migration explicitly authorises a change.
