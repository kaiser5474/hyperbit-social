<?php

namespace App\Services\Google;

use Exception;

class GoogleApiException extends Exception
{
    protected ?string $errorReason;

    protected ?string $errorStatus;

    public function __construct(
        string $message,
        int $code = 0,
        ?string $errorReason = null,
        ?string $errorStatus = null,
        ?Exception $previous = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->errorReason = $errorReason;
        $this->errorStatus = $errorStatus;
    }

    public function getErrorReason(): ?string
    {
        return $this->errorReason;
    }

    public function getErrorStatus(): ?string
    {
        return $this->errorStatus;
    }

    public function isQuotaExceeded(): bool
    {
        return $this->code === 403
            && (
                $this->errorReason === 'quotaExceeded'
                || $this->errorReason === 'dailyLimitExceeded'
                || str_contains(strtolower($this->getMessage()), 'quota')
            );
    }

    public function isInvalidGrant(): bool
    {
        return $this->errorReason === 'invalid_grant'
            || str_contains(strtolower($this->getMessage()), 'invalid_grant')
            || str_contains(strtolower($this->getMessage()), 'token has been expired or revoked');
    }

    public function isAuthError(): bool
    {
        return $this->code === 401 || $this->isInvalidGrant();
    }

    public function getUserFriendlyMessage(): string
    {
        if ($this->isQuotaExceeded()) {
            return __('YouTube API quota exceeded. Please try again tomorrow or request a higher quota in Google Cloud Console.');
        }

        if ($this->isAuthError() || $this->isInvalidGrant()) {
            return __('Your YouTube connection has expired or been revoked. Please reconnect your YouTube channel.');
        }

        return __('An error occurred while communicating with YouTube. Please try again.');
    }
}
