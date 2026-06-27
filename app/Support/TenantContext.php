<?php

namespace App\Support;

/**
 * Holds the tenancy decision for the current request — the replacement for the
 * Supabase SECURITY DEFINER helpers `auth_gym_id()` / `is_superadmin()`.
 *
 * Bound as a singleton by the `gym.scope` middleware after authentication.
 * The {@see \App\Models\Scopes\GymScope} reads it to constrain every
 * gym-scoped query. When unbound (console, seeders, queue) queries are NOT
 * scoped — those are trusted contexts.
 */
class TenantContext
{
    public function __construct(
        public ?string $gymId = null,
        public bool $isSuperadmin = false,
    ) {}
}
