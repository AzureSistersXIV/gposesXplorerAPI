# _GposesAPI
API gposes

## Screenshot statistics

`GET /api/stats.php` returns statistics for PNG, JPEG, JPG, and GIF screenshots
under each first-level folder in `screenshots/`. The JSON response includes the
total count, counts by SFW/NSFW classification, source folder, image type, and
resolution (width × height). Screenshots not covered by `api/sfw.json` are
included in the `kind.unclassified` count; unreadable image dimensions are
reported as `unknown`. Results are cached for 15 minutes, so screenshot changes
may take up to 15 minutes to appear. Image dimensions are cached separately by file path, size,
and modification time to avoid rereading unchanged image headers when the
statistics response cache expires.
