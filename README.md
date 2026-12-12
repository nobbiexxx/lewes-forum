# Lewes Forum

A WordPress plugin to restore the Lewes Forum experience while preserving the original forum archive.

## Current release

The shortcode `[lewes_forum]` displays the read-only historical archive from the existing `{WordPress prefix}forum` table. Thread links use the historic URL format:

`/forum/post/{slug}/{postID}#Lewes`

The supplied post ID can identify either the opening post or a reply; the plugin resolves it to the opening post and displays the complete live thread.

## Data protection

- The existing forum table remains the source of truth for historical posts.
- This plugin does not create a second posts table and does not use `wp_posts` for forum content.
- Historical rows are read only.
- Public queries include only rows where `Live = 1`.
- A thread is public only when its opening post is live.
- Email addresses, IP addresses and legacy user identifiers are never rendered publicly.
- Missing legacy references are diagnosed, not repaired by modifying archived rows.

## Installation

Upload this plugin to `wp-content/plugins/lewes-forum/` and activate it.

Add `[lewes_forum]` to the WordPress page whose slug is `forum`. If legacy thread URLs return a 404 after updating, visit **Settings → Permalinks** and click **Save Changes** once.

## Development status

Implemented:
1. Plugin foundation and independent forum-account table.
2. Read-only adapter for the legacy archive.
3. Public thread index and full thread display using legacy URLs.
4. Live-only public visibility checks.

Not yet implemented:
- Independent registration and login.
- Creating new posts and replies.
- Reporting, moderation, suspension and audit workflows.
- Full recreation of the original forum interface.
