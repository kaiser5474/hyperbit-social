# HyperBit Social

<p align="center">
  <img src="public/favicon.svg" alt="HyperBit Social" width="80">
</p>

<p align="center">
  <strong>Open-source social media scheduler for Facebook, Instagram, and YouTube</strong>
</p>

<p align="center">
  <a href="#features">Features</a> •
  <a href="#quick-start">Quick Start</a> •
  <a href="#meta-app-setup">Meta App Setup</a> •
  <a href="#youtube-google-setup">YouTube / Google Setup</a> •
  <a href="#deployment">Deployment</a> •
  <a href="#roadmap">Roadmap</a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="License">
  <img src="https://img.shields.io/badge/php-8.2+-purple.svg" alt="PHP">
  <img src="https://img.shields.io/badge/laravel-12-red.svg" alt="Laravel">
</p>

---

**HyperBit Social** is a self-hostable Buffer alternative that lets you schedule and publish posts to Facebook Pages, Instagram Business accounts, and YouTube channels. Built with Laravel, it's designed to work on shared hosting without Redis or background workers.

> 📸 **Screenshots coming soon** - See the [demo](#) or deploy your own instance.

## Features

- 📅 **Schedule Posts** - Plan content in advance with timezone support
- 📱 **Multi-Platform** - Publish to Facebook Pages, Instagram, and YouTube
- 🖼️ **Image Support** - Upload and schedule visual content
- 🎬 **Video / Reels** - YouTube uploads plus Facebook Page & Instagram Reels
- ⚡ **Instant Publish** - Post immediately when needed
- 🔐 **Encrypted Tokens** - Access tokens encrypted at rest
- 🌐 **Bilingual** - Spanish and English interface
- 🚀 **Shared Hosting** - Works without Redis or workers
- 📖 **Open Source** - MIT licensed, customize freely

## Stack

- **Backend**: Laravel 12, PHP 8.2+
- **Database**: MySQL/MariaDB (or SQLite for development)
- **Frontend**: Tailwind CSS 4, Alpine.js
- **API**: Meta Graph API v22.0, YouTube Data API v3

## Quick Start

### Prerequisites

- PHP 8.2 or higher
- Composer
- Node.js 18+ (for building assets)
- MySQL/MariaDB or SQLite

### Installation

```bash
# Clone the repository
git clone https://github.com/kaiser5474/hyperbit-social.git
cd hyperbit-social

# Install PHP dependencies
composer install

# Install Node dependencies and build assets
npm install
npm run build

# Configure environment
cp .env.example .env
php artisan key:generate

# Edit .env with your Meta App credentials
# See "Meta App Setup" below

# Run migrations
php artisan migrate

# Start the development server
php artisan serve
```

Visit `http://localhost:8000` to see your installation.

## Meta App Setup

HyperBit Social uses the Meta Graph API for publishing. You'll need to create a Meta App:

### 1. Create the App

1. Go to [Meta for Developers](https://developers.facebook.com/)
2. Click **My Apps** → **Create App**
3. Select **Other** → **Business**
4. Name it "HyperBit Social" (or your preferred name)

### 2. Configure Use Cases

Add these products to your app:

- **Facebook Login for Business**
- **Instagram Graph API**
- **Pages API**

### 3. Create a Login Configuration (Required for Business Apps)

Business-type Meta Apps require a **Login Configuration** instead of passing scopes directly:

1. Go to **Facebook Login for Business** → **Configurations**
2. Click **Create configuration**
3. Select **User access token** as the token type
4. Add these permissions:
   - `pages_show_list`
   - `pages_manage_posts`
   - `pages_read_engagement`
   - `pages_manage_engagement`
   - `pages_read_user_content`
   - `instagram_basic`
   - `instagram_content_publish`
   - `instagram_manage_comments`
   - `business_management`
5. Save and copy the **Configuration ID**
6. Add to your `.env`: `META_LOGIN_CONFIG_ID=your_config_id`

> **Comments**: `pages_manage_engagement` + `pages_read_user_content` (Facebook) and `instagram_manage_comments` (Instagram) are required to list, post, and reply to comments via the API / UI. Existing connections must reconnect after you add these permissions.

> **Note**: The `email` permission is not used. Users are identified by their Facebook ID.

### 4. Configure OAuth Redirect

In **Facebook Login for Business** → **Settings**:

- **Valid OAuth Redirect URIs**: `https://your-domain.com/auth/facebook/callback`
- **Deauthorize Callback URL**: `https://your-domain.com/api/meta/data-deletion`
- **Data Deletion Request URL**: `https://your-domain.com/api/meta/data-deletion`

### 5. App Settings

In **Settings** → **Basic**:

- **App Domains**: `your-domain.com`
- **Privacy Policy URL**: `https://your-domain.com/privacy`
- **Terms of Service URL**: `https://your-domain.com/terms`

### 6. Environment Variables

Add to your `.env`:

```env
META_APP_ID=your_app_id
META_APP_SECRET=your_app_secret
META_LOGIN_CONFIG_ID=your_login_config_id
META_REDIRECT_URI=https://your-domain.com/auth/facebook/callback
META_GRAPH_VERSION=v22.0
```

### 7. Testing

Before App Review, only users with roles on your app can log in:

1. Go to **Roles** → **Roles**
2. Add testers with their Facebook account

## YouTube / Google Setup

HyperBit Social publishes to YouTube via the YouTube Data API v3 using plain HTTP (Laravel Http client) and Google’s resumable upload protocol. No Google PHP SDK is required.

### 1. Create a Google Cloud project

1. Go to [Google Cloud Console](https://console.cloud.google.com/)
2. Create a project (or select an existing one)
3. Enable **YouTube Data API v3** under APIs & Services → Library

### 2. Configure the OAuth consent screen

1. APIs & Services → **OAuth consent screen**
2. Choose External (or Internal for Workspace-only)
3. Add app name, support email, and authorized domains
4. Add scopes:
   - `https://www.googleapis.com/auth/youtube.upload`
   - `https://www.googleapis.com/auth/youtube.readonly`
5. Add test users while the app is in Testing

### 3. Create OAuth client credentials

1. APIs & Services → **Credentials** → **Create credentials** → **OAuth client ID**
2. Application type: **Web application**
3. Authorized redirect URI (exact):

```
https://social.hyperbitit.com/auth/google/callback
```

(Replace the host with your `APP_URL` if different. Local example: `http://localhost:8000/auth/google/callback`.)

4. Copy the **Client ID** and **Client Secret**

### 4. Environment variables

Add to your `.env` (never commit secrets):

```env
GOOGLE_CLIENT_ID=your_google_client_id
GOOGLE_CLIENT_SECRET=your_google_client_secret
GOOGLE_REDIRECT_URI=https://social.hyperbitit.com/auth/google/callback
```

### 5. Connect a channel

1. Log in to HyperBit Social
2. Go to **Accounts** → **Connect YouTube**
3. Grant offline access (refresh token) when prompted

### Important notes

- Access and refresh tokens are stored **encrypted** (same pattern as Meta tokens)
- Access tokens are refreshed automatically before publish
- YouTube posts **require a video**; text/image-only posts are rejected
- Uploads run via the scheduler (`posts:publish-due`) to avoid shared hosting timeouts
- **Quota**: daily YouTube API quota — exceeded quota returns a clear error
- **Unverified Google API projects**: uploaded videos are **forced to private** until Google completes the API audit

## Deployment

### Shared Hosting (Hostinger)

HyperBit Social is designed for shared hosting. See [docs/DEPLOY_HOSTINGER.md](docs/DEPLOY_HOSTINGER.md) for detailed instructions.

**Quick overview:**

1. Upload files via SSH/Git
2. Point document root to `public/`
3. Configure `.env` with database and Meta credentials
4. Run `composer install --no-dev && php artisan migrate --force`
5. Set up cron: `* * * * * php /path/to/artisan schedule:run` (keeps publishing in-process; see Hostinger deploy docs)

### Required `.env` Variables

```env
# App
APP_NAME="HyperBit Social"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://social.hyperbitit.com

# Database
DB_CONNECTION=mysql
DB_HOST=localhost
DB_DATABASE=hyperbit_social
DB_USERNAME=your_user
DB_PASSWORD=your_password

# Meta API
META_APP_ID=1127758050142770
META_APP_SECRET=your_secret_here
META_LOGIN_CONFIG_ID=your_login_config_id
META_REDIRECT_URI=https://social.hyperbitit.com/auth/facebook/callback
META_GRAPH_VERSION=v22.0

# Google / YouTube
GOOGLE_CLIENT_ID=your_google_client_id
GOOGLE_CLIENT_SECRET=your_google_client_secret
GOOGLE_REDIRECT_URI=https://social.hyperbitit.com/auth/google/callback
```

### Cron Line

```
* * * * * cd /path/to/hyperbit-social && php artisan schedule:run >> /dev/null 2>&1
```

The cron must stay on `schedule:run`. On Hostinger, `proc_open` is disabled, so `posts:publish-due` is registered as an in-process `Schedule::call` callback (not `Schedule::command`) so publishing does not spawn a subprocess. Details: [docs/DEPLOY_HOSTINGER.md](docs/DEPLOY_HOSTINGER.md).

### URLs for Meta App Settings

| Setting | URL |
|---------|-----|
| Meta OAuth Redirect URI | `https://social.hyperbitit.com/auth/facebook/callback` |
| Google OAuth Redirect URI | `https://social.hyperbitit.com/auth/google/callback` |
| Data Deletion Callback | `https://social.hyperbitit.com/api/meta/data-deletion` |
| Privacy Policy | `https://social.hyperbitit.com/privacy` |
| Terms of Service | `https://social.hyperbitit.com/terms` |

## REST API

HyperBit Social includes a REST API for programmatic access, allowing automated routines to publish and schedule posts.

### Quick Start

1. Go to **Settings > API Tokens** in your dashboard
2. Create a new token (shown once — save it securely)
3. Use the token in API requests:

```bash
curl -X GET https://your-domain.com/api/v1/channels \
  -H "Authorization: Bearer YOUR_API_TOKEN"
```

### Available Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/v1/channels` | List connected accounts |
| POST | `/api/v1/posts` | Create/schedule a post |
| GET | `/api/v1/posts/{id}` | Get post details & status |
| DELETE | `/api/v1/posts/{id}` | Cancel a scheduled post |

See [docs/API.md](docs/API.md) for complete documentation with examples.

## Roadmap

- [x] **REST API** - Programmatic access for automation
- [x] **YouTube Support** - Upload videos via YouTube Data API v3
- [ ] **Threads Support** - Publish to Threads (API in development)
- [ ] **Team Support** - Multiple users per organization
- [ ] **Hosted Plans** - Managed hosting with billing
- [ ] **Analytics** - Post performance metrics
- [ ] **LinkedIn** - LinkedIn Pages integration
- [ ] **X (Twitter)** - X/Twitter posting
- [ ] **Bulk Scheduling** - CSV import for posts
- [ ] **AI Captions** - AI-generated post suggestions

## Contributing

Contributions are welcome! Please:

1. Fork the repository
2. Create a feature branch (`git checkout -b feature/amazing-feature`)
3. Commit your changes (`git commit -m 'feat: add amazing feature'`)
4. Push to the branch (`git push origin feature/amazing-feature`)
5. Open a Pull Request

## License

MIT License - see [LICENSE](LICENSE) for details.

---

## En Español

**HyperBit Social** es un programador de redes sociales de código abierto para Facebook, Instagram y YouTube. Alternativa auto-hospedable a Buffer.

### Características

- 📅 Programa posts con anticipación
- 📱 Publica en Facebook Pages, Instagram y YouTube
- 🖼️ Soporte para imágenes y vídeo
- 🔐 Tokens encriptados
- 🌐 Interfaz en español e inglés
- 🚀 Funciona en hosting compartido

Ver [documentación completa](#quick-start) arriba.

---

<p align="center">
  <strong>Built by <a href="https://hyperbitit.com">HyperBit IT</a></strong>
</p>

<p align="center">
  Need custom social media automation, chatbots, or integrations?<br>
  <a href="https://hyperbitit.com">Contact HyperBit IT →</a>
</p>
