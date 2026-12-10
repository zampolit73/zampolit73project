<?php

namespace App\Http\Controllers;

use App\Services\WorkspaceAppearance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PersonalAppearanceController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'theme' => ['present', 'nullable', Rule::in(WorkspaceAppearance::QUICK_THEMES)],
        ]);

        // Only the authenticated account can be changed, never the team default.
        $request->user()->forceFill(['personal_theme' => $data['theme']])->save();

        return redirect()->route('home');
    }
}
