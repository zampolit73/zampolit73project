<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FirstTripController extends Controller
{
    // The catalog itself must never be committed to this public repository.
    private const RELEASE_SHA256 = '6b848059dade6bb4931c47d539d4b182d4bb4be034a8026521c5ccb8796798a9';
    // Hashes of the 51 exact configuration keys from the approved family catalog.
    private const FAMILY_KEY_HASHES = [
        '410c44e560220ad179992c9e4186dfc39970372214659c3e9c8231577bfbed91',
        '0869aa4cdf1284abd69435c0a6d5d56859d1e96a37b03db23b53f9caf4d761ce',
        'ca2127c8c865e1218eb7d515a7103e9493d8d648525e332787b50c3f8abfa4b5',
        '300370e1eee810b32cf907a43d649a0b97d08b6ce53c35022f303c41b68e2f94',
        '65d33a11f1f3f9a1e01d13e9fae6baf844103269dc75a2607c2a4748c070dab7',
        '59785a3e88df33eea7c018d941d44a1b892e69caed95aec4e7ed49637eb174da',
        'eb5517bde22715836bfeb46ae3a0be825dea1201494e3ee33003f485ab8de786',
        'bee1bb73318d451b02dda24a2e28203ba07543b7ff5cdd767d468fe1ff88cf62',
        'cdaaa073bd2f31375da77b29d9b6019499a78228aa786ade26b1c338b54d3329',
        '038946085f920c9c81037f9ee0b942a4f0029bbce56933e6b08e7ea5c09c5902',
        '547f5302e921db3d0a08a96256f7fd6891d93c6fd718a30dad9ff7cecc89c934',
        'e9fb6976ea7956ef80187b79495959aa97f7e0d7daf5c40f6241f633ca5db8b7',
        '3613473966dbb3a33a7a395549e6aa72ee7276757aa4bb209c8b99ed84793fbd',
        '25ceef4c39dcd9de3316c120ab10e4db7ea3e25eb47f5c0f12221b544643e9e0',
        '302e45092ee0a12dc5956d40754a4bb6913c791b2cc83868d4f2d365b185630f',
        'e6a3bd37612726d04ee1b83fa7be916a0dcc9d228cd9bf9c3edfbf175879cc54',
        '76fc053349b7e9a5a9a105801bb6b45dceaa1b099d4354c5877244312d5e4949',
        'bf43fd17afc62052e55e1b3a8a58a993e69d2fabe47bc04199c095f4dc7adc97',
        '19949c1e723a8e7cc61a64cbb66a74d7a95de173ae797b589826ddb00a76204c',
        'f6e56415d820aa22ebcafc510183852b2840e87e56ba12cfa67889175cf2824d',
        '407425d73300411603ff983ac441bc569e320d0189b8edae9b5a93da30ec29ec',
        'a62d7bea3fd10914e01832e0cc43cb1255e5b05616f2b322add0c843d89ac1d0',
        'eb513def5f8d2b02da6d172c16b6673b97fb0a9a65698d2b7b1b685fae7f3554',
        '91fdfaa968b66546c3bad66e8bdf74e578bf41acca0aab4395cfafd6451b4473',
        '32958bedbdd9ad59d3e287979135e307699b652d2643c36c8a058e600cf857e1',
        '31ef536e5029a9202d60315c52bfb7e10d9db8022cc949381e32e1362aad5a36',
        'c34c98c747aa5d62e8bd0d4067eed4ba2190f97fc983c1ffb2fd0532bc780daa',
        '558d598e510f67b1c931ad02a1ddbaf699cfd266afe6cbe970cdfb5eced73b8b',
        'ef5d8825d06fbd493cbc95b8fb215e4afea56942e9390ac2df86f479cb5a2c21',
        '98deda160439a4b1723b025a3caaed5f94304ae5b9f8cf4920fd0b3ede982445',
        '8a36d40170dea73e5b9ab0c90c097cd0afc379ba39c3b18a0ed2f8f6e403233b',
        '1b0d088e60b6d1233797987ead99d00292c1da9905e7612f8097a77cd2956bdb',
        '60c76f4d020786940c72c61be62535ccafa7ece7902d1dedb2fe07150d67cb9e',
        '14cc11ea401a14c1a5a71aa82238d0018067805aa6288d2a6c5f9fbe18c79e64',
        'a3037e802d598e1fb7aa83441299caebc2ecad38aa16e8204d540a93a4e2fa7b',
        '40112b46a20f31dca92cd488a7cb881d2c5ff4df995bba3a4f9e4f25f370fd62',
        'f718234c28860870780beb3b8974abca5e2edd68be152e7fa3b1e6fcf1ee3b64',
        '1ce70f93134210dbfdc365fc967b9b9d17c08343b4aef1ad540bfca9dbed8a2e',
        'cc08ab571aadba802f3ad2ced92ef282bcdde2f7cde70411d76fe4e9caad5ffe',
        '97101fb21ef9b8f794bed170e634a736739a0bea7143348b2ab1baeab73c7bcd',
        '5039bf5439c0554c3531f9385f255350e6932320947138a0dfaa741f2f784fd7',
        '8157e09396a36d6a3f9a18c2657949a7976657d3dc79cea32aba3f1639370094',
        '81ff80a7369212d855902c7ad2fbba8b8c24234f266d202e81d50d25826578cd',
        '39721ef9c9fb6954b350e5636ca4626c3753f3e65716378ba21a88804730c6f0',
        '9403a9abbe7399b2aa97b98250e4c549520cf2e2eae2eb3613cd0e6456aaf7ee',
        '583a288bb1cfd093c3b0b1e0e0f3e2ed3b0478d05c3bec3f1415802a70ef703c',
        '8792a71fbaecd19e853cfc8ddda2acfb29323b3310ae27390fcb768489a443e6',
        '076d0517211e84106cf7467e8b163a49a0d689c0d0ed38d61b84efb6d434531b',
        'bf79aeee98f213419513b5db3155079816143d613b610b316854f596b703a44b',
        '7d96451d0fbb8af3cf270be6ed6ab2e365f58b3e5ad056cd1ad8e2e69c4011ec',
        '06c499a315cebe87b4a83ca7eaaba68d498f9b63bc9465bcbeb870e3f231097c',
    ];
    private const PREVIOUS_SHA256 = 'd488b79be8643541c661264dee152fca5d7672770aa56fe1572348454154f630';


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
<style>
*{box-sizing:border-box}
html{color-scheme:light;background:#f2f5f0}
body{margin:0;display:grid;min-height:100vh;min-height:100svh;align-items:center;justify-items:center;padding:32px 20px;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif;color:#122f2a}
main{width:min(100%,440px);background:white;border-radius:26px;box-shadow:0 16px 45px #163e3410,0 1px 3px #163e3408;overflow:hidden}
.land{width:100%;display:block;aspect-ratio:2.55;background:#e8f0e9}
section{padding:32px 38px 38px}
h1{display:flex;align-items:center;gap:12px;font-size:29px;letter-spacing:-.05em;margin:0 0 11px;line-height:1.15}
.sign77{width:38px;height:38px;flex:none}
p{font-size:15px;color:#4e625b;margin:0 0 25px}
label,input,button{display:block;width:100%}
label{font-size:14px;font-weight:600}
input,button{min-height:50px;border-radius:12px;font:inherit}
input{margin-top:7px;padding:10px 14px;border:1px solid #c4d4cc;background:white;font-size:17px;color:#122f2a}
button{margin-top:20px;padding:12px 18px;background:#14584c;color:white;font-weight:600;border:0;cursor:pointer}
button:hover{background:#0c443b}input:focus-visible,button:focus-visible{outline:3px solid #b05d24;outline-offset:3px}
@media(max-width:460px){body{padding:18px 15px}main{border-radius:22px}section{padding:26px 23px 29px}h1{font-size:clamp(22px,6.5vw,28px);gap:9px}.sign77{width:32px;height:32px}p{font-size:14px;margin-bottom:20px}}
@media(max-height:560px){body{padding-block:15px}.land{display:none}section{padding-block:24px}}
</style>
<main>
<svg class="land" viewBox="0 0 560 220" aria-hidden="true" fill="none">
<defs>
<linearGradient id="sky" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#d9ebe6"/><stop offset=".78" stop-color="#fff0d8"/></linearGradient>
<linearGradient id="sun" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#ffbd75"/><stop offset="1" stop-color="#ffdfaf"/></linearGradient>
<path id="pine" d="M0 -64 6 -42 3 -43 10 -28 5 -30 12 -16 8 -17 15 -4 2 -6 1 0 -1 0 -2 -6 -14 -4 -7 -18 -11 -17 -4 -31 -9 -28 -3 -43 -6 -41Z"/>
</defs>
<path fill="url(#sky)" d="M0 0h560v220H0z"/>
<circle cx="387" cy="82" r="46" fill="url(#sun)"/>
<g fill="#fffffa" opacity=".75"><path d="M48 58q14-8 28-7 22-25 48-2 20-5 34 9Z"/><path d="M265 37q11-6 23-5 16-14 31 0 12-1 22 5Z"/></g>
<path fill="#c2d8cc" d="M0 90 64 77Q82 75 110 91L153 113 197 88Q217 77 240 96L277 116 334 92Q353 87 382 101L472 137 560 112V220H0Z"/>
<path fill="#99bfb2" d="M0 97Q63 74 118 108T246 135Q334 125 407 100T560 74V220H0Z"/>
<path fill="#729f93" d="M0 93C100 92 128 144 244 148Q354 138 403 128T560 89V220H0Z"/>
<path fill="#b6d0b7" d="M0 145Q61 124 170 144T353 143 560 144V220H0Z"/>
<g fill="#588a7a"><use href="#pine" transform="translate(491 160) scale(.64)"/><use href="#pine" transform="translate(514 153) scale(1.2)"/><use href="#pine" transform="translate(539 153) scale(.92)"/><use href="#pine" transform="translate(557 152) scale(1.5)"/><path d="M107 200Q147 180 254 178T449 154Q498 145 560 131V220H107Z"/></g>
<g fill="#3c7667"><use href="#pine" transform="translate(4 167) scale(1.8)"/><use href="#pine" transform="translate(38 164) scale(1.35)"/><use href="#pine" transform="translate(68 170) scale(1.72)"/><use href="#pine" transform="translate(104 172) scale(.98)"/><use href="#pine" transform="translate(122 175) scale(.65)"/><path d="M0 143Q195 164 271 186L425 220H0Z"/></g>
<path fill="#f9edd5" d="M321 145C288 148 240 150 282 156 322 162 412 151 396 167 374 179 225 182 206 220H71C114 190 265 184 347 172 451 157 277 166 252 154 240 148 299 146 321 145Z"/>
<path fill="#245949" d="M560 172Q444 174 316 220H560Z"/>
</svg>
<section><h1><svg class="sign77" viewBox="0 0 40 40" fill="none" aria-hidden="true"><rect width="40" height="40" rx="13" fill="#145649"/><circle cx="23.8" cy="11.8" r="4.8" fill="#FFBA70"/><path d="M4 21.8Q13.5 13.8 22 19Q29 22.6 36 17.5" stroke="#EFF8EA" stroke-width="2.35" stroke-linecap="round"/><path d="M18.7 18.5C30 22.8 15 24.2 15.2 28.5C15.4 31.1 18.4 33 22.2 35.2H30.2C25 31.5 19.8 30.8 20.5 28C21.3 24.8 31.5 22.6 21.5 18.5Z" fill="#EFF8EA"/></svg>Первая поездка</h1><p>Введите пароль, чтобы открыть семейный каталог.</p>
<form method="post" action="{$action}"><input type="hidden" name="_token" value="{$token}">
<label>Пароль <input type="password" name="password" autocomplete="current-password" required></label><button type="submit">Войти</button></form>
</section></main></html>
HTML, 401);
        }
        $html = $record['html'];
        $slot = '<script id="offers8" type="application/json">{}</script>';
        $file = $this->directory().'/offers-v1.json';
        if (str_contains($html, $slot) && is_file($file) && filesize($file) < 262144) {
            $raw = file_get_contents($file);
            $prices = is_string($raw) ? json_decode($raw, true, 12) : null;
            if (is_array($prices) && isset($prices['entries']) && is_array($prices['entries'])) {
                $json = json_encode($prices, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
                if (is_string($json)) {
                    $html = str_replace($slot, '<script id="offers8" type="application/json">'.$json.'</script>', $html);
                }
            }
        }

        return $this->privateResponse($html);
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
            || now()->getTimestamp() > strtotime(self::RECOVERY_EXPIRES)) {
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
            || now()->getTimestamp() > strtotime(self::RECOVERY_EXPIRES)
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
            if ($record === null || !$this->recoveryPending($record) || now()->getTimestamp() > strtotime(self::RECOVERY_EXPIRES)) {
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
            || count(get_object_vars($data->exact)) > 51
            || count(get_object_vars($data->legacyVotes)) > 39
            || count(get_object_vars($data->legacyVisits)) > 78) {
            return false;
        }
        foreach (get_object_vars($data->exact) as $key => $item) {
            if (!preg_match('/\A[0-9]{2}(?:\|[^|\x00-\x1f]{1,160}){4}\z/uD', (string) $key)
                || !in_array(hash('sha256', (string) $key), config('first-trip.family_key_hashes', self::FAMILY_KEY_HASHES), true)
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
            if (!preg_match('/\A(?:0[1-9]|[12][0-9]|3[0-9])\z/D', (string) $key) || !$this->syncVotes($votes)) {
                return false;
            }
        }
        foreach (get_object_vars($data->legacyVisits) as $key => $visit) {
            if (!preg_match('/\A(?:0[1-9]|[12][0-9]|3[0-9]):(belt|iso)\z/D', (string) $key)
                || !$this->syncFields($visit, ['checks', 'store', 'date', 'config', 'notes'])
                || !is_object($visit->checks) || !$this->syncText($visit->store, 200)
                || !$this->syncText($visit->date, 20) || !$this->syncText($visit->config, 200)
                || ($visit->date !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $visit->date))
                || !$this->syncFields($visit->checks, ['manual', 'airbag', 'mount', 'recall', 'child', 'eli', 'shop', 'carry'])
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
