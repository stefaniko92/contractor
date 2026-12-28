<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_companies', function (Blueprint $table) {
            $table->string('pdf_language', 8)->nullable();
            $table->string('pdf_style', 12)->nullable();
            $table->string('pdf_color', 7)->nullable();
            $table->string('pdf_logo_size', 8)->nullable();
            $table->boolean('pdf_hide_brand')->default(false);
            $table->string('issue_place', 120)->nullable();
        });
        Schema::table('clients', fn (Blueprint $table) => $table->unsignedSmallInteger('payment_days')->nullable());
    }

    public function down(): void
    {
        Schema::table('user_companies', fn (Blueprint $table) => $table->dropColumn([
            'pdf_language', 'pdf_style', 'pdf_color', 'pdf_logo_size', 'pdf_hide_brand', 'issue_place',
        ]));
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('payment_days'));
    }
};
