# Lewes Forum

A WordPress plugin to restore the Lewes Forum experience while preserving the original archive and data model.

## Data architecture

- Historical and new forum posts will use the existing `WV5myY_forum` table (resolved using the site's WordPress table prefix).
- New posts and replies will use the original `ID`, `originID` and `PrevRef` relationship model, after its insertion conventions are verified.
- Forum member accounts are independent of WordPress accounts and stored in `{prefix}lewes_forum_users`.
- Votes, reports, moderation state and audit history use dedicated plugin-owned tables.
- No forum posts are stored in `wp_posts`.
- The legacy table will not be altered during plugin activation. Any required schema change must be separately justified and reviewed.

## Legacy relationship handling

The archive uses `ID`, `originID` and `PrevRef`. These are references, not assumptions that every target exists. Missing targets must be tolerated and reported for diagnosis. The plugin will not automatically repair, delete or hide records because a reference is missing.

## Installation

Upload this plugin to `wp-content/plugins/lewes-forum/` and activate it in WordPress.

Activation creates only plugin-owned supporting tables. It does not alter, migrate or delete forum posts.

## Shortcode

Add `[lewes_forum]` to a Divi page.

## Development status

The current build is the database and shortcode foundation. Public archive browsing, independent registration/login, posting, reports and moderation are not yet implemented.

## Safety

The plugin must never expose legacy email addresses, IP addresses or internal user identifiers publicly. Historical data remains unchanged unless a separately reviewed change explicitly authorises it.
