# Lewes Forum

A WordPress plugin to restore the Lewes Forum experience while preserving the original forum archive.

## Current release

The shortcode `[lewes_forum]` displays the historical archive from the existing `{WordPress prefix}forum` table. Visitors can register independent forum accounts, log in and reply to live discussions. Thread links use the historic URL format:

`/forum/post/{slug}/{postID}#Lewes`

The supplied post ID can identify either the opening post or a reply; the plugin resolves it to the opening post and displays the complete live thread.

## Data protection

- The existing forum table remains the source of truth for historical posts.
- This plugin does not create a second posts table and does not use `wp_posts` for forum content.
- Historical rows are read only; new replies are appended to the same table.
- New replies set `originID` to the opening post and `PrevRef` to the preceding post.
- New replies explicitly set `Live = 1`.
- Forum account passwords are stored using PHP's password hashing API.
- Forum accounts are independent of WordPress accounts.
- Public queries include only rows where `Live = 1`.
- A thread is public only when its opening post is live.
- Email addresses, IP addresses and legacy user identifiers are never rendered publicly.
- Missing legacy references are diagnosed, not repaired by modifying archived rows.

## Installation

Upload this plugin to `wp-content/plugins/lewes-forum/` and activate it.

Add `[lewes_forum]` to the WordPress page whose slug is `forum`. If legacy thread URLs return a 404 after updating, visit **Settings → Permalinks** and click **Save Changes** once.

## Development status

Implemented:
Implemented:
1. Independent forum account registration and login.
2. Password hashing and signed, HTTP-only forum session cookies.
3. Reply form, validation and insertion into the existing legacy table.
4. Legacy thread relationships using `originID` and `PrevRef`.
5. Live-only public visibility checks.

Not yet implemented:
- Email verification and password reset.
- Administrator moderation, suspension and audit workflows.
- Full recreation of the original forum interface.
