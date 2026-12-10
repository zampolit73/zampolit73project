<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StasPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_stas_page_is_retired_for_all_roles(): void
    {
        $this->get('/stas')->assertNotFound();

        $user = User::query()->create([
            'username' => 'stas-user',
            'password' => Hash::make('password'),
            'role' => 'user',
        ]);

        $this->actingAs($user)->get('/stas')->assertNotFound();

        $admin = User::query()->create([
            'username' => 'stas-admin',
            'password' => Hash::make('password'),
            'role' => 'admin',
        ]);

        $this->actingAs($admin)
            ->get('/stas')
            ->assertNotFound();
    }
}
