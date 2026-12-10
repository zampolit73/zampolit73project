<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonalGreetingTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $login, string $role = 'user', ?string $name = null): User
    {
        return User::query()->create([
            'username' => $login, 'role' => $role,
            'password' => Hash::make('test-password'),
            'greeting_name' => $name,
        ]);
    }

    public function test_guest_and_unnamed_account_receive_no_personal_greeting(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')->where('auth.user', null));
        $user = $this->account('unnamed');
        $this->actingAs($user)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')->where('auth.user.greeting_name', null));
    }

    public function test_each_signed_in_account_receives_its_own_greeting(): void
    {
        foreach ([['owner','admin','Валера'], ['manager-one','user','Юлия'], ['manager-two','user','Александр']] as [$login, $role, $name]) {
            $user = $this->account($login, $role, $name);
            $this->actingAs($user)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('Home')->where('auth.user.greeting_name', $name)->where('auth.user.username', $login));
        }
    }

    public function test_admin_can_create_edit_and_clear_greeting_without_changing_credentials(): void
    {
        $admin = $this->account('owner', 'admin', 'Валера');
        $this->actingAs($admin)->from('/admin/users')->post('/admin/users', [
            'username' => 'manager-one', 'password' => 'safe-password',
            'password_confirmation' => 'safe-password', 'greeting_name' => 'Юлия',
        ])->assertRedirect('/admin/users');
        $user = User::query()->where('username', 'manager-one')->firstOrFail();
        $this->assertSame('Юлия', $user->greeting_name);
        $password = $user->password;
        $this->get('/admin/users')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('AdminUsers')->where('users.1.greeting_name', 'Юлия'));
        $url = '/admin/users/'.$user->id.'/greeting';
        $this->from('/admin/users')->patch($url, ['greeting_name' => 'Юля'])->assertRedirect('/admin/users');
        $this->assertSame('Юля', $user->refresh()->greeting_name);
        $this->from('/admin/users')->patch($url, ['greeting_name' => ''])->assertRedirect('/admin/users');
        $this->assertNull($user->refresh()->greeting_name);
        $this->assertSame($password, $user->password);
        $this->assertSame('manager-one', $user->username);
        $this->assertSame('user', $user->role);
        $this->from('/admin/users')->patch($url, ['greeting_name' => '<script>'])->assertSessionHasErrors('greeting_name');
        $this->assertNull($user->refresh()->greeting_name);
        $this->from('/admin/users')->patch('/admin/users/'.$admin->id.'/greeting', ['greeting_name' => 'Валерий'])->assertRedirect('/admin/users');
        $this->assertSame('Валерий', $admin->refresh()->greeting_name);
    }

    public function test_non_admin_cannot_change_greetings(): void
    {
        $admin = $this->account('owner', 'admin', 'Валера');
        $user = $this->account('manager-one', 'user', 'Юлия');
        $url = '/admin/users/'.$admin->id.'/greeting';
        $this->patch($url, ['greeting_name' => 'Александр'])->assertRedirect('/login');
        $this->actingAs($user)->patch($url, ['greeting_name' => 'Александр'])->assertForbidden();
        $this->assertSame('Валера', $admin->refresh()->greeting_name);
    }

    public function test_migration_backfills_unique_recognizable_aliases_and_preserves_other_accounts(): void
    {
        $this->account('admin', 'admin');
        $this->account('yulia.filippova');
        $this->account('a-noskov');
        $this->account('unknown');
        $migration = require database_path('migrations/2026_12_10_120000_add_greeting_name_to_users.php');
        $migration->down();
        $migration->up();
        $this->assertDatabaseHas('users', ['username' => 'admin', 'greeting_name' => 'Валера']);
        $this->assertDatabaseHas('users', ['username' => 'yulia.filippova', 'greeting_name' => 'Юлия']);
        $this->assertDatabaseHas('users', ['username' => 'a-noskov', 'greeting_name' => 'Александр']);
        $this->assertDatabaseHas('users', ['username' => 'unknown', 'greeting_name' => null]);
    }
}
