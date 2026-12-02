<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dealer_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('dealer_requests', 'preferred_locale')) {
                $table->string('preferred_locale', 5)->nullable()->after('country');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'preferred_locale')) {
                $table->string('preferred_locale', 5)->nullable()->after('email');
            }
            if (! Schema::hasColumn('users', 'country')) {
                $table->string('country', 120)->nullable()->after('preferred_locale');
            }
        });

        // Mevcut başvurulardan dil tahmin et
        if (Schema::hasColumn('dealer_requests', 'preferred_locale')) {
            $rows = DB::table('dealer_requests')->select('id', 'country', 'preferred_locale')->get();
            foreach ($rows as $row) {
                if (filled($row->preferred_locale)) {
                    continue;
                }
                $locale = \App\Support\CountryCatalog::localeForCountry($row->country);
                DB::table('dealer_requests')->where('id', $row->id)->update([
                    'preferred_locale' => $locale,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('dealer_requests', function (Blueprint $table) {
            if (Schema::hasColumn('dealer_requests', 'preferred_locale')) {
                $table->dropColumn('preferred_locale');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'preferred_locale')) {
                $table->dropColumn('preferred_locale');
            }
            if (Schema::hasColumn('users', 'country')) {
                $table->dropColumn('country');
            }
        });
    }
};
