<?php

namespace Tests\Unit;

use App\Models\SocialAccount;
use App\Services\Meta\CommentService;
use App\Services\Meta\MetaGraphClient;
use Mockery;
use Tests\TestCase;

class CommentServiceTest extends TestCase
{
    public function test_normalizes_facebook_comment_shape(): void
    {
        $service = new CommentService(Mockery::mock(MetaGraphClient::class));

        $normalized = $service->normalizeComment([
            'id' => '1',
            'message' => 'Hi',
            'from' => ['id' => '9', 'name' => 'Sam'],
            'created_time' => '2026-01-01T00:00:00+0000',
            'like_count' => 4,
            'comment_count' => 0,
        ], SocialAccount::PLATFORM_FACEBOOK_PAGE);

        $this->assertSame('1', $normalized['id']);
        $this->assertSame('Hi', $normalized['message']);
        $this->assertSame('Sam', $normalized['author']['name']);
        $this->assertSame(SocialAccount::PLATFORM_FACEBOOK_PAGE, $normalized['platform']);
    }

    public function test_normalizes_instagram_comment_shape(): void
    {
        $service = new CommentService(Mockery::mock(MetaGraphClient::class));

        $normalized = $service->normalizeComment([
            'id' => '2',
            'text' => 'Wow',
            'username' => 'creator',
            'timestamp' => '2026-01-02T00:00:00+0000',
            'like_count' => 1,
            'replies' => [
                'data' => [
                    [
                        'id' => '2r',
                        'text' => 'Thanks',
                        'username' => 'brand',
                        'timestamp' => '2026-01-02T00:01:00+0000',
                        'like_count' => 0,
                    ],
                ],
            ],
        ], SocialAccount::PLATFORM_INSTAGRAM_BUSINESS);

        $this->assertSame('Wow', $normalized['message']);
        $this->assertSame('creator', $normalized['author']['username']);
        $this->assertCount(1, $normalized['replies']);
        $this->assertSame('Thanks', $normalized['replies'][0]['message']);
    }
}
