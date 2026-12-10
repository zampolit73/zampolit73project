<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class WorkspaceAppearance
{
    public const THEMES = ['original', 'corporate-light', 'executive-navy', 'executive-dark'];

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
        $personal = $user->role === 'admin' && in_array($user->personal_theme, self::THEMES, true)
            ? $user->personal_theme : null;
        return [
            'effective' => $personal ?? $staff,
            ...($user->role === 'admin' ? ['staff' => $staff, 'personal' => $personal] : []),
        ];
    }
}
