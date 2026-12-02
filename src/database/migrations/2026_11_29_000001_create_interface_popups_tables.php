<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Hostinger/MariaDB: utf8mb4 birleşik index max ~1000 byte.
 * variation_type varsayılan string(255) ile trigger_type(32) birlikte 1000’i aşıyordu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('interface_popups')) {
            Schema::create('interface_popups', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('image_path')->nullable();
                $table->unsignedInteger('display_width')->nullable();
                $table->unsignedInteger('display_height')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('interface_popup_rules')) {
            Schema::create('interface_popup_rules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('popup_id')->constrained('interface_popups')->cascadeOnDelete();
                $table->string('trigger_type', 32); // enter_variation | select_option
                $table->unsignedBigInteger('product_id')->nullable();
                // Kısa tutulur: fabric, color, model_type vb. (utf8mb4 index limiti)
                $table->string('variation_type', 64)->nullable();
                $table->string('variation_name')->nullable();
                $table->unsignedBigInteger('option_id')->nullable();
                $table->string('option_value')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        } else {
            // Önceki başarısız denemede tablo oluşmuş olabilir; kolon uzunluğunu düzelt.
            $this->shortenVariationTypeColumn();
        }

        $this->ensureIndexes();
    }

    public function down(): void
    {
        Schema::dropIfExists('interface_popup_rules');
        Schema::dropIfExists('interface_popups');
    }

    private function shortenVariationTypeColumn(): void
    {
        if (! Schema::hasColumn('interface_popup_rules', 'variation_type')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        try {
            DB::statement('ALTER TABLE `interface_popup_rules` MODIFY `variation_type` VARCHAR(64) NULL');
        } catch (\Throwable $e) {
            Log::warning('interface_popup_rules.variation_type kısaltılamadı', [
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function ensureIndexes(): void
    {
        if (! Schema::hasTable('interface_popup_rules')) {
            return;
        }

        $this->addIndexIfMissing('popup_rules_trigger_type_idx', function (Blueprint $table): void {
            // 32+64 utf8mb4 = 384 byte < 1000
            $table->index(['trigger_type', 'variation_type'], 'popup_rules_trigger_type_idx');
        });

        $this->addIndexIfMissing('popup_rules_option_id_idx', function (Blueprint $table): void {
            $table->index('option_id', 'popup_rules_option_id_idx');
        });

        $this->addIndexIfMissing('popup_rules_product_id_idx', function (Blueprint $table): void {
            $table->index('product_id', 'popup_rules_product_id_idx');
        });
    }

    private function addIndexIfMissing(string $indexName, callable $define): void
    {
        try {
            $exists = collect(DB::select('SHOW INDEX FROM `interface_popup_rules` WHERE Key_name = ?', [$indexName]))
                ->isNotEmpty();
            if ($exists) {
                return;
            }
        } catch (\Throwable $e) {
            // SHOW INDEX desteklenmiyorsa yine de eklemeyi dene
        }

        try {
            Schema::table('interface_popup_rules', function (Blueprint $table) use ($define): void {
                $define($table);
            });
        } catch (\Throwable $e) {
            // Index zorunlu değil; sorgu çalışır, Hostinger limiti tekrar kırılırsa atla.
            Log::warning("interface_popup_rules index eklenemedi: {$indexName}", [
                'message' => $e->getMessage(),
            ]);
        }
    }
};
