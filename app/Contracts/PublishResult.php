<?php

namespace App\Contracts;

class PublishResult
{
    public function __construct(
        public readonly bool $success,
        public readonly ?string $platformPostId = null,
        public readonly ?string $permalink = null,
        public readonly ?string $errorMessage = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $containerId = null,
        public readonly ?string $containerStatus = null,
        public readonly bool $needsPolling = false,
        public readonly ?string $warningMessage = null,
    ) {}

    public static function success(
        string $platformPostId,
        ?string $permalink = null,
        ?string $warningMessage = null
    ): self {
        return new self(
            success: true,
            platformPostId: $platformPostId,
            permalink: $permalink,
            warningMessage: $warningMessage,
        );
    }

    public static function failure(string $message, ?string $code = null): self
    {
        return new self(
            success: false,
            errorMessage: $message,
            errorCode: $code,
        );
    }

    public static function pending(string $containerId, string $containerStatus): self
    {
        return new self(
            success: false,
            containerId: $containerId,
            containerStatus: $containerStatus,
            needsPolling: true,
        );
    }
}
