# HyperBit Social REST API

The HyperBit Social API allows you to programmatically schedule and publish posts to your connected Facebook Pages, Instagram Business accounts, and YouTube channels.

## Authentication

All API requests require a personal access token. Create one at **Settings > API Tokens** in your HyperBit Social dashboard.

Include your token in the `Authorization` header:

```bash
Authorization: Bearer YOUR_API_TOKEN
```

### Token Security

- Tokens are shown only once at creation — save them securely
- Tokens can have optional expiration dates
- Revoke compromised tokens immediately from the dashboard
- Tokens are hashed before storage and cannot be retrieved

## Rate Limiting

The API is rate-limited to **60 requests per minute** per token. When exceeded, you'll receive a `429 Too Many Requests` response.

## Base URL

```
https://your-domain.com/api/v1
```

---

## Endpoints

### List Channels

Get all connected social accounts for the authenticated user.

```http
GET /api/v1/channels
```

#### Response

```json
{
  "data": [
    {
      "id": 1,
      "platform": "facebook_page",
      "name": "My Business Page",
      "username": "mybusinesspage"
    },
    {
      "id": 2,
      "platform": "instagram_business",
      "name": "My Instagram",
      "username": "myinstagram"
    },
    {
      "id": 3,
      "platform": "youtube",
      "name": "My YouTube Channel",
      "username": "@mychannel"
    }
  ]
}
```

#### Example

```bash
curl -X GET https://your-domain.com/api/v1/channels \
  -H "Authorization: Bearer YOUR_API_TOKEN"
```

---

### Deployed Version

Which commit is deployed, and whether the post-pull steps (migrations and caches) ran for it.

```http
GET /api/v1/version
```

#### Response

```json
{
  "data": {
    "commit": "6852091e4f...",
    "post_pull": {
      "up_to_date": true,
      "commit": "6852091e4f...",
      "applied_at": "2026-12-09T18:01:00+00:00",
      "steps": ["migrate", "config:cache", "route:cache", "view:cache"],
      "composer_lock_changed": false
    }
  }
}
```

---

### Create Post

Create and optionally schedule a new post.

```http
POST /api/v1/posts
```

#### Parameters

| Parameter | Type | Required | Description |
|-----------|------|----------|-------------|
| `content` | string | Yes | Post text content. Max 63,206 characters for Facebook, 2,200 for Instagram. Used as YouTube description. |
| `channel_ids` | array | Yes | Array of channel IDs to publish to |
| `image` | file | No | Image file upload (multipart/form-data). Max 10MB. JPG, PNG, GIF. |
| `image_url` | string | No | URL of image to download and attach. Max 10MB. JPG, PNG, GIF. |
| `video` | file | No* | Video file upload (multipart/form-data). Max 100MB. MP4, MOV, WebM, AVI, MKV. *Required for YouTube. For Facebook Pages and Instagram Business, video is published as a **Reel**. |
| `video_url` | string | No* | URL of video to download and attach. Max 100MB. *Required for YouTube if `video` is not provided. Also accepted for Facebook/Instagram Reels. |
| `youtube_title` | string | No | YouTube title (max 100). Defaults to the first line of `content`. |
| `youtube_privacy` | string | No | `public`, `unlisted`, or `private`. Default: `public`. |
| `youtube_tags` | array/string | No | Tags as JSON array or comma-separated string (max 15). |
| `youtube_made_for_kids` | boolean | No | YouTube “made for kids” flag. When omitted/`null`, uses the channel default (Accounts → YouTube settings), otherwise `false`. |
| `thumbnail` | file | No | Custom YouTube thumbnail upload (multipart). JPG or PNG, max 2MB. Applied via `thumbnails.set` after a successful video upload. |
| `thumbnail_url` | string | No | URL of a JPG/PNG thumbnail to download (max 2MB). Cannot be combined with `thumbnail`. |
| `first_comment` | string | No | Optional first comment posted on Facebook Page posts immediately after publish (max 8,000). Ignored for Instagram/YouTube. Useful for article links with UTM when the caption has no link. |
| `is_ai_generated` | boolean | No | Discloses AI-generated or AI-altered content on every selected network. Default: `false`. |
| `scheduled_at` | string | No | ISO 8601 datetime with timezone. If omitted, publishes immediately (YouTube is queued via scheduler). |

#### Notes

- **Instagram requires an image or video** — posts without `image`/`image_url` and without `video`/`video_url` will fail validation (`422`)
- **Facebook first comment** — when `first_comment` is set and a Facebook Page channel publishes successfully, the app calls Graph `POST /{post_id}/comments`. Photo posts use the feed `post_id` (not the photo object `id`). If the comment fails (e.g. missing `pages_manage_engagement`), the main post stays **published** and the channel includes `first_comment_error` / `warning`
- **AI label** — `is_ai_generated=true` is sent as `is_ai_generated` to Instagram and Facebook Reels, and as `status.containsSyntheticMedia` to YouTube. Facebook text and photo posts are labeled right after publishing by editing the post (Graph v27.0+); if that edit fails, the post stays **published** and the channel includes a `warning`. The label is only applied at publish time
- **Facebook/Instagram video = Reel** — when a video is attached, Facebook Pages use the Graph `video_reels` flow and Instagram uses `media_type=REELS` (with `share_to_feed=true`)
- **Facebook Reel upload** — prefers a **binary** upload of the local file to `rupload.facebook.com` (avoids Hostinger rate-limiting Meta’s `file_url` fetcher). `file_url` is only used for video-URL-only posts or as a single fallback, and always with an empty request body
- **Reel recommendations** — vertical **9:16**, about **3–90 seconds**, **MP4 H.264/AAC**. Instagram still requires a publicly reachable HTTPS `video_url` (e.g. `https://your-domain.com/storage/posts/videos/...`); ensure `php artisan storage:link` is in place
- **YouTube requires a video** — text/image-only posts targeting a YouTube channel will fail validation
- Either `image` or `image_url` can be provided, not both
- Either `video` or `video_url` can be provided, not both
- Either `thumbnail` or `thumbnail_url` can be provided, not both
- If `thumbnails.set` fails after the video upload (e.g. channel not verified for custom thumbnails), the post still counts as **published** and the channel entry includes a `warning` with YouTube’s error message
- `scheduled_at` must be in the future
- YouTube uploads are processed by the scheduler (`posts:publish-due`) to respect shared hosting timeouts
- Videos from **unverified Google API projects** are forced to **private** until Google completes the API audit
- Custom thumbnails require a **verified** YouTube channel; `thumbnails.set` uses the existing `youtube.upload` OAuth scope (no reconnect required for this feature)

#### Meta permissions (Facebook / Instagram)

Publishing Reels uses the same Meta permissions this app already requests:

- Facebook Page: `pages_manage_posts`, `pages_read_engagement`, `pages_manage_engagement`, `pages_read_user_content` (plus `pages_show_list` to list Pages)
- Instagram Business: `instagram_content_publish`, `instagram_manage_comments` (with `instagram_basic` / `business_management` for account linking)

`pages_manage_engagement` is required for `first_comment` and for posting/replying to Facebook comments. `pages_read_user_content` is required to **read** Facebook Page comments. `instagram_manage_comments` is required to list, post, and reply to Instagram comments. If those permissions were missing from your Meta Login Configuration, add them there and have users reconnect.

#### Response

```json
{
  "message": "Post scheduled successfully.",
  "data": {
    "id": 123,
    "content": "Hello, world!",
    "first_comment": "Read more: https://example.com/article?utm_source=facebook",
    "media_url": "https://your-domain.com/storage/posts/abc123.jpg",
    "status": "scheduled",
    "scheduled_at": "2026-12-15T10:00:00+00:00",
    "published_at": null,
    "created_at": "2026-12-05T15:30:00+00:00",
    "channels": [
      {
        "channel_id": 1,
        "platform": "facebook_page",
        "name": "My Business Page",
        "status": "pending",
        "platform_post_id": null,
        "permalink": null,
        "error": null,
        "warning": null,
        "first_comment_id": null,
        "first_comment_error": null,
        "published_at": null
      }
    ]
  }
}
```

#### Status Codes

- `201 Created` — Post created successfully
- `422 Unprocessable Entity` — Validation failed

#### Examples

**Schedule a text post to Facebook:**

```bash
curl -X POST https://your-domain.com/api/v1/posts \
  -H "Authorization: Bearer YOUR_API_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "content": "Check out our new product launch!",
    "channel_ids": [1],
    "scheduled_at": "2026-12-15T10:00:00-05:00"
  }'
```

**Publish a Facebook image with a first comment (link + UTM):**

```bash
curl -X POST https://your-domain.com/api/v1/posts \
  -H "Authorization: Bearer YOUR_API_TOKEN" \
  -F "content=New photo from the event!" \
  -F "channel_ids[]=1" \
  -F "image=@/path/to/photo.jpg" \
  -F "first_comment=Full story: https://example.com/event?utm_source=facebook&utm_medium=first_comment"
```

**Publish immediately with uploaded image:**

```bash
curl -X POST https://your-domain.com/api/v1/posts \
  -H "Authorization: Bearer YOUR_API_TOKEN" \
  -F "content=New photo from the event!" \
  -F "channel_ids[]=1" \
  -F "channel_ids[]=2" \
  -F "image=@/path/to/photo.jpg"
```

**Schedule Instagram post with image URL:**

```bash
curl -X POST https://your-domain.com/api/v1/posts \
  -H "Authorization: Bearer YOUR_API_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "content": "Beautiful sunset today! #photography",
    "channel_ids": [2],
    "image_url": "https://example.com/sunset.jpg",
    "scheduled_at": "2026-12-15T18:00:00Z"
  }'
```

**Schedule a Facebook/Instagram Reel:**

```bash
curl -X POST https://your-domain.com/api/v1/posts \
  -H "Authorization: Bearer YOUR_API_TOKEN" \
  -F "content=Behind the scenes #reels" \
  -F "channel_ids[]=1" \
  -F "channel_ids[]=2" \
  -F "video=@/path/to/vertical-reel.mp4" \
  -F "scheduled_at=2026-12-15T18:00:00Z"
```

**Queue a YouTube video upload:**

```bash
curl -X POST https://your-domain.com/api/v1/posts \
  -H "Authorization: Bearer YOUR_API_TOKEN" \
  -F "content=Product demo walkthrough" \
  -F "channel_ids[]=3" \
  -F "youtube_title=Product Demo" \
  -F "youtube_privacy=unlisted" \
  -F "youtube_tags=demo,product" \
  -F "youtube_made_for_kids=true" \
  -F "thumbnail=@/path/to/thumb.jpg" \
  -F "video=@/path/to/video.mp4"
```

---

### Update Post

Update a draft or scheduled post (YouTube fields, video, thumbnail, schedule, channels).

```http
PATCH /api/v1/posts/{id}
PUT /api/v1/posts/{id}
```

Accepts `is_ai_generated` (kept as is when omitted) and the same YouTube fields as create (`youtube_made_for_kids`, `thumbnail`, `thumbnail_url`, etc.). Set `remove_thumbnail=true` to clear an existing custom thumbnail. Only posts that can still be edited (`draft` / `scheduled`) are accepted.

---

### Get Post

Retrieve details of a specific post.

```http
GET /api/v1/posts/{id}
```

#### Response

```json
{
  "data": {
    "id": 123,
    "content": "Hello, world!",
    "is_ai_generated": false,
    "media_url": "https://your-domain.com/storage/posts/abc123.jpg",
    "video_url": null,
    "youtube_title": null,
    "youtube_privacy": "public",
    "youtube_tags": null,
    "youtube_made_for_kids": null,
    "thumbnail_url": null,
    "status": "published",
    "scheduled_at": "2026-12-15T10:00:00+00:00",
    "published_at": "2026-12-15T10:00:15+00:00",
    "created_at": "2026-12-05T15:30:00+00:00",
    "channels": [
      {
        "channel_id": 1,
        "platform": "facebook_page",
        "name": "My Business Page",
        "status": "published",
        "platform_post_id": "12345678_87654321",
        "permalink": "https://www.facebook.com/mybusinesspage/posts/87654321",
        "error": null,
        "warning": null,
        "published_at": "2026-12-15T10:00:15+00:00"
      }
    ]
  }
}
```

#### Post Statuses

| Status | Description |
|--------|-------------|
| `draft` | Saved but not scheduled |
| `scheduled` | Waiting for scheduled time |
| `publishing` | Currently being published |
| `published` | Successfully published to all channels |
| `failed` | Publishing failed on one or more channels |
| `cancelled` | Cancelled before publishing |

#### Channel Statuses

| Status | Description |
|--------|-------------|
| `pending` | Waiting to be published |
| `publishing` | Currently publishing (Instagram container processing) |
| `published` | Successfully published |
| `failed` | Publishing failed — check `error` field |

`youtube_made_for_kids` on the post is `null` when the channel default should be used. Channel responses may include `warning` (non-fatal), e.g. when a custom thumbnail could not be applied after a successful YouTube upload.

`GET /api/v1/channels` includes `youtube_made_for_kids` for YouTube channels (the per-channel default).

#### Example

```bash
curl -X GET https://your-domain.com/api/v1/posts/123 \
  -H "Authorization: Bearer YOUR_API_TOKEN"
```

---

### Comments (Facebook Pages & Instagram Business)

Manage comments on already-published posts. Responses are normalized across platforms (`id`, `message`, `author`, `created_at`, `like_count`, `reply_count`, `platform`, `replies`, plus `raw` metadata).

**Required Meta scopes**

| Platform | Read comments | Post / reply |
|----------|---------------|--------------|
| Facebook Page | `pages_read_user_content` (and typically `pages_read_engagement`) | `pages_manage_engagement` |
| Instagram Business | `instagram_manage_comments` | `instagram_manage_comments` |

> **Facebook photo posts**: HyperBit stores the feed story `post_id` (not the photo object `id`) as `platform_post_id`. Always use that feed id when calling Graph comment endpoints — matching how `first_comment` is published.

---

#### List comments on a HyperBit post channel

Uses the stored `platform_post_id` for a published Facebook/Instagram channel on the post.

```http
GET /api/v1/posts/{postId}/channels/{channelId}/comments
```

##### Query parameters

| Parameter | Type | Required | Description |
|-----------|------|----------|-------------|
| `limit` | integer | No | 1–100 (default 25) |
| `after` | string | No | Graph pagination cursor |
| `before` | string | No | Graph pagination cursor |
| `include_replies` | boolean | No | Include nested replies when available (default `true`) |

##### Response

```json
{
  "data": [
    {
      "id": "comment_123",
      "message": "Great post!",
      "author": {
        "id": "user_1",
        "name": "Jane Doe",
        "username": null
      },
      "created_at": "2026-12-19T12:00:00+0000",
      "like_count": 2,
      "reply_count": 1,
      "platform": "facebook_page",
      "parent_id": null,
      "replies": [
        {
          "id": "comment_456",
          "message": "Thanks!",
          "author": { "id": "page_1", "name": "My Page", "username": null },
          "created_at": "2026-12-19T12:05:00+0000",
          "like_count": 0,
          "reply_count": 0,
          "platform": "facebook_page",
          "parent_id": null,
          "replies": [],
          "raw": {}
        }
      ],
      "raw": {
        "from": { "id": "user_1", "name": "Jane Doe" },
        "username": null,
        "comment_count": 1
      }
    }
  ],
  "meta": {
    "platform": "facebook_page",
    "platform_post_id": "12345678_87654321",
    "channel_id": 1,
    "paging": {
      "cursors": { "before": "abc", "after": "xyz" },
      "next": null,
      "previous": null
    }
  }
}
```

##### Status codes

- `200 OK`
- `404` — Post or channel not found / not owned
- `422` — Channel not published, missing `platform_post_id`, or unsupported platform (e.g. YouTube)
- `401` / `403` / `429` / `502` — Meta token, permission, rate-limit, or upstream errors (see Error Responses)

---

#### Post a comment on a HyperBit post channel

```http
POST /api/v1/posts/{postId}/channels/{channelId}/comments
```

```json
{ "message": "Thanks for reading — full article: https://example.com/a?utm_source=fb" }
```

| Parameter | Type | Required | Description |
|-----------|------|----------|-------------|
| `message` | string | Yes | Comment body (max 8,000) |

##### Response (`201`)

```json
{
  "message": "Comment posted successfully.",
  "data": {
    "id": "comment_789",
    "message": "Thanks for reading — full article: https://example.com/a?utm_source=fb",
    "author": null,
    "created_at": null,
    "like_count": null,
    "reply_count": 0,
    "platform": "facebook_page",
    "parent_id": null,
    "replies": [],
    "raw": { "id": "comment_789" }
  }
}
```

---

#### Reply to a comment (HyperBit post channel)

Facebook: Graph `POST /{comment_id}/comments`. Instagram: Graph `POST /{comment_id}/replies`.

```http
POST /api/v1/posts/{postId}/channels/{channelId}/comments/{commentId}/replies
```

```json
{ "message": "Appreciate the feedback!" }
```

---

#### List / post comments by channel + remote post ID

Same behavior without a HyperBit post record — pass the Facebook feed `post_id` or Instagram `ig_media_id` directly.

```http
GET  /api/v1/channels/{channelId}/posts/{platformPostId}/comments
POST /api/v1/channels/{channelId}/posts/{platformPostId}/comments
```

`platformPostId` may include underscores (Facebook `{pageId}_{postId}`).

Query/body parameters match the post-channel endpoints above.

---

#### Reply by channel + comment ID

```http
POST /api/v1/channels/{channelId}/comments/{commentId}/replies
```

```json
{ "message": "Appreciate the feedback!" }
```

##### Examples

```bash
# List comments on a published HyperBit post channel
curl -X GET "https://your-domain.com/api/v1/posts/123/channels/1/comments?limit=25" \
  -H "Authorization: Bearer YOUR_API_TOKEN"

# Comment on Instagram media via channel + media ID
curl -X POST https://your-domain.com/api/v1/channels/2/posts/17841400000000000/comments \
  -H "Authorization: Bearer YOUR_API_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"message":"Thanks for watching!"}'

# Reply to a Facebook comment
curl -X POST https://your-domain.com/api/v1/channels/1/comments/comment_123/replies \
  -H "Authorization: Bearer YOUR_API_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"message":"Glad you liked it!"}'
```

---

### Cancel Post

Cancel a scheduled post. Only works for posts with `scheduled` status.

```http
DELETE /api/v1/posts/{id}
```

#### Response

```json
{
  "message": "Post cancelled successfully."
}
```

#### Status Codes

- `200 OK` — Post cancelled
- `404 Not Found` — Post not found
- `422 Unprocessable Entity` — Post cannot be cancelled (not scheduled)

#### Example

```bash
curl -X DELETE https://your-domain.com/api/v1/posts/123 \
  -H "Authorization: Bearer YOUR_API_TOKEN"
```

---

## Error Responses

All errors follow a consistent format:

```json
{
  "message": "Validation failed.",
  "errors": {
    "content": ["The content field is required."],
    "channel_ids": ["The channel ids field is required."]
  }
}
```

### Common Errors

| Code | Message | Description |
|------|---------|-------------|
| 401 | Unauthenticated. | Missing or invalid Authorization header |
| 401 | Invalid token. | Token not found in database |
| 401 | Token expired. | Token has passed its expiration date |
| 401 | (Meta) session expired | Facebook/Instagram access token expired — reconnect the channel |
| 403 | (Meta) permission denied | Missing scopes such as `pages_manage_engagement`, `pages_read_user_content`, or `instagram_manage_comments` — update Login Configuration and reconnect |
| 404 | Post not found. | Post doesn't exist or belongs to another user |
| 422 | Validation failed. | Request parameters are invalid |
| 429 | Too Many Requests | Rate limit exceeded (API or Meta) |
| 502 | Meta upstream error | Unexpected Graph API failure |

Meta comment errors include an `error` object with `code`, `type`, `subcode`, and `detail` (Meta's message).

---

## Platform-Specific Notes

### Facebook Pages

- Text-only posts are supported
- Maximum content length: 63,206 characters
- Images must be publicly accessible URLs or uploaded directly
- **Video posts are published as Reels** via Graph `/{page-id}/video_reels` (`upload_phase=start` → rupload binary bytes → `finish` with `video_state=PUBLISHED`)
- Binary upload is the primary rupload method (raw `application/octet-stream` body, up to 100MB). `file_url` is a fallback for URL-only videos and must send an empty body (not JSON `[]`)
- Recommended Reel format: vertical 9:16, ~3–90 seconds, MP4 H.264/AAC
- Optional `first_comment` posts a Page comment immediately after publish (`POST /{post_id}/comments`); comment failures do not fail the main post
- Comment management: list (`GET /{post_id}/comments`), post, and reply via API v1 / UI
- Permissions: `pages_manage_posts`, `pages_read_engagement`, `pages_manage_engagement` (first comments + write), `pages_read_user_content` (read comments)

### Instagram Business

- **An image or video is required** — text-only posts will fail validation
- Maximum caption length: 2,200 characters
- Supported image formats: JPG, PNG, GIF (max 10MB)
- **Video posts are published as Reels** (`media_type=REELS`, public HTTPS `video_url`, `share_to_feed=true`). Meta fetches the file from your server; Hostinger may return HTTP 429 to that fetcher — errors mentioning fetch/429 are surfaced clearly and container creation is retried once
- Recommended Reel format: vertical 9:16, ~3–90 seconds, MP4 H.264/AAC
- Media is processed asynchronously; `publishing` status indicates container processing
- Comment management: list (`GET /{ig_media_id}/comments`), post (`POST .../comments`), reply (`POST /{comment_id}/replies`)
- Permissions: `instagram_content_publish`, `instagram_manage_comments`

### YouTube

- **Videos are required** — text/image-only posts will fail validation with a clear error
- Title: required (defaults from first line of `content`, max 100 characters)
- Description: taken from `content`
- Privacy: `public` (default), `unlisted`, or `private`
- Optional tags (max 15)
- Supported formats: MP4, MOV, WebM, AVI, MKV
- Maximum video size: 100MB (shared hosting upload limits)
- Uploads use the YouTube resumable upload protocol and run via the scheduler
- Resulting permalink: `https://www.youtube.com/watch?v=VIDEO_ID` (or `/shorts/ID` when applicable)
- **Quota**: YouTube Data API daily quota — `403 quotaExceeded` returns a clear error
- **Reconnect**: invalid/expired refresh tokens ask the user to reconnect the channel
- **Unverified projects**: videos are forced to private until Google completes the API audit

---

## Webhooks (Coming Soon)

Future versions will support webhooks for:
- Post published successfully
- Post publishing failed
- Token expiration warnings

---

## Support

For API issues or questions, open an issue on [GitHub](https://github.com/kaiser5474/hyperbit-social).
