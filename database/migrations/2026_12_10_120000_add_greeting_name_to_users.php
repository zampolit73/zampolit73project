<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('greeting_name', 40)->nullable();
        });

        // Exact, normalized aliases only. Production usernames are not in Git.
        // Unrecognized or ambiguous accounts remain unset for admin review.
        $aliases = [
            'Валера' => ['валера', 'валерий', 'valera', 'valeriy', 'valery', 'valerii', 'руссков', 'russkov', 'валерийруссков', 'руссковвалерий', 'valeriyrusskov', 'russkovvaleriy', 'valeryrusskov', 'russkovvalery', 'vrusskov', 'russkovv', 'zampolit73', 'zampolit'],
            'Юлия' => ['юлия', 'yulia', 'julia', 'yuliya', 'iuliia', 'филиппова', 'filippova', 'filipova', 'philipppova', 'юлияфилиппова', 'филипповаюлия', 'yuliafilippova', 'juliafilippova', 'yuliyafilippova', 'filippovayulia', 'filippovajulia', 'filippovayuliya', 'yfilippova', 'jfilippova', 'filippovay', 'filippovaj'],
            'Александр' => ['александр', 'alexander', 'alexandr', 'aleksandr', 'носков', 'noskov', 'александрносков', 'носковалександр', 'alexandernoskov', 'alexandrnoskov', 'aleksandrnoskov', 'noskovalexander', 'noskovalexandr', 'noskovaleksandr', 'anoskov', 'noskova'],
        ];
        $users = DB::table('users')->select('id', 'username', 'role')->get();
        foreach ($aliases as $name => $logins) {
            $matches = $users->filter(function ($user) use ($logins) {
                $login = preg_replace('/[\s._-]+/u', '', mb_strtolower($user->username));
                return in_array($login, $logins, true);
            });
            if ($name === 'Валера' && $matches->isEmpty()) {
                // Legacy bootstrap convention: only the single administrator
                // with the exact default login may receive the owner's greeting.
                $admins = $users->where('role', 'admin');
                if ($admins->count() === 1 && $admins->first()->username === 'admin') {
                    $matches = $admins;
                }
            }
            if ($matches->count() === 1) {
                DB::table('users')->where('id', $matches->first()->id)
                    ->whereNull('greeting_name')->update(['greeting_name' => $name]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('greeting_name');
        });
    }
};
