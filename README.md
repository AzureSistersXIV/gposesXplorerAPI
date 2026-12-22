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

## GitHub Actions

The `Environment tests` workflow runs independent jobs for each GitHub
environment: performance, sit, uat, qa, security, chaos, alpha, and beta.
They run the matching performance, HTTP integration, business integration,
full QA, security, traffic, unit, and full beta suites, respectively. CI
creates isolated screenshot and classification fixtures before running tests,
so the suites do not depend on private or ignored screenshot data.

After all environment jobs finish, the workflow sends one Discord summary with
each environment's result. Configure a repository Actions secret named
`DISCORD_WEBHOOK_URL` with a rotated Discord webhook URL to enable delivery.
