<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $fillable = ['name', 'email', 'role', 'job_title', 'is_active', 'password', 'must_change_password', 'organization_id', 'email_alerts', 'phone', 'whatsapp_alerts', 'weekly_hours'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step', 'session_version', 'calendar_key'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'session_version' => 'integer',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_enabled_at' => 'datetime',
            'two_factor_last_step' => 'integer',
            'last_login_at' => 'datetime',
            'email_alerts' => 'boolean',
            'whatsapp_alerts' => 'boolean',
            'weekly_hours' => 'float',
            'briefed_on' => 'date:Y-m-d',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class)->orderByDesc('id');
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_members');
    }

    /** Does this person's role include an ability from config/teams.php? */
    public function allows(string $ability): bool
    {
        return $this->is_active && in_array($ability, config("teams.roles.{$this->role}.can", []), true);
    }

    public function isClient(): bool
    {
        return (bool) config("teams.roles.{$this->role}.client", false);
    }

    /** Unfinished tasks this person has, in projects that are still running. */
    public function openTasks(): Builder
    {
        return Task::open()->live()->where('assignee_id', $this->id);
    }

    /** Why this account can't be used at the moment, or null when it can. */
    public function refusal(): ?string
    {
        return match (true) {
            ! $this->is_active => 'This account has been switched off.',
            $this->isClient() && ! config('teams.client_portal') => 'The client portal is not open yet.',
            $this->isClient() && ! $this->organization?->is_active => "Your company's access has ended. Contact Meriity if that's a mistake.",
            default => null,
        };
    }

    public static function clientRoles(): array
    {
        return array_filter(config('teams.roles'), fn ($r) => ! empty($r['client']));
    }

    /** Easy to read out: no look-alike letters. About 80 bits. */
    public static function temporaryPassword(): string
    {
        $set = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $pick = fn () => $set[random_int(0, strlen($set) - 1)];

        return implode('-', array_map(fn () => $pick().$pick().$pick().$pick().$pick(), range(1, 3)));
    }

    /** For a forgotten password or lost phone: new temporary password, two-step off, signed out everywhere. */
    public function resetAccess(): string
    {
        $password = self::temporaryPassword();
        $this->forceFill(['password' => $password, 'must_change_password' => true, 'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_enabled_at' => null, 'two_factor_last_step' => null]);
        $this->session_version++;
        $this->save();

        return $password;
    }

    public function roleLabel(): string
    {
        return config("teams.roles.{$this->role}.label", $this->role);
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_enabled_at !== null && filled($this->two_factor_secret);
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->name)) ?: [];
        $last = count($words) > 1 ? end($words) : '';

        return mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1).mb_substr($last, 0, 1));
    }

    public static function staffRoles(): array
    {
        return array_filter(config('teams.roles'), fn ($r) => empty($r['client']));
    }

    public function scopeStaff(Builder $q): void
    {
        $q->whereIn('role', array_keys(self::staffRoles()));
    }

    public function scopeActive(Builder $q): void
    {
        $q->where('is_active', true);
    }
}
