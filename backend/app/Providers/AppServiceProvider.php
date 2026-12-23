<?php

namespace App\Providers;

use App\Models;
use App\Services\Entitlements;
use App\Services\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
        $this->app->scoped(Entitlements::class);
    }

    public function boot(): void
    {
        if ($proxies = config('cmbd.trusted_proxies')) {
            TrustProxies::at($proxies);
        }
        Model::preventLazyLoading(! $this->app->isProduction());
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // Short names in the database, so renaming a class never breaks stored rows.
        Relation::enforceMorphMap([
            'user' => Models\User::class, 'curriculum' => Models\Curriculum::class, 'level' => Models\Level::class, 'topic' => Models\Topic::class,
            'course' => Models\Course::class, 'lesson' => Models\Lesson::class, 'task' => Models\CommunicationTask::class,
            'word' => Models\Word::class, 'sentence' => Models\ExampleSentence::class, 'character' => Models\Character::class,
            'grammar' => Models\GrammarPoint::class, 'article' => Models\ReadingArticle::class, 'article_sentence' => Models\ReadingSentence::class,
            'speaking' => Models\SpeakingPrompt::class, 'writing' => Models\WritingPrompt::class, 'pinyin' => Models\PinyinUnit::class,
            'audio' => Models\AudioFile::class, 'question' => Models\Question::class, 'test' => Models\Test::class,
            'plan' => Models\Plan::class, 'plan_price' => Models\PlanPrice::class, 'coupon' => Models\Coupon::class, 'subscription' => Models\Subscription::class,
            'payment' => Models\Payment::class, 'post' => Models\BlogPost::class, 'page' => Models\Page::class, 'faq' => Models\Faq::class,
            'testimonial' => Models\Testimonial::class, 'announcement' => Models\Announcement::class, 'role' => Models\Role::class,
            'import' => Models\ImportBatch::class, 'source' => Models\ContentSource::class,
        ]);

        RateLimiter::for('api', fn (Request $r) => $this->fromOurWebServer($r) ? Limit::none() : Limit::perMinute(240)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('auth', fn (Request $r) => [
            Limit::perMinute(30)->by($r->ip()),
            Limit::perMinute(6)->by(Str::lower((string) $r->input('email')).'|'.$r->ip()),
        ]);
        RateLimiter::for('checkout', fn (Request $r) => Limit::perMinute(10)->by($r->user()?->id ?: $r->ip()));
    }

    /** The website renders pages for all visitors from one address, so it identifies itself with a shared key. */
    private function fromOurWebServer(Request $r): bool
    {
        $key = config('cmbd.internal_api_key');

        return $key && hash_equals($key, (string) $r->header('X-Internal-Key'));
    }
}
