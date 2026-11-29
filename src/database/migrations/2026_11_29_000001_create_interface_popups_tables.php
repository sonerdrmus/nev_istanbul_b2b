<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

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
                $table->string('variation_type')->nullable();
                $table->string('variation_name')->nullable();
                $table->unsignedBigInteger('option_id')->nullable();
                $table->string('option_value')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['trigger_type', 'variation_type'], 'popup_rules_trigger_type_idx');
                $table->index('option_id', 'popup_rules_option_id_idx');
                $table->index('product_id', 'popup_rules_product_id_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('interface_popup_rules');
        Schema::dropIfExists('interface_popups');
    }
};
