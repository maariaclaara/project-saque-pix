<?php

use Hyperf\Database\Schema\Schema;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Migrations\Migration;

class CreateAccountWithdrawTable extends Migration
{
    public function up(): void
    {
        Schema::create('account_withdraw', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // FK para conta
            $table->uuid('account_id');

            $table->string('method', 20)->default('PIX');
            $table->decimal('amount', 18, 2);

            // Agendamento
            $table->boolean('scheduled')->default(false);
            $table->dateTime('scheduled_for')->nullable();

            // Resultado
            $table->boolean('done')->default(false);
            $table->boolean('error')->default(false);
            $table->string('error_reason', 255)->nullable();

            // Para rastreabilidade
            $table->timestamps();

            // FKs e índices
            $table->foreign('account_id')
                ->references('id')
                ->on('account')
                ->onDelete('cascade');

            $table->index('scheduled');
            $table->index('scheduled_for');
            $table->index('done');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_withdraw');
    }
}
