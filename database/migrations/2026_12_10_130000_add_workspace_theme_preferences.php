<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_appearance', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('staff_theme', 32);
        });
        DB::table('workspace_appearance')->insert(['id' => 1, 'staff_theme' => 'corporate-light']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('personal_theme', 32)->nullable();
        });

        // Only an unambiguous administrator receives the initial dark preference.
        $admins = DB::table('users')->where('role', 'admin')->get(['id', 'greeting_name']);
        $owners = $admins->filter(fn ($admin) => $admin->greeting_name === 'Валера');
        $target = $owners->count() === 1 ? $owners->first() : ($admins->count() === 1 ? $admins->first() : null);
        if ($target) {
            DB::table('users')->where('id', $target->id)->update(['personal_theme' => 'executive-dark']);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('personal_theme');
        });
        Schema::dropIfExists('workspace_appearance');
    }
};
