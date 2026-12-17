=== Media Cleanup Redirect ===
Stable tag: 1.0.5
Tested up to: 7.2
Requires PHP: 7.4
License: MIT
License URI: https://opensource.org/license/mit

Finds media by title pattern, detaches it, adds a 301 redirect through Redirection, and deletes it.

== Description ==

Media Cleanup Redirect finds media items by title pattern. It detaches each item from its parent post, creates a 301 redirect through the Redirection plugin, and deletes the item.

Each run starts with a dry run. The plugin changes media only after you confirm.

== Requirements ==

* WordPress with the Redirection plugin active and set up.
* PHP 7.4 or later.
* A title pattern of at least 3 characters.

== Installation ==

1. Copy the `media-cleanup-redirect` folder to `/wp-content/plugins/`.
2. Activate Media Cleanup Redirect in the Plugins page.
3. Go to Tools > Media Cleanup to preview and apply a run.

== WP-CLI ==

Run `wp mcr clean "<pattern>" --to=<url>` to preview matching media.
Add `--execute` to apply the changes.
