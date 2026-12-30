<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    public function test_posts_publish_due_is_scheduled_as_in_process_callback(): void
    {
        $schedule = $this->app->make(Schedule::class);

        $event = collect($schedule->events())
            ->first(fn ($event) => ($event->description ?? null) === 'posts:publish-due');

        $this->assertNotNull($event, 'Expected a schedule event named posts:publish-due.');
        $this->assertInstanceOf(CallbackEvent::class, $event);
        $this->assertSame('* * * * *', $event->expression);
    }

    public function test_apply_youtube_thumbnails_is_scheduled_every_minute(): void
    {
        $schedule = $this->app->make(Schedule::class);

        $event = collect($schedule->events())
            ->first(fn ($event) => ($event->description ?? null) === 'posts:apply-youtube-thumbnails');

        $this->assertNotNull($event, 'Expected a schedule event named posts:apply-youtube-thumbnails.');
        $this->assertInstanceOf(CallbackEvent::class, $event);
        $this->assertSame('* * * * *', $event->expression);
    }
}
