<?php

namespace App\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // حارس دخول الطلاب (برقم الهوية) منفصل عن دخول المدرسين والإدارة
        config([
            'auth.providers.students' => ['driver' => 'eloquent', 'model' => \App\Models\Student::class],
            'auth.guards.student' => ['driver' => 'session', 'provider' => 'students'],
        ]);

        // في الواجهات: @perm('teachers', 'edit') ... @endperm
        Blade::if('perm', fn (string $module, string $level = 'view') => (bool) auth()->user()?->hasPermission($module, $level));

        // سجل الحركات: كل إضافة/تعديل/حذف على بيانات النظام
        foreach (['created', 'updated', 'deleted'] as $action) {
            \Illuminate\Support\Facades\Event::listen('eloquent.'.$action.': App\Models\*', function ($event, $payload) use ($action) {
                if (isset($payload[0]) && $payload[0] instanceof \Illuminate\Database\Eloquent\Model) {
                    \App\Support\ActivityLogger::model($action, $payload[0]);
                }
            });
        }
        // الدخول والخروج (المدرسون والإدارة والطلاب)
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($e) {
            $student = $e->guard === 'student';
            \App\Support\ActivityLogger::write('login', ($student ? 'دخول بوابة الطالب' : 'دخول النظام'), null, null, null,
                ['type' => $student ? 'student' : 'user', 'id' => $e->user->getAuthIdentifier(), 'name' => $e->user->name, 'role' => $student ? 'student' : $e->user->role]);
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, function ($e) {
            if (! $e->user) {
                return;
            }
            $student = $e->guard === 'student';
            \App\Support\ActivityLogger::write('logout', 'تسجيل خروج', null, null, null,
                ['type' => $student ? 'student' : 'user', 'id' => $e->user->getAuthIdentifier(), 'name' => $e->user->name, 'role' => $student ? 'student' : $e->user->role]);
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Failed::class, function ($e) {
            $who = $e->credentials['username'] ?? $e->credentials['national_id'] ?? '';
            \App\Support\ActivityLogger::write('failed', 'محاولة دخول فاشلة'.($e->guard === 'student' ? ' (بوابة الطالب)' : '').': '.$who, null, null, null,
                ['type' => 'system', 'id' => null, 'name' => $who ?: 'مجهول', 'role' => null]);
        });
    }
}
