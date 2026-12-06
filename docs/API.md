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
| `video` | file | No* | Video file upload (multipart/form-data). Max 100MB. MP4, MOV, WebM, AVI, MKV. *Required for YouTube. |
| `video_url` | string | No* | URL of video to download and attach. Max 100MB. *Required for YouTube if `video` is not provided. |
| `youtube_title` | string | No | YouTube title (max 100). Defaults to the first line of `content`. |
| `youtube_privacy` | string | No | `public`, `unlisted`, or `private`. Default: `public`. |
| `youtube_tags` | array/string | No | Tags as JSON array or comma-separated string (max 15). |
| `scheduled_at` | string | No | ISO 8601 datetime with timezone. If omitted, publishes immediately (YouTube is queued via scheduler). |

#### Notes

- **Instagram requires an image** — posts without `image` or `image_url` will fail validation
- **YouTube requires a video** — text/image-only posts targeting a YouTube channel will fail validation
- Either `image` or `image_url` can be provided, not both
- Either `video` or `video_url` can be provided, not both
- `scheduled_at` must be in the future
- YouTube uploads are processed by the scheduler (`posts:publish-due`) to respect shared hosting timeouts
- Videos from **unverified Google API projects** are forced to **private** until Google completes the API audit

#### Response

```json
{
  "message": "Post scheduled successfully.",
  "data": {
    "id": 123,
    "content": "Hello, world!",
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

**Queue a YouTube video upload:**

```bash
curl -X POST https://your-domain.com/api/v1/posts \
  -H "Authorization: Bearer YOUR_API_TOKEN" \
  -F "content=Product demo walkthrough" \
  -F "channel_ids[]=3" \
  -F "youtube_title=Product Demo" \
  -F "youtube_privacy=unlisted" \
  -F "youtube_tags=demo,product" \
  -F "video=@/path/to/video.mp4"
```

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
    "media_url": "https://your-domain.com/storage/posts/abc123.jpg",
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

#### Example

```bash
curl -X GET https://your-domain.com/api/v1/posts/123 \
  -H "Authorization: Bearer YOUR_API_TOKEN"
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
| 404 | Post not found. | Post doesn't exist or belongs to another user |
| 422 | Validation failed. | Request parameters are invalid |
| 429 | Too Many Requests | Rate limit exceeded |

---

## Platform-Specific Notes

### Facebook Pages

- Text-only posts are supported
- Maximum content length: 63,206 characters
- Images must be publicly accessible URLs or uploaded directly

### Instagram Business

- **Images are required** — text-only posts will fail validation
- Maximum caption length: 2,200 characters
- Supported formats: JPG, PNG, GIF
- Maximum image size: 10MB
- Images are processed asynchronously; `publishing` status indicates processing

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
