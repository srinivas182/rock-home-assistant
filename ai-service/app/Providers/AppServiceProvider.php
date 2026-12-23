<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \App\Models\Document::observe(\App\Observers\KnowledgeObserver::class);
        \App\Models\Faq::observe(\App\Observers\KnowledgeObserver::class);
        \App\Models\Correction::observe(\App\Observers\KnowledgeObserver::class);
    }
}
