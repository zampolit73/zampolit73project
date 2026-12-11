<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FirstTripController extends Controller
{
    // The catalog itself must never be committed to this public repository.
    private const RELEASE_SHA256 = 'f7e87d5fea9848c8275d80fdf4dc2fc8536bbec243a20e756a3a244312d12edb';
    private const PREVIOUS_SHA256 = 'f2922c6e48066c0ec67ba4e1ba4b96a290aa56004ed8c0fc66a49d3a823e7ac6';


    // Explicit, one-time owner-authorized recovery. Only a digest is committed.
    private const RECOVERY_ID = 'family-recovery-2026-12-11-01';
    private const RECOVERY_SHA256 = '6e21d92d2e164e495e0385a00aa5bc2d491f245c9680d6b7abdeda8a8bfc8041';
    private const RECOVERY_EXPIRES = '2026-12-13T23:59:59Z';

    private function recoveryPending(array $record): bool
    {
        return ($record['recovery_id'] ?? null) !== self::RECOVERY_ID;
    }

    private function directory(): string
    {
        return config('first-trip.directory', storage_path('app/private/first-trip'));
    }

    private function readRelease(): ?array
    {
        $path = $this->directory().'/release.json';
        if (!is_file($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        $record = $raw === false ? null : json_decode($raw, true);
        abort_unless(is_array($record)
            && is_string($record['html'] ?? null)
            && is_string($record['password_hash'] ?? null)
            && is_string($record['sha256'] ?? null)
            && hash_equals($record['sha256'], hash('sha256', $record['html'])), 503);
        return $record;
    }

    private function privateResponse(string $body, int $status = 200, array $headers = []): Response
    {
        return response($body, $status, array_merge([
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
        ], $headers));
    }

    private function sessionMarker(array $record): string
    {
        return hash('sha256', $record['password_hash']);
    }

    public function show(Request $request): Response
    {
        $record = $this->readRelease();
        if ($record === null) {
            return $this->privateResponse('Каталог ещё не установлен.', 404);
        }
        if ($this->recoveryPending($record)) {
            $request->session()->forget('first_trip.family');
            return $this->privateResponse('<h1>Семейный пароль сброшен</h1><p><a href="/pervaya-poezdka/recovery">Установить новый пароль по одноразовому ключу</a></p>', 401);
        }
        $marker = $request->session()->get('first_trip.family');
        if (!is_string($marker) || !hash_equals($this->sessionMarker($record), $marker)) {
            $token = e(csrf_token());
            $action = e(route('first-trip.login', [], false));
            return $this->privateResponse(<<<HTML
<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Первая поездка — семейный вход</title>
<style>body{font:16px/1.6 system-ui;margin:60px auto;max-width:440px;padding:0 24px;color:#20352e;background:#f6f7f3}main{background:white;padding:28px;border:1px solid #dce2dc;border-radius:18px}label,input{display:block;width:100%;box-sizing:border-box}input,button{font:inherit;margin-top:10px;padding:12px;border:1px solid #dce2dc;border-radius:8px}button{width:100%;background:#205d4d;color:white}</style>
<main><h1>Первая поездка</h1><p>Закрытый семейный каталог. Введите семейный пароль.</p>
<form method="post" action="{$action}"><input type="hidden" name="_token" value="{$token}">
<label>Пароль <input type="password" name="password" autocomplete="current-password" required></label><button type="submit">Войти</button></form></main></html>
HTML, 401);
        }
        return $this->privateResponse($record['html']);
    }

    public function login(Request $request)
    {
        $record = $this->readRelease();
        $password = $request->input('password');
        if ($record === null || $this->recoveryPending($record) || !is_string($password) || strlen($password) < 7 || strlen($password) > 64
            || !password_verify($password, $record['password_hash'])) {
            $request->session()->forget('first_trip.family');
            return $this->privateResponse('Неверный пароль. <a href="/pervaya-poezdka">Попробовать снова</a>', 401);
        }
        $request->session()->regenerate();
        $request->session()->put('first_trip.family', $this->sessionMarker($record));
        return redirect()->route('first-trip.show')->header('Cache-Control', 'private, no-store');
    }

    public function logout(Request $request)
    {
        $request->session()->forget('first_trip.family');
        $request->session()->regenerate();
        return redirect()->route('first-trip.show')->header('Cache-Control', 'private, no-store');
    }

    public function setup(): Response
    {
        $record = $this->readRelease();
        $status = $record === null ? 'Каталог ещё не установлен.' : 'Каталог установлен. Для обновления нужен действующий семейный пароль.';
        $token = e(csrf_token());
        $action = e(route('first-trip.install', [], false));
        $url = e(route('first-trip.show', [], false));
        $passwordForm = '';
        if ($record !== null) {
            $change = e(route('first-trip.password', [], false));
            $passwordForm = <<<FORM
<hr><h2>Сменить семейный пароль</h2>
<p>Каталог перезагружать не нужно. После смены потребуется повторный вход на всех устройствах.</p>
<form method="post" action="{$change}">
<input type="hidden" name="_token" value="{$token}">
<label>Пароль администратора «Замполит73» <input type="password" name="current_password" autocomplete="current-password" required></label>
<p>Старый семейный пароль не нужен. Новый пароль заменит его и закроет старые семейные сеансы.</p>
<label>Новый пароль (7–64 ASCII-символа без пробелов) <input type="password" name="new_password" minlength="7" maxlength="64" autocomplete="new-password" required></label>
<label>Повторите новый пароль <input type="password" name="new_password_confirmation" minlength="7" maxlength="64" autocomplete="new-password" required></label>
<button type="submit">Сбросить семейный пароль</button></form>
FORM;
        }
        return $this->privateResponse(<<<HTML
<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Первая поездка — установка</title>
<style>body{font:16px/1.6 system-ui;margin:40px auto;max-width:650px;padding:0 20px;color:#20352e;background:#f6f7f3}label{display:block;margin:20px 0}input,button{font:inherit}button{background:#205d4d;color:white;border:0;border-radius:8px;padding:12px 18px}a{color:#205d4d}</style>
<h1>Первая поездка</h1><p>{$status}</p><p>Загрузите утверждённый HTML. Файл будет сохранён вне публичной папки. Для входа в каталог используется отдельный семейный пароль.</p>
<form method="post" action="{$action}" enctype="multipart/form-data">
<input type="hidden" name="_token" value="{$token}">
<label>Файл каталога <input type="file" name="catalog" accept=".html,text/html" required></label>
<label>Семейный пароль (7–64 ASCII-символа) <input type="password" name="password" minlength="7" maxlength="64" autocomplete="off" required></label>
<button type="submit">Установить / обновить каталог</button></form>
{$passwordForm}
<p><a href="{$url}">Открыть семейный каталог</a></p></html>
HTML);
    }

    public function install(Request $request): Response
    {
        $file = $request->file('catalog');
        $password = $request->input('password');
        if (!$file instanceof \Illuminate\Http\UploadedFile || !$file->isValid() || $file->getSize() > 4 * 1024 * 1024
            || !is_string($password) || !preg_match('/\A[\x21-\x7e]{7,64}\z/D', $password)) {
            return $this->privateResponse('Проверьте файл и пароль (7–64 печатных ASCII-символа без пробелов).', 422);
        }
        $html = file_get_contents($file->getRealPath());
        $expected = config('first-trip.sha256', self::RELEASE_SHA256);
        if ($html === false || !hash_equals($expected, hash('sha256', $html))) {
            return $this->privateResponse('Контрольная сумма не совпадает с утверждённой версией. Файл не установлен.', 422);
        }
        $directory = $this->directory();
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            abort(503);
        }
        $lock = fopen($directory.'/.install.lock', 'c');
        abort_unless($lock !== false, 503);
        $tmp = null;
        try {
            abort_unless(flock($lock, LOCK_EX), 503);
            $old = $this->readRelease();
            if ($old !== null && ($this->recoveryPending($old) || !password_verify($password, $old['password_hash']))) {
                return $this->privateResponse('Для обновления требуется действующий семейный пароль.', 403);
            }
            $record = json_encode([
                'html' => $html,
                'sha256' => $expected,
                'password_hash' => $old['password_hash'] ?? password_hash($password, PASSWORD_BCRYPT),
                'recovery_id' => self::RECOVERY_ID,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $tmp = tempnam($directory, '.release-');
            abort_unless($tmp !== false && chmod($tmp, 0600), 503);
            abort_unless(file_put_contents($tmp, $record) === strlen($record), 503);
            abort_unless(rename($tmp, $directory.'/release.json'), 503);
            $tmp = null;
        } finally {
            if (is_string($tmp) && is_file($tmp)) {
                unlink($tmp);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $url = e(route('first-trip.show', [], false));
        return $this->privateResponse("<h1>Каталог установлен</h1><p><a href=\"{$url}\">Открыть «Первую поездку»</a></p>");
    }

    public function changePassword(Request $request): Response
    {
        $current = $request->input('current_password');
        $new = $request->input('new_password');
        $confirmation = $request->input('new_password_confirmation');
        if (!is_string($current) || $current === '' || strlen($current) > 1024
            || !is_string($new) || !preg_match('/\A[\x21-\x7e]{7,64}\z/D', $new)
            || !is_string($confirmation) || !hash_equals($new, $confirmation)) {
            return $this->privateResponse('Проверьте новый пароль (7–64 печатных ASCII-символа без пробелов) и его подтверждение.', 422);
        }
        $directory = $this->directory();
        if (!is_dir($directory)) {
            return $this->privateResponse('Каталог ещё не установлен.', 404);
        }
        $lock = fopen($directory.'/.install.lock', 'c');
        abort_unless($lock !== false, 503);
        $tmp = null;
        try {
            abort_unless(flock($lock, LOCK_EX), 503);
            $record = $this->readRelease();
            if ($record === null) {
                return $this->privateResponse('Каталог ещё не установлен.', 404);
            }
            if ($request->user()?->role !== 'admin' || !\Illuminate\Support\Facades\Hash::check($current, $request->user()->getAuthPassword())) {
                return $this->privateResponse('Неверный пароль администратора.', 403);
            }
            $record['password_hash'] = password_hash($new, PASSWORD_BCRYPT);
            $record['recovery_id'] = self::RECOVERY_ID;
            $json = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $tmp = tempnam($directory, '.release-');
            abort_unless($tmp !== false && chmod($tmp, 0600), 503);
            abort_unless(file_put_contents($tmp, $json) === strlen($json), 503);
            abort_unless(rename($tmp, $directory.'/release.json'), 503);
            $tmp = null;
        } finally {
            if (is_string($tmp) && is_file($tmp)) {
                unlink($tmp);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $request->session()->forget('first_trip.family');
        $url = e(route('first-trip.show', [], false));
        return $this->privateResponse("<h1>Семейный пароль изменён</h1><p>Войдите с новым паролем на всех устройствах.</p><p><a href=\"{$url}\">Открыть каталог</a></p>");
    }

    public function recoveryForm(): Response
    {
        $record = $this->readRelease();
        if ($record === null || !$this->recoveryPending($record)
            || time() > strtotime(self::RECOVERY_EXPIRES)) {
            return $this->privateResponse('Одноразовое восстановление недоступно. <a href="/pervaya-poezdka">К каталогу</a>', 404);
        }
        $token = e(csrf_token());
        $action = e(route('first-trip.recover', [], false));
        return $this->privateResponse(<<<HTML
<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Первая поездка — восстановление</title>
<style>body{font:16px/1.6 system-ui;margin:48px auto;max-width:460px;padding:0 24px;color:#20352e;background:#f6f7f3}main{background:white;padding:28px;border:1px solid #dce2dc;border-radius:18px}label,input{display:block;width:100%;box-sizing:border-box}input,button{font:inherit;margin:8px 0 14px;padding:12px;border:1px solid #dce2dc;border-radius:8px}button{width:100%;background:#205d4d;color:white}</style>
<main><h1>Новый семейный пароль</h1><p>Введите одноразовый ключ восстановления и задайте пароль. Старый пароль не нужен.</p>
<form method="post" action="{$action}"><input type="hidden" name="_token" value="{$token}">
<label>Ключ восстановления <input type="password" name="recovery_key" autocomplete="off" required maxlength="43"></label>
<label>Новый пароль <input type="password" name="new_password" minlength="7" maxlength="64" autocomplete="new-password" required></label>
<label>Повторите пароль <input type="password" name="new_password_confirmation" minlength="7" maxlength="64" autocomplete="new-password" required></label>
<button type="submit">Установить пароль</button></form></main></html>
HTML);
    }

    public function recover(Request $request): Response
    {
        $key = $request->input('recovery_key');
        $new = $request->input('new_password');
        $confirm = $request->input('new_password_confirmation');
        if (!is_string($new) || !preg_match('/\A[\x21-\x7e]{7,64}\z/D', $new)
            || !is_string($confirm) || !hash_equals($new, $confirm)) {
            return $this->privateResponse('Проверьте новый пароль и его подтверждение.', 422);
        }
        if (!is_string($key) || strlen($key) !== 43
            || time() > strtotime(self::RECOVERY_EXPIRES)
            || !hash_equals(config('first-trip.recovery_digest', self::RECOVERY_SHA256), hash('sha256', $key))) {
            return $this->privateResponse('Неверный или просроченный ключ восстановления.', 403);
        }
        $directory = $this->directory();
        if (!is_dir($directory)) {
            return $this->privateResponse('Каталог ещё не установлен.', 404);
        }
        $lock = fopen($directory.'/.install.lock', 'c');
        abort_unless($lock !== false, 503);
        $tmp = null;
        try {
            abort_unless(flock($lock, LOCK_EX), 503);
            $record = $this->readRelease();
            if ($record === null || !$this->recoveryPending($record) || time() > strtotime(self::RECOVERY_EXPIRES)) {
                return $this->privateResponse('Восстановление уже завершено или недоступно.', 410);
            }
            $record['password_hash'] = password_hash($new, PASSWORD_BCRYPT);
            $record['recovery_id'] = self::RECOVERY_ID;
            $json = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $tmp = tempnam($directory, '.release-');
            abort_unless($tmp !== false && chmod($tmp, 0600), 503);
            abort_unless(file_put_contents($tmp, $json) === strlen($json), 503);
            abort_unless(rename($tmp, $directory.'/release.json'), 503);
            $tmp = null;
        } finally {
            if (is_string($tmp) && is_file($tmp)) {
                unlink($tmp);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $request->session()->forget('first_trip.family');
        return $this->privateResponse('<h1>Пароль установлен</h1><p>Ключ восстановления использован и больше не действует.</p><p><a href="/pervaya-poezdka">Войти с новым паролем</a></p>');
    }

    private function familySyncAuthorized(Request $request): bool
    {
        $record = $this->readRelease();
        $marker = $request->session()->get('first_trip.family');
        return $record !== null && !$this->recoveryPending($record)
            && is_string($marker) && hash_equals($this->sessionMarker($record), $marker);
    }

    private function syncJson(array $payload, int $status = 200): Response
    {
        return $this->privateResponse(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $status,
            ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    private function syncSnapshot(): array
    {
        $path = $this->directory().'/family-state.json';
        if (!is_file($path)) {
            return ['revision' => 0, 'data' => null, 'updatedAt' => null];
        }
        $raw = file_get_contents($path);
        $snapshot = $raw === false ? null : json_decode($raw, true);
        abort_unless(is_array($snapshot) && is_int($snapshot['revision'] ?? null)
            && $snapshot['revision'] > 0 && is_string($snapshot['data'] ?? null)
            && is_string($snapshot['updatedAt'] ?? null), 503);
        $snapshot['data'] = json_decode($snapshot['data'], false, 32, JSON_THROW_ON_ERROR);
        abort_unless($this->validFamilyData($snapshot['data']), 503);
        return $snapshot;
    }

    private function syncText(mixed $value, int $limit): bool
    {
        return is_string($value) && mb_strlen($value, 'UTF-8') <= $limit;
    }

    private function syncFields(mixed $object, array $fields): bool
    {
        if (!is_object($object)) {
            return false;
        }
        $keys = array_keys(get_object_vars($object));
        sort($keys);
        sort($fields);
        return $keys === $fields;
    }

    private function syncVotes(mixed $votes): bool
    {
        return $this->syncFields($votes, ['a', 'b'])
            && in_array($votes->a, ['', 'like', 'maybe', 'no'], true)
            && in_array($votes->b, ['', 'like', 'maybe', 'no'], true);
    }

    private function validFamilyData(mixed $data): bool
    {
        if (!$this->syncFields($data, ['version', 'exact', 'legacyVotes', 'legacyVisits'])
            || $data->version !== 1 || !is_object($data->exact) || !is_object($data->legacyVotes)
            || !is_object($data->legacyVisits)
            || count(get_object_vars($data->exact)) > 49
            || count(get_object_vars($data->legacyVotes)) > 39
            || count(get_object_vars($data->legacyVisits)) > 78) {
            return false;
        }
        foreach (get_object_vars($data->exact) as $key => $item) {
            if (!preg_match('/\A[0-9]{2}(?:\|[^|\x00-\x1f]{1,160}){4}\z/uD', (string) $key)
                || !$this->syncFields($item, ['votes', 'checks', 'store', 'date', 'serial', 'notes', 'archived'])
                || !$this->syncVotes($item->votes) || !is_object($item->checks) || !is_bool($item->archived)
                || !$this->syncText($item->store, 300) || !$this->syncText($item->date, 20)
                || !$this->syncText($item->serial, 300) || !$this->syncText($item->notes, 4000)) {
                return false;
            }
            foreach (get_object_vars($item->checks) as $check => $value) {
                if (!in_array($check, ['identity', 'recall', 'shop', 'manual', 'vehicle', 'fit', 'child', 'eli'], true)
                    || !$this->syncFields($value, ['status', 'note', 'scope', 'date'])
                    || !in_array($value->status, ['', 'ok', 'fail', 'na'], true)
                    || !$this->syncText($value->note, 4000) || !$this->syncText($value->scope, 500)
                    || !$this->syncText($value->date, 40)) {
                    return false;
                }
            }
        }
        foreach (get_object_vars($data->legacyVotes) as $key => $votes) {
            if (!preg_match('/\A[0-9]{2}\z/D', (string) $key) || !$this->syncVotes($votes)) {
                return false;
            }
        }
        foreach (get_object_vars($data->legacyVisits) as $key => $visit) {
            if (!preg_match('/\A[0-9]{2}:(belt|iso)\z/D', (string) $key)
                || !$this->syncFields($visit, ['checks', 'store', 'date', 'config', 'notes'])
                || !is_object($visit->checks) || !$this->syncText($visit->store, 200)
                || !$this->syncText($visit->date, 20) || !$this->syncText($visit->config, 200)
                || !$this->syncText($visit->notes, 4000)) {
                return false;
            }
            foreach (get_object_vars($visit->checks) as $check => $status) {
                if (!in_array($check, ['manual', 'airbag', 'mount', 'recall', 'child', 'eli', 'shop', 'carry'], true)
                    || !in_array($status, ['', 'ok', 'fail', 'na'], true)) {
                    return false;
                }
            }
        }
        return true;
    }

    public function familyState(Request $request): Response
    {
        if (!$this->familySyncAuthorized($request)) {
            return $this->syncJson(['error' => 'family_login_required'], 401);
        }
        $lock = fopen($this->directory().'/.install.lock', 'c');
        abort_unless($lock !== false, 503);
        try {
            abort_unless(flock($lock, LOCK_SH), 503);
            if (!$this->familySyncAuthorized($request)) {
                return $this->syncJson(['error' => 'family_login_required'], 401);
            }
            return $this->syncJson($this->syncSnapshot() + ['csrf' => csrf_token()]);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function saveFamilyState(Request $request): Response
    {
        if (!$this->familySyncAuthorized($request)) {
            return $this->syncJson(['error' => 'family_login_required'], 401);
        }
        $raw = $request->getContent();
        if (!$request->isJson() || strlen($raw) > 524288) {
            return $this->syncJson(['error' => 'invalid_or_large_snapshot'], 422);
        }
        $input = json_decode($raw, false, 32);
        if (!$this->syncFields($input, ['revision', 'data']) || !is_int($input->revision)
            || $input->revision < 0 || !$this->validFamilyData($input->data)) {
            return $this->syncJson(['error' => 'invalid_snapshot'], 422);
        }
        $directory = $this->directory();
        $lock = fopen($directory.'/.install.lock', 'c');
        abort_unless($lock !== false, 503);
        $tmp = null;
        try {
            abort_unless(flock($lock, LOCK_EX), 503);
            if (!$this->familySyncAuthorized($request)) {
                return $this->syncJson(['error' => 'family_login_required'], 401);
            }
            $old = $this->syncSnapshot();
            if ($input->revision !== $old['revision']) {
                return $this->syncJson(['error' => 'revision_conflict', 'revision' => $old['revision']], 409);
            }
            $next = ['revision' => $old['revision'] + 1,
                'data' => json_encode($input->data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'updatedAt' => now()->toIso8601String()];
            $json = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $tmp = tempnam($directory, '.family-');
            abort_unless($tmp !== false && chmod($tmp, 0600), 503);
            abort_unless(file_put_contents($tmp, $json) === strlen($json), 503);
            abort_unless(rename($tmp, $directory.'/family-state.json'), 503);
            $tmp = null;
            return $this->syncJson(['revision' => $next['revision'], 'updatedAt' => $next['updatedAt']]);
        } finally {
            if (is_string($tmp) && is_file($tmp)) {
                unlink($tmp);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function familyUpdateForm(Request $request): Response
    {
        if (!$this->familySyncAuthorized($request)) {
            return $this->privateResponse('<h1>Войдите в семейный каталог</h1><p><a href="/pervaya-poezdka">Войти</a></p>', 401);
        }
        $record = $this->readRelease();
        $expected = config('first-trip.sha256', self::RELEASE_SHA256);
        if (hash_equals($expected, $record['sha256'])) {
            return $this->privateResponse('<h1>Каталог уже обновлён</h1><p><a href="/pervaya-poezdka">Открыть каталог</a></p>');
        }
        if (!hash_equals(config('first-trip.previous_sha256', self::PREVIOUS_SHA256), $record['sha256'])) {
            return $this->privateResponse('Для этой версии автоматическое обновление не предусмотрено.', 409);
        }
        $token = e(csrf_token());
        $action = e(route('first-trip.family-update-save', [], false));
        return $this->privateResponse(<<<HTML
<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Первая поездка — обновление</title>
<style>body{font:16px/1.6 system-ui;margin:48px auto;max-width:540px;padding:0 20px;color:#20352e;background:#f6f7f3}main{background:white;padding:26px;border:1px solid #dce2dc;border-radius:18px}input,button{font:inherit;max-width:100%;box-sizing:border-box}button{display:block;margin:20px 0;padding:12px 18px;border:0;border-radius:8px;background:#205d4d;color:white}a{color:#205d4d}</style>
<main><h1>Обновление каталога 31.6</h1><p>Сохраните резервную копию семейного выбора в текущем каталоге. Затем загрузите утверждённый HTML-файл DR31_6_sync.html. Пароль и серверные семейные записи останутся прежними.</p>
<p><a href="/pervaya-poezdka">Вернуться в каталог</a></p>
<form method="post" action="{$action}" enctype="multipart/form-data">
<input type="hidden" name="_token" value="{$token}">
<label>Файл каталога <input type="file" name="catalog" accept=".html,text/html" required></label>
<button type="submit">Установить обновление</button></form></main></html>
HTML);
    }

    public function familyUpdate(Request $request): Response
    {
        if (!$this->familySyncAuthorized($request)) {
            return $this->privateResponse('Требуется вход в семейный каталог.', 401);
        }
        $file = $request->file('catalog');
        if (!$file instanceof \Illuminate\Http\UploadedFile || !$file->isValid()
            || $file->getSize() > 4 * 1024 * 1024) {
            return $this->privateResponse('Выберите утверждённый HTML-файл (до 4 МиБ).', 422);
        }
        $html = file_get_contents($file->getRealPath());
        $expected = config('first-trip.sha256', self::RELEASE_SHA256);
        if ($html === false || !hash_equals($expected, hash('sha256', $html))) {
            return $this->privateResponse('Файл не соответствует утверждённой версии. Каталог не изменён.', 422);
        }
        $directory = $this->directory();
        $lock = fopen($directory.'/.install.lock', 'c');
        abort_unless($lock !== false, 503);
        $tmp = null;
        try {
            abort_unless(flock($lock, LOCK_EX), 503);
            if (!$this->familySyncAuthorized($request)) {
                return $this->privateResponse('Требуется вход в семейный каталог.', 401);
            }
            $record = $this->readRelease();
            if (hash_equals($expected, $record['sha256'])) {
                return $this->privateResponse('<h1>Каталог уже обновлён</h1><p><a href="/pervaya-poezdka">Открыть каталог</a></p>');
            }
            if (!hash_equals(config('first-trip.previous_sha256', self::PREVIOUS_SHA256), $record['sha256'])) {
                return $this->privateResponse('Для этой версии обновление не предусмотрено.', 409);
            }
            // Keep a private, immutable copy of the previous HTML, not its credentials.
            $archive = $directory.'/catalog-previous-'.$record['sha256'].'.html';
            if (!is_file($archive)) {
                $tmp = tempnam($directory, '.archive-');
                abort_unless($tmp !== false && chmod($tmp, 0600), 503);
                abort_unless(file_put_contents($tmp, $record['html']) === strlen($record['html']), 503);
                abort_unless(rename($tmp, $archive), 503);
                $tmp = null;
            }
            abort_unless(hash_equals($record['sha256'], hash_file('sha256', $archive)), 503);
            $record['html'] = $html;
            $record['sha256'] = $expected;
            $json = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $tmp = tempnam($directory, '.release-');
            abort_unless($tmp !== false && chmod($tmp, 0600), 503);
            abort_unless(file_put_contents($tmp, $json) === strlen($json), 503);
            abort_unless(rename($tmp, $directory.'/release.json'), 503);
            $tmp = null;
        } finally {
            if (is_string($tmp) && is_file($tmp)) {
                unlink($tmp);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return $this->privateResponse('<h1>Каталог обновлён</h1><p>Пароль и семейные записи сохранены.</p><p><a href="/pervaya-poezdka">Открыть новую версию</a></p>');
    }
}
