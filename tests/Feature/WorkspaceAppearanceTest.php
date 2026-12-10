<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspaceAppearanceTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $username, string $role = 'user'): User
    {
        return User::query()->create([
            'username' => $username, 'role' => $role,
            'password' => Hash::make('test-password'),
        ]);
    }

    public function test_staff_and_personal_preferences_are_independent_and_persistent(): void
    {
        $admin = $this->account('owner', 'admin');
        $otherAdmin = $this->account('other-admin', 'admin');
        $manager = $this->account('manager');
        $this->actingAs($admin)->get('/admin/appearance')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('WorkspaceAppearance')->where('appearance.staff', 'corporate-light')->where('appearance.personal', null));
        $this->from('/admin/appearance')->patch('/admin/appearance/personal', ['theme' => 'executive-dark'])->assertRedirect('/admin/appearance');
        $this->assertSame('executive-dark', $admin->fresh()->personal_theme);
        $this->assertNull($otherAdmin->fresh()->personal_theme);
        $this->assertDatabaseHas('workspace_appearance', ['id' => 1, 'staff_theme' => 'corporate-light']);

        $this->actingAs($manager)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'corporate-light')->where('appearance.personal', null));
        $this->actingAs($admin->fresh())->get('/projects')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'executive-dark'));
        $this->from('/admin/appearance')->patch('/admin/appearance/staff', ['theme' => 'executive-navy'])->assertRedirect('/admin/appearance');
        $this->assertSame('executive-dark', $admin->fresh()->personal_theme);
        $this->actingAs($manager)->get('/projects')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'executive-navy'));
        $this->actingAs($otherAdmin)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'executive-navy'));

        $this->actingAs($admin)->from('/admin/appearance')->patch('/admin/appearance/personal', ['theme' => null])->assertRedirect('/admin/appearance');
        $this->assertNull($admin->fresh()->personal_theme);
        $this->actingAs($admin->fresh())->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'executive-navy'));
    }

    public function test_quick_switch_is_self_only_and_supports_reset(): void
    {
        $admin = $this->account('owner', 'admin');
        $manager = $this->account('manager');
        $colleague = $this->account('colleague');
        $this->patch('/appearance/personal', ['theme' => 'executive-dark'])->assertRedirect('/login');
        $this->actingAs($manager)->from('/')->patch('/appearance/personal', [
            'theme' => 'executive-dark', 'user_id' => $colleague->id,
        ])->assertRedirect('/');
        $this->assertSame('executive-dark', $manager->fresh()->personal_theme);
        $this->assertNull($colleague->fresh()->personal_theme);
        $this->assertNull($admin->fresh()->personal_theme);
        $this->assertDatabaseHas('workspace_appearance', ['id' => 1, 'staff_theme' => 'corporate-light']);
        $this->actingAs($manager->fresh())->get('/projects')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'executive-dark')->where('appearance.personal', 'executive-dark')->missing('appearance.staff'));
        $this->actingAs($colleague)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'corporate-light'));
        $this->actingAs($manager)->from('/')->patch('/appearance/personal', ['theme' => 'executive-navy'])->assertSessionHasErrors('theme');
        $this->assertSame('executive-dark', $manager->fresh()->personal_theme);
        $this->from('/')->patch('/appearance/personal', ['theme' => 'corporate-light'])->assertRedirect('/');
        $this->assertSame('corporate-light', $manager->fresh()->personal_theme);
        $this->from('/')->patch('/appearance/personal', ['theme' => 'original'])->assertRedirect('/');
        $this->assertSame('original', $manager->fresh()->personal_theme);
        $this->actingAs($manager->fresh())->get('/projects')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'original')->where('appearance.personal', 'original'));
        $this->assertNull($colleague->fresh()->personal_theme);
        $this->assertDatabaseHas('workspace_appearance', ['id' => 1, 'staff_theme' => 'corporate-light']);
        $this->from('/')->patch('/appearance/personal', ['theme' => null])->assertRedirect('/');
        $this->assertNull($manager->fresh()->personal_theme);
        $this->actingAs($admin)->from('/')->patch('/appearance/personal', ['theme' => 'executive-dark'])->assertRedirect('/');
        $this->assertSame('executive-dark', $admin->fresh()->personal_theme);
    }

    public function test_new_year_is_optional_for_staff_and_admin_and_does_not_change_others(): void
    {
        $manager = $this->account('winter-manager');
        $colleague = $this->account('winter-colleague');
        $admin = $this->account('winter-admin', 'admin');
        $this->actingAs($manager)->from('/')->patch('/appearance/personal', ['theme' => 'new-year'])->assertRedirect('/');
        $this->assertSame('new-year', $manager->fresh()->personal_theme);
        $this->assertNull($colleague->fresh()->personal_theme);
        $this->assertNull($admin->fresh()->personal_theme);
        $this->assertDatabaseHas('workspace_appearance', ['id' => 1, 'staff_theme' => 'corporate-light']);
        $this->actingAs($manager->fresh())->get('/projects')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'new-year')->where('appearance.personal', 'new-year'));
        $this->actingAs($admin)->from('/admin/appearance')->patch('/admin/appearance/personal', ['theme' => 'new-year'])->assertRedirect('/admin/appearance');
        $this->assertSame('new-year', $admin->fresh()->personal_theme);
        $this->from('/admin/appearance')->patch('/admin/appearance/staff', ['theme' => 'new-year'])->assertRedirect('/admin/appearance');
        $this->actingAs($colleague)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'new-year')->where('appearance.personal', null));
        $this->from('/')->patch('/appearance/personal', ['theme' => 'corporate-light'])->assertRedirect('/');
        $this->assertSame('corporate-light', $colleague->fresh()->personal_theme);
        $this->assertDatabaseHas('workspace_appearance', ['id' => 1, 'staff_theme' => 'new-year']);
    }

    public function test_permissions_invalid_theme_and_original_fallback(): void
    {
        $admin = $this->account('owner', 'admin');
        $manager = $this->account('manager');
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'original'));
        $this->get('/admin/appearance')->assertRedirect('/login');
        $this->patch('/admin/appearance/staff', ['theme' => 'original'])->assertRedirect('/login');
        $this->actingAs($manager)->get('/admin/appearance')->assertForbidden();
        $this->patch('/admin/appearance/staff', ['theme' => 'original'])->assertForbidden();
        $this->patch('/admin/appearance/personal', ['theme' => 'executive-dark'])->assertForbidden();
        $this->actingAs($admin)->from('/admin/appearance')->patch('/admin/appearance/staff', ['theme' => 'arbitrary-css'])->assertSessionHasErrors('theme');
        $this->from('/admin/appearance')->patch('/admin/appearance/personal', ['theme' => 'arbitrary-css'])->assertSessionHasErrors('theme');
        $this->assertDatabaseHas('workspace_appearance', ['id' => 1, 'staff_theme' => 'corporate-light']);
        $this->assertNull($admin->fresh()->personal_theme);

        DB::table('users')->where('id', $manager->id)->update(['personal_theme' => 'executive-dark']);
        $this->actingAs($manager->fresh())->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'executive-dark'));
        DB::table('users')->where('id', $manager->id)->update(['personal_theme' => 'invalid']);
        DB::table('workspace_appearance')->where('id', 1)->update(['staff_theme' => 'invalid']);
        $this->actingAs($manager->fresh())->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('appearance.effective', 'original'));
    }
}
