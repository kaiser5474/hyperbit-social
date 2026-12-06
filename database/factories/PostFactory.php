<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class PostFactory extends Factory
{
    protected $model = Post::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'content' => $this->faker->paragraphs(2, true),
            'media_path' => null,
            'media_type' => null,
            'media_url' => null,
            'scheduled_at' => $this->faker->dateTimeBetween('now', '+1 week'),
            'timezone' => 'America/New_York',
            'status' => Post::STATUS_SCHEDULED,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Post::STATUS_DRAFT,
            'scheduled_at' => null,
        ]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Post::STATUS_SCHEDULED,
            'scheduled_at' => $this->faker->dateTimeBetween('now', '+1 week'),
        ]);
    }

    public function dueNow(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Post::STATUS_SCHEDULED,
            'scheduled_at' => now()->subMinute(),
        ]);
    }

    public function publishing(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Post::STATUS_PUBLISHING,
            'scheduled_at' => now()->subMinutes(5),
            'updated_at' => now()->subMinutes(2),
        ]);
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Post::STATUS_PUBLISHED,
            'published_at' => $this->faker->dateTimeBetween('-1 week', 'now'),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Post::STATUS_FAILED,
            'retry_count' => 1,
        ]);
    }

    public function withMedia(): static
    {
        return $this->state(fn (array $attributes) => [
            'media_path' => 'posts/test-image.jpg',
            'media_type' => 'image/jpeg',
            'media_url' => 'https://example.com/storage/posts/test-image.jpg',
        ]);
    }

    public function withVideo(): static
    {
        return $this->state(fn (array $attributes) => [
            'video_path' => 'posts/videos/test-video.mp4',
            'video_type' => 'video/mp4',
            'video_url' => 'https://example.com/storage/posts/videos/test-video.mp4',
            'youtube_title' => 'Test YouTube Video',
            'youtube_privacy' => 'public',
            'youtube_tags' => ['test', 'hyperbit'],
        ]);
    }
}
