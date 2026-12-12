# Lewes Forum

A WordPress plugin to restore the Lewes Forum experience while preserving the legacy forum archive.

## Development status.

Initial foundation. The legacy table is read-only at this stage. No historical records are modified.

## Requirements

- WordPress with PHP 8.1+
- MySQL/MariaDB supported by the host
- Divi-compatible shortcode integration

## Installation

Upload this plugin to `wp-content/plugins/lewes-forum/` and activate it in WordPress.

The activation routine creates separate tables for forum accounts, votes, reports, moderation history and post moderation state. It does not alter or import the legacy forum table.

## Shortcode

Add `[lewes_forum]` to a WordPress page.

## Development stages

1. Plugin foundation, independent forum tables, shortcode and admin diagnostics.
2. Read-only legacy archive adapter after schema/relationship verification.
3. Forum registration, login, posting and replies.
4. Reports, moderation, suspension and audit trail.
5. Original visual recreation and responsive refinements.

## Safety

The plugin must never expose legacy email addresses, IP addresses or internal user identifiers publicly. Historical data remains unchanged unless a separately reviewed migration explicitly authorises a change.
