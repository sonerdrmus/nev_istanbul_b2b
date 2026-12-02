<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customization_choices')) {
            Schema::table('customization_choices', function (Blueprint $table) {
                if (! Schema::hasColumn('customization_choices', 'title_en')) {
                    $table->string('title_en')->nullable()->after('title');
                }
                if (! Schema::hasColumn('customization_choices', 'title_it')) {
                    $table->string('title_it')->nullable()->after('title_en');
                }
                if (! Schema::hasColumn('customization_choices', 'description_en')) {
                    $table->text('description_en')->nullable()->after('description');
                }
                if (! Schema::hasColumn('customization_choices', 'description_it')) {
                    $table->text('description_it')->nullable()->after('description_en');
                }
            });
        }

        if (Schema::hasTable('customization_choice_options')) {
            Schema::table('customization_choice_options', function (Blueprint $table) {
                if (! Schema::hasColumn('customization_choice_options', 'label_en')) {
                    $table->string('label_en')->nullable()->after('label');
                }
                if (! Schema::hasColumn('customization_choice_options', 'label_it')) {
                    $table->string('label_it')->nullable()->after('label_en');
                }
            });
        }

        if (Schema::hasTable('extra_variations')) {
            Schema::table('extra_variations', function (Blueprint $table) {
                if (! Schema::hasColumn('extra_variations', 'title_en')) {
                    $table->string('title_en')->nullable()->after('title');
                }
                if (! Schema::hasColumn('extra_variations', 'title_it')) {
                    $table->string('title_it')->nullable()->after('title_en');
                }
                if (! Schema::hasColumn('extra_variations', 'question_en')) {
                    $table->string('question_en')->nullable()->after('question');
                }
                if (! Schema::hasColumn('extra_variations', 'question_it')) {
                    $table->string('question_it')->nullable()->after('question_en');
                }
                if (! Schema::hasColumn('extra_variations', 'info_text_en')) {
                    $table->text('info_text_en')->nullable()->after('info_text');
                }
                if (! Schema::hasColumn('extra_variations', 'info_text_it')) {
                    $table->text('info_text_it')->nullable()->after('info_text_en');
                }
            });
        }

        if (Schema::hasTable('extra_variation_options')) {
            Schema::table('extra_variation_options', function (Blueprint $table) {
                if (! Schema::hasColumn('extra_variation_options', 'label_en')) {
                    $table->string('label_en')->nullable()->after('label');
                }
                if (! Schema::hasColumn('extra_variation_options', 'label_it')) {
                    $table->string('label_it')->nullable()->after('label_en');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customization_choices')) {
            Schema::table('customization_choices', function (Blueprint $table) {
                foreach (['title_en', 'title_it', 'description_en', 'description_it'] as $col) {
                    if (Schema::hasColumn('customization_choices', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('customization_choice_options')) {
            Schema::table('customization_choice_options', function (Blueprint $table) {
                foreach (['label_en', 'label_it'] as $col) {
                    if (Schema::hasColumn('customization_choice_options', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('extra_variations')) {
            Schema::table('extra_variations', function (Blueprint $table) {
                foreach (['title_en', 'title_it', 'question_en', 'question_it', 'info_text_en', 'info_text_it'] as $col) {
                    if (Schema::hasColumn('extra_variations', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('extra_variation_options')) {
            Schema::table('extra_variation_options', function (Blueprint $table) {
                foreach (['label_en', 'label_it'] as $col) {
                    if (Schema::hasColumn('extra_variation_options', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
