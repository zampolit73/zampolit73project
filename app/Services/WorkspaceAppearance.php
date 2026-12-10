<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class WorkspaceAppearance
{
    public const THEMES = ['original', 'corporate-light', 'executive-navy', 'executive-dark', 'new-year'];

    public const QUICK_THEMES = ['corporate-light', 'executive-dark', 'original', 'new-year'];

    public static function staffTheme(): string
    {
        $theme = DB::table('workspace_appearance')->where('id', 1)->value('staff_theme');
        return in_array($theme, self::THEMES, true) ? $theme : 'original';
    }

    public static function forUser(?User $user): array
    {
        if (!$user) {
            return ['effective' => 'original'];
        }
        $staff = self::staffTheme();
        $allowed = $user->role === 'admin' ? self::THEMES : self::QUICK_THEMES;
        $personal = in_array($user->personal_theme, $allowed, true)
            ? $user->personal_theme : null;
        return [
            'effective' => $personal ?? $staff,
            'personal' => $personal,
            ...($user->role === 'admin' ? ['staff' => $staff] : []),
        ];
    }
}
