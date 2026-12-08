# Instagram API setup: account, Meta app, token, user ID

How to get what `InstagramApiSettings` needs: an **Instagram user ID** and an **access token** that may publish. The
steps are the ones used by annotated-sky-content-manager (`docs/instagram-setup.md` there has the long version with
screenshots' worth of detail); Meta changes these screens often, so the names below may drift.

```php
use PierreMiniggio\InstagramStoryPoster\Api\ApiStoryRequest;
use PierreMiniggio\InstagramStoryPoster\Api\InstagramApiSettings;
use PierreMiniggio\InstagramStoryPoster\Api\StoryMedia;

$api = new ApiStoryRequest(
    new InstagramApiSettings('17841...', 'the-access-token'),
    [StoryMedia::image('https://example.com/stories/one.jpg')]
);
```

Never commit the token or the App Secret, never paste them in a chat, an issue or a commit.

## What you need first

- An Instagram account, **professional** (Creator or Business) and **public**: in the mobile app, Settings and activity,
  Account type and tools, Switch to professional account.
- A Meta developer account (developers.facebook.com) and a **business portfolio** (business.facebook.com/settings).
- The pictures or videos of the stories on a public **HTTPS** host (valid certificate): Instagram downloads them itself.

## 1. Add the Instagram account to the business portfolio

business.facebook.com/settings, **Accounts**, **Instagram accounts**, **Add**, log in with the Instagram account. On the
confirmation screen leave the toggle that adds the profile to the People list **off**.

## 2. Create the Meta app

developers.facebook.com, **Create app**, use case **Other**, app type **Business**, connect the portfolio. Keep it in
**development** mode: the account belongs to your portfolio and you are its admin, so no App Review is needed for your
own account. Note the **App ID** and the **App Secret** (App settings, Basic).

## 3. Create the login configuration

**Facebook Login for Business**, **Configurations**, **Create configuration**:

| Step | Choose |
|---|---|
| Login variant | **General** |
| Access token | **System user access token**, expiry **Never** |
| Assets | **Instagram accounts** only, "required item" ticked |
| Permissions | `instagram_basic` and `instagram_content_publish` only |

Note the **configuration ID**, and register a **redirect URL** (Instagram product, API setup): any HTTPS address you
control; the page does not need to exist.

## 4. Get the code, then the token

Open in a browser (replace the three values), pick the portfolio and the Instagram account, accept:

```
https://www.facebook.com/dialog/oauth?client_id=APP_ID&config_id=CONFIG_ID&response_type=code&redirect_uri=REDIRECT_URL
```

The browser lands on the redirect URL (an error page is fine): copy the `code=...` value from the address bar. It works
**once** and expires within minutes, so exchange it at once:

```
https://graph.facebook.com/v23.0/oauth/access_token?client_id=APP_ID&client_secret=APP_SECRET&redirect_uri=REDIRECT_URL&code=THE_CODE
```

`access_token` in the answer is your token (a system-user token that does not expire). The `redirect_uri` must be
identical to the registered one, trailing slash included. The App Secret went through a browser URL: reset it afterwards
(App settings, Basic, Reset) if you like.

## 5. Find the Instagram user ID

```
https://graph.facebook.com/v23.0/me/assigned_instagram_accounts?access_token=YOUR_TOKEN
```

The `id` of the account is the user ID.

## Troubleshooting

| What you see | Cause and fix |
|---|---|
| Instagram dropdown is empty in the login dialog | The account is not in the portfolio (step 1) or is not a professional account. |
| The dialog asks to create an ad account | The configuration includes ads assets or permissions: use a lean one (step 3). |
| "Invalid verification code" or "code has been used" | The code is single-use and short-lived: redo the login, then exchange it at once. |
| "redirect_uri does not match" | The URL differs from the registered one (trailing slash, http vs https). |
| Graph API error 190 | Token revoked or expired, or the account left the portfolio: redo steps 4 and 5. |
| Container in `ERROR` | Instagram could not use the file: it must be reachable over HTTPS without login, and a JPEG for a picture. |

When the API way fails, `InstagramStoryPoster` falls back to the GitHub Action upload on its own (see the README).
