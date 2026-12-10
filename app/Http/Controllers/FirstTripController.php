<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FirstTripController extends Controller
{
    // The catalog itself must never be committed to this public repository.
    private const RELEASE_SHA256 = 'f2922c6e48066c0ec67ba4e1ba4b96a290aa56004ed8c0fc66a49d3a823e7ac6';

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

    public function show(Request $request): Response
    {
        $record = $this->readRelease();
        if ($record === null) {
            return $this->privateResponse('Каталог ещё не установлен.', 404);
        }
        if ($request->getUser() !== 'family'
            || !is_string($request->getPassword())
            || !password_verify($request->getPassword(), $record['password_hash'])) {
            return $this->privateResponse('Требуется семейный доступ.', 401, [
                'WWW-Authenticate' => 'Basic realm="First Trip", charset="UTF-8"',
            ]);
        }
        return $this->privateResponse($record['html']);
    }

    public function setup(): Response
    {
        $record = $this->readRelease();
        $status = $record === null ? 'Каталог ещё не установлен.' : 'Каталог установлен. Для обновления нужен действующий семейный пароль.';
        $token = e(csrf_token());
        $action = e(route('first-trip.install', [], false));
        $url = e(route('first-trip.show', [], false));
        return $this->privateResponse(<<<HTML
<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Первая поездка — установка</title>
<style>body{font:16px/1.6 system-ui;margin:40px auto;max-width:650px;padding:0 20px;color:#20352e;background:#f6f7f3}label{display:block;margin:20px 0}input,button{font:inherit}button{background:#205d4d;color:white;border:0;border-radius:8px;padding:12px 18px}a{color:#205d4d}</style>
<h1>Первая поездка</h1><p>{$status}</p><p>Загрузите утверждённый HTML. Файл будет сохранён вне публичной папки. Логин для семьи: <b>family</b>.</p>
<form method="post" action="{$action}" enctype="multipart/form-data">
<input type="hidden" name="_token" value="{$token}">
<label>Файл каталога <input type="file" name="catalog" accept=".html,text/html" required></label>
<label>Семейный пароль (16–64 ASCII-символа) <input type="password" name="password" minlength="16" maxlength="64" autocomplete="off" required></label>
<button type="submit">Установить / обновить каталог</button></form>
<p><a href="{$url}">Открыть семейный каталог</a></p></html>
HTML);
    }

    public function install(Request $request): Response
    {
        $file = $request->file('catalog');
        $password = $request->input('password');
        if (!$file || !$file->isValid() || $file->getSize() > 4 * 1024 * 1024
            || !is_string($password) || !preg_match('/\A[\x21-\x7e]{16,64}\z/D', $password)) {
            return $this->privateResponse('Проверьте файл и пароль (16–64 печатных ASCII-символа без пробелов).', 422);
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
            if ($old !== null && !password_verify($password, $old['password_hash'])) {
                return $this->privateResponse('Для обновления требуется действующий семейный пароль.', 403);
            }
            $record = json_encode([
                'html' => $html,
                'sha256' => $expected,
                'password_hash' => $old['password_hash'] ?? password_hash($password, PASSWORD_BCRYPT),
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
}
