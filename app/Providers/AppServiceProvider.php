<?php

namespace App\Providers;

use App\Models\Approval;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Model::preventLazyLoading($this->app->environment('testing'));
        Relation::enforceMorphMap(['task' => Task::class, 'issue' => Issue::class]);
        Blade::directive('text', fn ($e) => "<?php echo \\App\\Support\\Text::html($e); ?>");

        // What the frame around every page needs: the Requests badge and the lists in the "New task" window.
        View::composer('layouts.app', function ($view) {
            /** @var User $me */
            $me = Auth::user();
            $view->with([
                'me' => $me,
                'light' => request()->cookie('theme') === 'light',
                'unread' => $me->alerts()->whereNull('read_at')->count(),
                'requests' => Issue::badge($me),
                'quickProjects' => Project::visibleTo($me)->open()->orderBy('name')->get(['id', 'name', 'service', 'services']),
                'quickPeople' => $me->allows('assign') ? User::staff()->active()->orderBy('name')->get(['id', 'name']) : collect([$me]),
            ]);
        });

        View::composer('layouts.portal', function ($view) {
            /** @var User $me */
            $me = Auth::user();
            $view->with([
                'me' => $me,
                'light' => request()->cookie('theme') === 'light',
                'unread' => $me->alerts()->whereNull('read_at')->count(),
                'waiting' => Approval::visibleTo($me)->open()->count() + Issue::visibleTo($me)->where('status', 'needs_info')->count(),
            ]);
        });

        // Per visitor IP: [requests, minutes]. Each account also locks after 5 wrong passwords.
        // The whole office can share one IP, so the sign-in limit leaves room for everyone arriving at 9 am.
        foreach (['login' => [40, 15], 'two-factor' => [20, 5], 'setup' => [10, 15]] as $name => [$max, $minutes]) {
            RateLimiter::for($name, fn (Request $r) => Limit::perMinutes($minutes, $max)->by($name.'|'.$r->ip()));
        }
        RateLimiter::for('sensitive', fn (Request $r) => Limit::perMinutes(15, 20)->by('sensitive|'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('calendar', fn (Request $r) => Limit::perMinute(60)->by('calendar|'.$r->ip()));
        // Signed-in people: generous, but stops a stolen session from copying everything at once.
        RateLimiter::for('app', fn (Request $r) => Limit::perMinute(240)->by('app|'.($r->user()?->id ?? $r->ip())));
    }
}
