<?php

namespace App\Providers;

use App\Support\OwnerContext;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // 每个请求一份归属者上下文（登录用户 / 浏览器匿名访客 / 公共桶）
        $this->app->singleton(OwnerContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
