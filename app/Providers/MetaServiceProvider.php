<?php

namespace App\Providers;

use App\Services\Google\GoogleOAuthClient;
use App\Services\Google\YouTubeClient;
use App\Services\Insights\InsightsFetcher;
use App\Services\Meta\CommentService;
use App\Services\Meta\MetaGraphClient;
use App\Services\Publishers\FacebookPagePublisher;
use App\Services\Publishers\InstagramPublisher;
use App\Services\Publishers\PublisherManager;
use App\Services\Publishers\ThreadsPublisher;
use App\Services\Publishers\YouTubePublisher;
use Illuminate\Support\ServiceProvider;

class MetaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MetaGraphClient::class, function () {
            return new MetaGraphClient;
        });

        $this->app->singleton(CommentService::class, function ($app) {
            return new CommentService($app->make(MetaGraphClient::class));
        });

        $this->app->singleton(GoogleOAuthClient::class, function () {
            return new GoogleOAuthClient;
        });

        $this->app->singleton(YouTubeClient::class, function () {
            return new YouTubeClient;
        });

        $this->app->singleton(InsightsFetcher::class, function ($app) {
            return new InsightsFetcher($app->make(MetaGraphClient::class));
        });

        $this->app->singleton(FacebookPagePublisher::class, function ($app) {
            return new FacebookPagePublisher($app->make(MetaGraphClient::class));
        });

        $this->app->singleton(InstagramPublisher::class, function ($app) {
            return new InstagramPublisher($app->make(MetaGraphClient::class));
        });

        $this->app->singleton(ThreadsPublisher::class, function () {
            return new ThreadsPublisher;
        });

        $this->app->singleton(YouTubePublisher::class, function ($app) {
            return new YouTubePublisher(
                $app->make(GoogleOAuthClient::class),
                $app->make(YouTubeClient::class),
            );
        });

        $this->app->singleton(PublisherManager::class, function ($app) {
            return new PublisherManager(
                $app->make(FacebookPagePublisher::class),
                $app->make(InstagramPublisher::class),
                $app->make(ThreadsPublisher::class),
                $app->make(YouTubePublisher::class),
            );
        });
    }

    public function boot(): void
    {
        //
    }
}
