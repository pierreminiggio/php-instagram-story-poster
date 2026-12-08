Install using composer :
```
composer require pierreminiggio/instagram-story-poster
```

## Posting stories

`InstagramStoryPoster::upload()` returns the IDs of the stories it posted. It has two ways of doing it, tried in this order:

1. **The Instagram Graph API**, when you give it an `ApiStoryRequest`.
2. **The historical way**, a GitHub Action (`upload-story.yml`) run through
   `pierreminiggio/github-action-run-starter-and-artifact-downloader`. It runs when no `ApiStoryRequest` is given, and as
   a fallback when the API way fails.

```php
use PierreMiniggio\InstagramStoryPoster\Api\ApiStoryRequest;
use PierreMiniggio\InstagramStoryPoster\Api\InstagramApiSettings;
use PierreMiniggio\InstagramStoryPoster\Api\StoryMedia;
use PierreMiniggio\InstagramStoryPoster\InstagramStoryPoster;

$ids = (new InstagramStoryPoster())->upload(
    'github-token',
    'github-owner',
    'github-repo',
    inputs: ['whatever' => 'the workflow expects'],
    api: new ApiStoryRequest(
        new InstagramApiSettings('instagram-user-id', 'instagram-access-token'),
        [
            StoryMedia::image('https://example.com/stories/one.jpg'),
            StoryMedia::video('https://example.com/stories/two.mp4'),
        ]
    )
);
```

The `ApiStoryRequest` is the last, optional argument: calls that do not pass it behave exactly as before.
Getting the user ID and the access token: [docs/instagram-api-setup.md](docs/instagram-api-setup.md).

### Fallback, and why it is careful

If the API way fails, the GitHub Action upload takes over, **unless a story may already be live**: running it then
would post the stories twice. That is the case when a story was already published (several stories, one of them fails)
or when the publication call was lost on the network. Then an `ApiStoryUploadException` is thrown instead: it extends
`InstagramStoryPosterException`, and `getPublishedIds()` gives the stories that are certainly live.

To log API failures that were saved by the fallback, give the constructor a callback:

```php
new InstagramStoryPoster(onApiFailure: function (ApiStoryUploadException $e): void {
    error_log('Story API failed, falling back: ' . $e->getMessage());
});
```

When both ways fail, the exception message holds both reasons.

### Good to know

- The Graph API returns plain media IDs, while the GitHub Action way returns IDs like `2629555640187552951_48999204161`.
- Instagram downloads the story from its **public https URL** (a JPEG for a picture), it is not uploaded from your machine.
- Settings default to `https://graph.facebook.com` and `v23.0`; pass `apiVersion` and `graphHost` to change them
  (`https://graph.instagram.com` for an Instagram Login token).

## Tests

```
composer test
```
