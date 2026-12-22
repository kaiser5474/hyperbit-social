<?php

namespace Tests\Unit;

use App\Services\Google\GoogleApiException;
use Tests\TestCase;

class GoogleApiExceptionTest extends TestCase
{
    public function test_invalid_grant_reason_is_auth_error(): void
    {
        $exception = new GoogleApiException(
            'Token has been expired or revoked.',
            400,
            'invalid_grant'
        );

        $this->assertTrue($exception->isInvalidGrant());
        $this->assertTrue($exception->isAuthError());

        $message = strtolower($exception->getUserFriendlyMessage());
        $this->assertTrue(
            str_contains($message, 'reconnect') || str_contains($message, 'reconect')
        );
    }

    public function test_expired_or_revoked_message_is_invalid_grant(): void
    {
        $exception = new GoogleApiException(
            'Token has been expired or revoked.',
            400
        );

        $this->assertTrue($exception->isInvalidGrant());
        $this->assertTrue($exception->isAuthError());
    }

    public function test_http_401_is_auth_error_without_invalid_grant_reason(): void
    {
        $exception = new GoogleApiException(
            'Request had invalid authentication credentials.',
            401,
            'authError'
        );

        $this->assertFalse($exception->isInvalidGrant());
        $this->assertTrue($exception->isAuthError());
    }

    public function test_server_error_is_not_auth_error(): void
    {
        $exception = new GoogleApiException(
            'Internal server error',
            500,
            'server_error'
        );

        $this->assertFalse($exception->isInvalidGrant());
        $this->assertFalse($exception->isAuthError());
        $this->assertFalse($exception->isQuotaExceeded());

        $message = strtolower($exception->getUserFriendlyMessage());
        $this->assertFalse(
            str_contains($message, 'reconnect') || str_contains($message, 'reconect')
        );
    }

    public function test_quota_exceeded_is_not_auth_error(): void
    {
        $exception = new GoogleApiException(
            'The request cannot be completed because you have exceeded your quota.',
            403,
            'quotaExceeded'
        );

        $this->assertTrue($exception->isQuotaExceeded());
        $this->assertFalse($exception->isAuthError());
        $this->assertFalse($exception->isInvalidGrant());
    }
}
