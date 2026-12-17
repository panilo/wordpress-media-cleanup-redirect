# WordPress Media Cleanup Redirect

Finds media by **title** (the media friendly name, not the file name), detaches it from its parent post, adds a 301 redirect to a new URL with the [Redirection](https://wordpress.org/plugins/redirection/) plugin, and deletes the media.

Every run is a **dry-run** first. Nothing changes until you confirm.

## What it does

For each media item whose title contains the pattern (case-insensitive):

1. **Detach**: sets the parent to none.
2. **Redirect**: creates a 301 redirect to your new URL, in the Redirection default group. It redirects two source URLs:
   - the file URL, for example `/wp-content/uploads/2024/05/catalogo.pdf`;
   - the attachment page, for example `/my-post/catalogo-wedding/`.

   A source that already has a redirect is skipped.
3. **Delete**: permanently deletes the media and its files. The deletion is skipped for an item if one of its redirects failed.

The redirect is created before the deletion because the web server serves existing files without WordPress. After the file is deleted, the request reaches WordPress and Redirection handles it. Your server must pass missing files to WordPress (the default for Apache with WordPress rewrite rules, and for Nginx with `try_files ... /index.php`).

## Requirements

- WordPress with the Redirection plugin active and set up (its database tables exist).
- PHP 7.4 or later.
- A pattern of at least 3 characters. The target is an absolute http(s) URL or a path that starts with `/`.

## Install

Copy this folder to `wp-content/plugins/` and activate it.

## Releases

GitHub Actions builds an installable ZIP for each push to `main`, pull request, and manual run. Download the ZIP from the workflow run.

To publish a release, update the version in the plugin header and `MCR_VERSION`. Merge the change to `main`. Create and publish a GitHub release with a matching tag, such as `v1.0.0`. The workflow builds a ZIP from that tag and attaches it to the published release. A tag that does not match the plugin header fails the build. The release remains published if the build fails.

## WP-CLI

```
wp mcr clean "<pattern>" --to=<url> [--mime=<mime>] [--group=<id>] [--exclude=<ids>] [--skip-attachment-page] [--keep-media] [--execute] [--yes]
```

| Option | Meaning |
| --- | --- |
| `--to` | New URL (required). |
| `--mime` | Only this mime type or prefix, for example `application/pdf` or `image`. Default: all media. |
| `--group` | Redirection group ID. Default: the Redirection default group. |
| `--exclude` | Comma-separated media IDs to leave untouched, for example `--exclude=12,15`. |
| `--skip-attachment-page` | Redirect only the file URL. |
| `--keep-media` | Detach and redirect only. Do not delete. |
| `--execute` | Apply the changes. Without it the command is a dry-run. |
| `--yes` | Skip the confirmation question on a real run. |

```
# Dry-run
wp mcr clean "catalogo wedding" --to=https://example.com/new-catalogo --mime=application/pdf

# Apply
wp mcr clean "catalogo wedding" --to=https://example.com/new-catalogo --mime=application/pdf --execute
```

## Admin page

Go to **Tools > Media Cleanup**. Fill in the form and click **Preview (dry-run)**. Every matching media item has a tick box, all ticked by default. Untick the ones you want to keep: they are not detached, redirected or deleted. Then click **Apply to selected**. The plan is built again on the server when you apply, and only matching media that you ticked is changed.

## Local testing

`dev/` has a Docker setup (WordPress, MariaDB, WP-CLI) with the plugin mounted from this folder. It needs Docker.

```
dev/setup.sh        # starts WordPress at http://localhost:8089 (admin / admin), installs Redirection, adds sample PDFs
docker compose -f dev/docker-compose.yml run --rm cli wp mcr clean "catalogo wedding" --to=https://example.com/new
dev/setup.sh down   # removes the containers and data
```

## Warning

**Back up the database and the uploads folder before a real run.** Deletion cannot be undone. Use `--keep-media` (or untick the delete option) to keep the files.
