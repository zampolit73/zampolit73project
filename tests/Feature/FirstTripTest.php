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
        $this->post('/admin/pervaya-poezdka', $this->upload())->assertForbidden();
        $this->assertFileDoesNotExist($this->directory.'/release.json');
    }
}
