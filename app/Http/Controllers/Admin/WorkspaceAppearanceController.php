<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\WorkspaceAppearance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceAppearanceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('WorkspaceAppearance');
    }

    public function updateStaff(Request $request): RedirectResponse
    {
        $data = $request->validate(['theme' => ['required', Rule::in(WorkspaceAppearance::THEMES)]]);
        DB::table('workspace_appearance')->updateOrInsert(['id' => 1], ['staff_theme' => $data['theme']]);
        return back();
    }

    public function updatePersonal(Request $request): RedirectResponse
    {
        $data = $request->validate(['theme' => ['present', 'nullable', Rule::in(WorkspaceAppearance::THEMES)]]);
        // No target user parameter: an admin changes only their own preference.
        $request->user()->forceFill(['personal_theme' => $data['theme']])->save();
        return back();
    }
}
