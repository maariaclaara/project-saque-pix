<?php

use Hyperf\Database\Schema\Schema;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Migrations\Migration;

class CreateAccountTable extends Migration
{
    public function up(): void
    {
        Schema::create('account', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 150);
            $table->decimal('balance', 18, 2)->default(0);

            // Observabilidade
            $table->timestamps();

            // Index para consultas rápidas por nome (opcional)
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account');
    }
}
