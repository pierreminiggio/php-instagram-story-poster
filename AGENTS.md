# AGENTS.md

Working rules and accumulated knowledge for **instagram-story-poster** (`pierreminiggio/instagram-story-poster`), the Composer package that posts Instagram stories. It is used as a dependency by the owner's other projects (for instance annotated-sky-content-manager, whose own `AGENTS.md` these rules are modelled on).

> Merge this file with anything already in this repository's own `AGENTS.md` / `README.md` rather than replacing it, and correct any detail that the code contradicts: the code wins.

## Delivery workflow (mandatory, every time changes are made)

1. **Return a zip of the changes**: every file **created or edited**, under its proper relative path from the project root, no extra top-level folder, so it can be dragged and dropped onto the project. Even if only one file changed. Do not include unchanged files.
2. **List deletions as `rm` commands in chat** (paths relative to the project root), or say explicitly that there is nothing to delete.
3. **Say whether a database migration is needed**: this package has no database, so the answer is "none" unless that ever changes.
4. **Rehearse the delivery**: unzip all the zips delivered so far into a clean copy of the project, apply the `rm` commands, run the tests there. A zip that only works on top of the author's working copy is a broken delivery.
5. **Composer**: allowed, but only `composer.json` is delivered (never `vendor/`, never a lock file nobody asked for). When `require` changes, say that `composer update --lock` has to be run, since the lock file is not delivered.
6. **Say what was not tested.** The tests use fakes: whatever only a real Instagram account, a real token or a real GitHub run can prove (a first real story, a first real fallback) is listed as still to confirm.

## Development method

- **TDD**: red (a failing test that describes the behaviour or reproduces the bug), green (minimum code), refactor. No behaviour change without a test. Tests ship in the same zip as the code they cover.
- **PHP 8.0 minimum** (`"php": ">=8.0.0"`; the owner's production is 8.0.6): avoid PHP 8.1+ syntax (enums, readonly properties, `new` in initialisers, first-class callable syntax, pure intersection types, never return type, fibers). Check each new construct against 8.0.
- **Tests**: PHPUnit `^9.5` (`composer test`). Test namespace `PierreMiniggio\InstagramStoryPosterTest\` lives in `tests/`; fakes live in `tests/Support/`. Data providers are instance methods (PHPUnit 9).
- **Secrets never appear in chat, in tests or in committed files.** The Instagram access token, the GitHub token and the Meta App Secret are passed in by the caller and never stored by the package. Tests use dummy values (`TOKEN`), and a test checks that a failure message never holds the token. When a new setting is introduced, tell the owner where the calling project must pass it and give a dummy example value.
- Keep logic pure and injectable (the Graph API client, the historical uploader, the sleep) so it can be unit-tested without network. Never call the network or `sleep()` from a test.

## What this package does

`InstagramStoryPoster::upload()` posts Instagram stories and returns their IDs. There are two ways, tried in this order:

1. **The Instagram Graph API** (`src/Api/`), used whenever the caller passes an `ApiStoryRequest` (the account's settings and the stories' public URLs). Per story: a `STORIES` container (`image_url` or `video_url`), a wait until its `status_code` is `FINISHED`, then `media_publish`.
2. **The historical way** (`GithubActionStoryUploader`, behind the `HistoricalStoryUploader` interface): it starts the `upload-story.yml` workflow of a GitHub repository with the `pierreminiggio/github-action-run-starter-and-artifact-downloader` package (`^4.0`) and reads the story IDs from the artifact. Its inputs, workflow name and behaviour are unchanged.

Without an `ApiStoryRequest`, only the historical way runs, exactly as before the API existed (the new argument is last and optional).

### Fallback rules (the pits)

- **A second upload must never post the stories twice.** The historical way takes over only when `ApiStoryUploadException::shouldFallBack()` is true: no story is certainly live (`getPublishedIds()` is empty) **and** the failed call cannot have been carried out (`mayHavePublished()` is false).
- Everything that fails while *preparing* a story (container creation, status check, `ERROR` / `EXPIRED`, not ready in time) may fall back: nothing is live because of it.
- A `media_publish` that the Graph API **answered with an error** (an error code above 0) was refused: it may fall back. A `media_publish` with a network error, a timeout or an unreadable answer (`GraphException::isDefinitiveAnswer()` false) may have gone through: it is **not** followed by a fallback, and the exception is thrown as is.
- With several stories, a failure after the first one went live never falls back; the IDs already live are in `getPublishedIds()`.
- When both ways fail, the exception holds both messages. `ApiStoryUploadException` extends `InstagramStoryPosterException`, so callers catching the latter keep working.
- The optional `onApiFailure` callback of the constructor is called with the API failure just before the fallback runs (that is where a caller logs it).

### Things that differ between the two ways

- **Story IDs do not look the same**: the historical way returns IDs like `2629555640187552951_48999204161`, the Graph API returns media IDs (a plain number). A caller that stores or compares IDs must accept both.
- The Graph API fetches each picture (JPEG) or video from its **public https URL**: local paths and http URLs are refused (`StoryMedia`).
- `InstagramApiSettings` defaults to `https://graph.facebook.com` and `v23.0` (what annotated-sky-content-manager uses); `graphHost` can be `https://graph.instagram.com` for an Instagram Login token.
- Getting the token and the user ID: `docs/instagram-api-setup.md`.

## Operational reminders (things that are easy to forget)

- A story that is never ready is waited for `imageChecks` (12) or `videoChecks` (60) times, `waitSeconds` (5) apart, then the API way fails and may fall back; tune these in the `ApiStoryUploader` constructor, not with a global timeout.
- A failure must never leave junk behind: the historical way deletes its GitHub run after downloading (`deleteAfterDownloading: true`) and the downloaded artifact file after reading it.

## Ideas not started

Stories with link or mention stickers (not available through the API as of the last check: confirm before promising it); finding a story whose publication answer was lost (the stories endpoint of the account) instead of refusing the fallback; a dry-run mode that prints the calls the way the content manager's `--check-urls` does.
