<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class FirstTripTest extends TestCase
{
    private string $directory;
    private const HTML = '<!doctype html><h1>private-catalog-fixture</h1>';
    private const PASSWORD = 'T7!q4Nz';

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/first-trip-test-'.bin2hex(random_bytes(8));
        config(['first-trip.directory' => $this->directory, 'first-trip.sha256' => hash('sha256', self::HTML)]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        if (isset($this->directory)) {
            File::deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    private function account(string $role): User
    {
        return User::create(['username' => 'fixture-'.$role, 'password' => bcrypt('irrelevant-test-password'), 'role' => $role]);
    }

    private function upload(string $html = self::HTML, string $password = self::PASSWORD): array
    {
        return ['catalog' => UploadedFile::fake()->createWithContent('catalog.html', $html), 'password' => $password];
    }

    public function test_missing_catalog_and_guest_setup_are_closed(): void
    {
        $this->get('/pervaya-poezdka')->assertNotFound();
        $this->get('/admin/pervaya-poezdka')->assertRedirect('/login');
        $this->post('/admin/pervaya-poezdka/password', [])->assertRedirect('/login');
        $this->post('/admin/pervaya-poezdka', $this->upload())->assertRedirect('/login');
        $this->assertFileDoesNotExist($this->directory.'/release.json');
    }

    public function test_admin_install_and_independent_family_access(): void
    {
        $this->actingAs($this->account('admin'));
        $this->get('/admin/pervaya-poezdka')->assertOk()->assertSee('minlength="7"', false);
        $this->post('/admin/pervaya-poezdka', $this->upload(self::HTML, 'A1!b2C'))->assertUnprocessable();
        $this->post('/admin/pervaya-poezdka', $this->upload('incorrect'))->assertUnprocessable();
        $this->assertFileDoesNotExist($this->directory.'/release.json');
        $this->post('/admin/pervaya-poezdka', $this->upload())->assertOk();
        $record = json_decode(file_get_contents($this->directory.'/release.json'), true);
        $this->assertNotSame(self::PASSWORD, $record['password_hash']);
        $this->assertTrue(password_verify(self::PASSWORD, $record['password_hash']));
        $this->get('/pervaya-poezdka')->assertUnauthorized()->assertDontSee('private-catalog-fixture');
        $this->post('/pervaya-poezdka/login', ['password' => 'A1!b2C'])->assertUnauthorized();
        $this->post('/pervaya-poezdka/login', ['password' => 'wrong-password-123'])->assertUnauthorized();
        $this->post('/pervaya-poezdka/login', ['password' => self::PASSWORD])->assertRedirect('/pervaya-poezdka');
        $response = $this->get('/pervaya-poezdka')->assertOk()->assertSee('private-catalog-fixture');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->post('/pervaya-poezdka/logout')->assertRedirect('/pervaya-poezdka');
        $this->get('/pervaya-poezdka')->assertUnauthorized()->assertDontSee('private-catalog-fixture');
        $this->post('/admin/pervaya-poezdka', $this->upload(self::HTML, 'wrong-password-123'))->assertForbidden();
        $this->assertSame($record, json_decode(file_get_contents($this->directory.'/release.json'), true));
    }

    public function test_non_admin_cannot_upload(): void
    {
        $this->actingAs($this->account('user'));
        $this->get('/admin/pervaya-poezdka')->assertForbidden();
        $this->post('/admin/pervaya-poezdka/password', [])->assertForbidden();
        $this->post('/admin/pervaya-poezdka', $this->upload())->assertForbidden();
        $this->assertFileDoesNotExist($this->directory.'/release.json');
    }

    public function test_admin_can_rotate_family_password_without_reupload(): void
    {
        $this->actingAs($this->account('admin'));
        $this->post('/admin/pervaya-poezdka', $this->upload())->assertOk();
        $path = $this->directory.'/release.json';
        $old = json_decode(file_get_contents($path), true);
        $this->get('/admin/pervaya-poezdka')->assertOk()->assertSee('Сменить семейный пароль');
        $new = 'M8!k2Za';
        $fields = ['current_password' => 'irrelevant-test-password', 'new_password' => $new, 'new_password_confirmation' => $new];
        $this->post('/admin/pervaya-poezdka/password', array_replace($fields, ['current_password' => 'wrong-password']))->assertForbidden();
        $this->post('/admin/pervaya-poezdka/password', array_replace($fields, ['current_password' => self::PASSWORD]))->assertForbidden();
        $this->post('/admin/pervaya-poezdka/password', array_replace($fields, ['new_password_confirmation' => 'different']))->assertUnprocessable();
        $this->post('/admin/pervaya-poezdka/password', array_replace($fields, ['new_password' => 'A1!b2C', 'new_password_confirmation' => 'A1!b2C']))->assertUnprocessable();
        $this->assertSame($old, json_decode(file_get_contents($path), true));
        $this->post('/pervaya-poezdka/login', ['password' => self::PASSWORD])->assertRedirect('/pervaya-poezdka');
        $this->post('/admin/pervaya-poezdka/password', $fields)->assertOk();
        $record = json_decode(file_get_contents($path), true);
        $this->assertSame($old['html'], $record['html']);
        $this->assertSame($old['sha256'], $record['sha256']);
        $this->assertTrue(password_verify($new, $record['password_hash']));
        $this->assertFalse(password_verify(self::PASSWORD, $record['password_hash']));
        $this->withSession(['first_trip.family' => hash('sha256', $old['password_hash'])])
            ->get('/pervaya-poezdka')->assertUnauthorized()->assertDontSee('private-catalog-fixture');
        $this->post('/pervaya-poezdka/login', ['password' => self::PASSWORD])->assertUnauthorized();
        $this->post('/pervaya-poezdka/login', ['password' => $new])->assertRedirect('/pervaya-poezdka');
        $this->get('/pervaya-poezdka')->assertOk()->assertSee('private-catalog-fixture');
    }

    public function test_owner_key_recovers_existing_catalog_once_without_admin_login(): void
    {
        // Test the one-time recovery flow within its original validity window.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-13T12:00:00Z'));
        $this->actingAs($this->account('admin'));
        $this->post('/admin/pervaya-poezdka', $this->upload())->assertOk();
        $path = $this->directory.'/release.json';
        $old = json_decode(file_get_contents($path), true);
        unset($old['recovery_id']);
        file_put_contents($path, json_encode($old));
        $this->app['auth']->guard()->logout();
        $key = str_repeat('k', 43);
        config(['first-trip.recovery_digest' => hash('sha256', $key)]);
        $this->withSession(['first_trip.family' => hash('sha256', $old['password_hash'])])
            ->get('/pervaya-poezdka')->assertUnauthorized()->assertDontSee('private-catalog-fixture');
        $this->post('/pervaya-poezdka/login', ['password' => self::PASSWORD])->assertUnauthorized();
        $this->get('/pervaya-poezdka/recovery')->assertOk();
        $new = 'J8!m3Qz';
        $fields = ['recovery_key' => $key, 'new_password' => $new, 'new_password_confirmation' => $new];
        $this->post('/pervaya-poezdka/recovery', array_replace($fields, ['recovery_key' => str_repeat('x', 43)]))->assertForbidden();
        $this->post('/pervaya-poezdka/recovery', array_replace($fields, ['new_password_confirmation' => 'wrong']))->assertUnprocessable();
        $this->assertSame($old, json_decode(file_get_contents($path), true));
        $this->post('/pervaya-poezdka/recovery', $fields)->assertOk();
        $record = json_decode(file_get_contents($path), true);
        $this->assertSame($old['html'], $record['html']);
        $this->assertSame($old['sha256'], $record['sha256']);
        $this->assertTrue(password_verify($new, $record['password_hash']));
        $this->assertFalse(password_verify(self::PASSWORD, $record['password_hash']));
        $this->post('/pervaya-poezdka/recovery', $fields)->assertStatus(410);
        $this->assertSame($record, json_decode(file_get_contents($path), true));
        $this->get('/pervaya-poezdka/recovery')->assertNotFound();
        $this->post('/pervaya-poezdka/login', ['password' => $new])->assertRedirect('/pervaya-poezdka');
        $this->get('/pervaya-poezdka')->assertOk()->assertSee('private-catalog-fixture');
    }

    public function test_expired_owner_key_cannot_change_existing_catalog(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14T00:00:00Z'));
        $this->actingAs($this->account('admin'));
        $this->post('/admin/pervaya-poezdka', $this->upload())->assertOk();
        $path = $this->directory.'/release.json';
        $old = json_decode(file_get_contents($path), true);
        unset($old['recovery_id']);
        file_put_contents($path, json_encode($old));
        $this->app['auth']->guard()->logout();
        $key = str_repeat('k', 43);
        config(['first-trip.recovery_digest' => hash('sha256', $key)]);

        $this->get('/pervaya-poezdka/recovery')->assertNotFound();
        $this->post('/pervaya-poezdka/recovery', [
            'recovery_key' => $key,
            'new_password' => 'J8!m3Qz',
            'new_password_confirmation' => 'J8!m3Qz',
        ])->assertForbidden();
        $this->assertSame($old, json_decode(file_get_contents($path), true));
    }

    public function test_family_sync_requires_family_login_and_rejects_stale_revision(): void
    {
        $url = '/pervaya-poezdka/family-state';
        $key = '01|ISOFIX|Base G|2024|2021–2024';
        $data = ['version' => 1, 'exact' => (object) [$key => [
            'votes' => ['a' => 'like', 'b' => ''], 'checks' => (object) [],
            'store' => '', 'date' => '', 'serial' => '', 'notes' => 'fixture note', 'archived' => false,
        ]], 'legacyVotes' => (object) [], 'legacyVisits' => (object) []];
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->account('admin'));
        $this->post('/admin/pervaya-poezdka', $this->upload())->assertOk();
        $this->getJson($url)->assertUnauthorized();
        $this->postJson($url, ['revision' => 0, 'data' => $data])->assertUnauthorized();
        $this->post('/pervaya-poezdka/login', ['password' => self::PASSWORD])->assertRedirect('/pervaya-poezdka');
        $response = $this->getJson($url)->assertOk()->assertJsonPath('revision', 0)->assertJsonPath('data', null);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertIsString($response->json('csrf'));
        $this->postJson($url, ['revision' => 0, 'data' => $data])->assertOk()->assertJsonPath('revision', 1);
        $path = $this->directory.'/family-state.json';
        $first = file_get_contents($path);
        $this->assertSame(0600, fileperms($path) & 0777);
        $data['exact']->{$key}['votes']['b'] = 'maybe';
        $this->postJson($url, ['revision' => 0, 'data' => $data])->assertStatus(409)->assertJsonPath('revision', 1);
        $this->assertSame($first, file_get_contents($path));
        $this->postJson($url, ['revision' => 1, 'data' => $data])->assertOk()->assertJsonPath('revision', 2);
        $this->getJson($url)->assertOk()->assertJsonPath('revision', 2)
            ->assertJsonPath('data.exact.'.$key.'.votes.b', 'maybe');
        $unknown = '01|ISOFIX|unknown|2024|2021–2024';
        $data['exact']->{$unknown} = $data['exact']->{$key};
        $this->postJson($url, ['revision' => 2, 'data' => $data])->assertUnprocessable();
        unset($data['exact']->{$unknown});
        $data['exact']->{$key}['votes']['a'] = 'invalid';
        $this->postJson($url, ['revision' => 2, 'data' => $data])->assertUnprocessable();
        $this->getJson($url)->assertJsonPath('revision', 2);
        $this->post('/pervaya-poezdka/logout')->assertRedirect('/pervaya-poezdka');
        $this->getJson($url)->assertUnauthorized();
        $this->postJson($url, ['revision' => 2, 'data' => $data])->assertUnauthorized();
    }

    public function test_authenticated_family_can_upgrade_only_approved_bytes_and_preserve_state(): void
    {
        $url = '/pervaya-poezdka/update';
        $new = '<!doctype html><h1>approved-new-fixture</h1>';
        $this->actingAs($this->account('admin'));
        $this->post('/admin/pervaya-poezdka', $this->upload())->assertOk();
        $path = $this->directory.'/release.json';
        $old = json_decode(file_get_contents($path), true);
        config(['first-trip.previous_sha256' => $old['sha256'], 'first-trip.sha256' => hash('sha256', $new)]);
        $this->get($url)->assertUnauthorized();
        $this->post($url, ['catalog' => UploadedFile::fake()->createWithContent('catalog.html', $new)])->assertUnauthorized();
        $this->app['auth']->guard()->logout();
        $this->post('/pervaya-poezdka/login', ['password' => self::PASSWORD])->assertRedirect('/pervaya-poezdka');
        $data = ['version' => 1, 'exact' => (object) [], 'legacyVotes' => (object) [], 'legacyVisits' => (object) []];
        $this->postJson('/pervaya-poezdka/family-state', ['revision' => 0, 'data' => $data])->assertOk();
        $statePath = $this->directory.'/family-state.json';
        $state = file_get_contents($statePath);
        $this->get($url)->assertOk()->assertSee('Установить обновление');
        $this->post($url, ['catalog' => UploadedFile::fake()->createWithContent('catalog.html', 'wrong')])->assertUnprocessable();
        $this->assertSame($old, json_decode(file_get_contents($path), true));
        $this->post($url, ['catalog' => UploadedFile::fake()->createWithContent('catalog.html', $new)])->assertOk();
        $record = json_decode(file_get_contents($path), true);
        $this->assertSame($new, $record['html']);
        $this->assertSame(hash('sha256', $new), $record['sha256']);
        $this->assertSame($old['password_hash'], $record['password_hash']);
        $this->assertSame($old['recovery_id'], $record['recovery_id']);
        $this->assertSame($state, file_get_contents($statePath));
        $this->assertSame(self::HTML, file_get_contents($this->directory.'/catalog-previous-'.$old['sha256'].'.html'));
        $this->get('/pervaya-poezdka')->assertOk()->assertSee('approved-new-fixture');
        $this->get($url)->assertOk()->assertSee('Каталог уже обновлён');
        $this->post($url, ['catalog' => UploadedFile::fake()->createWithContent('catalog.html', self::HTML)])->assertUnprocessable();
        $this->assertSame($record, json_decode(file_get_contents($path), true));
        $this->getJson('/pervaya-poezdka/family-state')->assertOk()->assertJsonPath('revision', 1);
    }
}
