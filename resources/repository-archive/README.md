# Content repository snapshot

This archive contains the site's exported content at the revision named in
`repository-snapshot.json`. The TAR.GZ and ZIP downloads contain the same files.
Git history, application code and private instance configuration are not included.
The generated `fastmod-scores.txt` supplement contains completed named Fastmod
probabilities, post/content/rubric identifiers and original timestamps. It is
available to everyone who can download this archive. Jobs, failures, provider
exchanges, secrets, policies and suppression decisions are excluded.

## Read the content

Open files in `records/` with a text editor. Record headers identify the item and
its relationships; post text follows the headers. Common directories include:

- `posts/`: threads and replies, including references to attached images.
- `identity/` and `public-keys/`: identity records and public signing keys.
- `instance/`: published instance information.
- `post-timestamps/`: dates supplied for older posts without a recorded date.

Other directories contain supporting records. Which directories are present
depends on the source instance. Keep the records unchanged if you intend to verify
or restore this snapshot's image backup.

## Use the content in another instance

Install the [application](https://github.com/gulkily/v3) separately and follow its
setup instructions. Normal instance import transfers compatible scores automatically:

```sh
./v3 import-instance https://source.example --dry-run
./v3 import-instance https://source.example
```

Existing destination scores win; content and rubric revisions must match.
Imported assessments are advisory, not signatures or independent verification.
Older archives without the supplement still work. For a saved TAR.GZ snapshot,
serve it at `/downloads/repository.tar.gz` on a temporary local HTTP server and
use that server's base URL with `import-instance`; this keeps the supplement.

The older local `import-repository` workflow below transfers records only, not
scores. To use it with this download, extract it first. The local importer
expects `records/` at the archive root, so create a separate import archive from
the extracted `repository/` directory, leaving the original snapshot unchanged:

```sh
tar -czf /backups/content-import.tar.gz -C /path/to/extracted/repository records
```

From the application's directory, preview the import into an initialized
destination repository using explicit paths:

```sh
./v3 import-repository /backups/content-import.tar.gz /path/to/destination-repository /path/to/cache/index.sqlite3 --dry-run
```

Review the preview before repeating without `--dry-run`. The importer accepts
TAR.GZ, not ZIP; the preparation above works after extracting either download.
Importing records does not recreate the source instance's trusted Git history.
Conflicting or unsupported records
may need operator review. See the application's
[CLI reference](https://github.com/gulkily/v3/blob/main/docs/reference/v3_cli.md).

## Keep images with their matching snapshot

Image files are a separate `images.zip` download. Keep the content and image
archives with matching revision filenames together. `repository-snapshot.json`
identifies the source revision and checksums the records; do not edit or discard it.
If the site changes between downloads, refresh Backup and download both again.

If this snapshot contains `missing-images.txt`, the images it lists were missing
or damaged on the site when the backup was made. The records are complete, but
the image backup cannot include those files; restore them from an older image
backup or the original uploads.

Extract either content archive into an empty directory. With the application
installed, verify the image archive against the extracted `repository/` directory:

```sh
./v3 images verify /backups/images.zip /path/to/extracted/repository /path/to/cache/index.sqlite3
```

Verification does not install images. Older TAR image backups are also supported. Follow
[Image backup and recovery](https://github.com/gulkily/v3/blob/main/docs/runbooks/image_backup.md)
for restoration, image-store configuration and rebuild steps. If verification
reports a mismatch, use the original matching pair with unchanged records;
do not edit the manifest to make it pass.

## Backup limits

This is a content snapshot, not a complete site backup. Keep a separate full Git
backup and private configuration for exact instance recovery. A downloaded SQLite
index is derived data and cannot replace the content or image archives.
