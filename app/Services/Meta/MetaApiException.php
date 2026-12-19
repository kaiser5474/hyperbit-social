<?php

namespace App\Services\Meta;

use Exception;

class MetaApiException extends Exception
{
    protected ?int $errorSubcode;

    protected ?string $errorType;

    public function __construct(
        string $message,
        int $code = 0,
        ?int $errorSubcode = null,
        ?string $errorType = null,
        ?Exception $previous = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->errorSubcode = $errorSubcode;
        $this->errorType = $errorType;
    }

    public function getErrorSubcode(): ?int
    {
        return $this->errorSubcode;
    }

    public function getErrorType(): ?string
    {
        return $this->errorType;
    }

    public function isTokenExpired(): bool
    {
        return $this->code === 190 || $this->errorSubcode === 463;
    }

    public function isPermissionError(): bool
    {
        if ($this->isTokenExpired()) {
            return false;
        }

        return $this->code === 10 || ($this->code >= 200 && $this->code <= 299);
    }

    public function isRateLimited(): bool
    {
        return $this->code === 32 || $this->code === 613;
    }

    public function isInstagramMediaError(): bool
    {
        $message = strtolower($this->getMessage());

        return str_contains($message, 'media_type')
            || str_contains($message, 'image_url')
            || str_contains($message, 'invalid image')
            || str_contains($message, 'unsupported format')
            || str_contains($message, 'media container')
            || str_contains($message, 'could not fetch')
            || str_contains($message, 'download failed');
    }

    public function isInstagramPermissionError(): bool
    {
        $message = strtolower($this->getMessage());

        return str_contains($message, 'instagram_content_publish')
            || str_contains($message, 'instagram_basic')
            || str_contains($message, 'business_management');
    }

    public function getUserFriendlyMessage(): string
    {
        if ($this->isTokenExpired()) {
            return __('Your Facebook session has expired. Please reconnect your account.');
        }

        if ($this->isInstagramPermissionError()) {
            return __('Instagram publishing permissions are not available. In Meta for Developers, ensure instagram_basic, instagram_content_publish, and business_management are added to the Facebook Login configuration. Then log out, log in with Facebook again, and reconnect the Instagram account.');
        }

        if ($this->isInstagramMediaError()) {
            return __('Instagram could not process this image. Ensure the image is a JPEG or PNG under 8MB, is publicly accessible via HTTPS, and meets Instagram aspect ratio requirements (between 4:5 and 1.91:1).');
        }

        if ($this->isPermissionError()) {
            if ($this->isInstagramCommentPermissionError()) {
                return __('Instagram comment permissions are missing. In Meta for Developers, add instagram_manage_comments to the Facebook Login for Business configuration. Then log out, log in with Facebook again, and reconnect the Instagram account.');
            }

            if ($this->isEngagementPermissionError()) {
                return __('Facebook Page comment permissions are missing. In Meta for Developers, add pages_manage_engagement to the Facebook Login for Business configuration. Then log out, log in with Facebook again, and reconnect the Page.');
            }

            if ($this->isPagesReadUserContentPermissionError()) {
                return __('Facebook Page comment read permissions are missing. In Meta for Developers, add pages_read_user_content to the Facebook Login for Business configuration. Then log out, log in with Facebook again, and reconnect the Page.');
            }

            if ($this->permissionsAreUnavailable()) {
                return __('Facebook Page posting permissions are not available on this Meta app. In Meta for Developers, add pages_manage_posts and pages_read_engagement to the Facebook Login for Business configuration. If the app is Live, those permissions also need App Review. Then log out, log in with Facebook again, and reconnect the Page.');
            }

            return __('Permission denied. Log out, log in with Facebook again, and reconnect the Page so posting permissions can be granted.');
        }

        if ($this->isRateLimited()) {
            return __('Too many requests. Please try again later.');
        }

        if ($this->isInvalidInsightsMetric()) {
            return __('Facebook could not return these metrics. Please try again later.');
        }

        return __('An error occurred while communicating with Meta. Please try again.');
    }

    /**
     * Message for a failed metrics (insights) request. Unlike publishing errors,
     * a permission error here usually means read_insights is missing from the
     * Meta login configuration, so say that and include Meta's own text.
     */
    public function getInsightsFriendlyMessage(): string
    {
        if ($this->isPermissionError()) {
            return __('Meta did not allow reading this Page\'s metrics. In Meta for Developers, make sure read_insights and pages_read_engagement are in the Facebook Login for Business configuration, and that your Facebook user can view the Page\'s insights. Then log out, log in with Facebook again, and reconnect the Page. Meta said: :detail', [
                'detail' => $this->getMetaDetail(),
            ]);
        }

        return $this->getUserFriendlyMessage();
    }

    public function getMetaDetail(): string
    {
        $detail = trim($this->getMessage());

        if ($this->code && ! str_contains($detail, '#'.$this->code)) {
            $detail = "(#{$this->code}) {$detail}";
        }

        return mb_strimwidth($detail, 0, 300, '…');
    }

    public function isInvalidInsightsMetric(): bool
    {
        if ($this->code !== 100) {
            return false;
        }

        $message = strtolower($this->getMessage());

        return str_contains($message, 'insights metric')
            || str_contains($message, 'invalid metric');
    }

    public function permissionsAreUnavailable(): bool
    {
        $message = strtolower($this->getMessage());

        return str_contains($message, 'are not available')
            || str_contains($message, 'pages_manage_posts')
            || str_contains($message, 'pages_read_engagement');
    }

    public function isEngagementPermissionError(): bool
    {
        return str_contains(strtolower($this->getMessage()), 'pages_manage_engagement');
    }

    public function isPagesReadUserContentPermissionError(): bool
    {
        return str_contains(strtolower($this->getMessage()), 'pages_read_user_content');
    }

    public function isInstagramCommentPermissionError(): bool
    {
        return str_contains(strtolower($this->getMessage()), 'instagram_manage_comments');
    }

    /**
     * True when Meta rejected a comment list/create/reply for missing engagement scopes.
     */
    public function isCommentPermissionError(): bool
    {
        return $this->isEngagementPermissionError()
            || $this->isPagesReadUserContentPermissionError()
            || $this->isInstagramCommentPermissionError();
    }

    /**
     * Suggested HTTP status for API responses that surface this Meta error.
     */
    public function suggestedHttpStatus(): int
    {
        if ($this->isTokenExpired()) {
            return 401;
        }

        if ($this->isPermissionError() || $this->isCommentPermissionError()) {
            return 403;
        }

        if ($this->isRateLimited()) {
            return 429;
        }

        if ($this->code === 100) {
            return 422;
        }

        return 502;
    }
}
