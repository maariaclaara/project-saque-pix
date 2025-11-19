<?php

use Hyperf\Database\Schema\Schema;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Migrations\Migration;

class CreateAccountWithdrawPixTable extends Migration
{
    public function up(): void
    {
        Schema::create('account_withdraw_pix', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Relacionamento com a tabela de withdraw
            $table->uuid('account_withdraw_id');

            // Apenas email neste case, mas extensível
            $table->string('type', 50)->default('email');
            $table->string('key', 255);

            // Observabilidade
            $table->timestamps();

            // FK
            $table->foreign('account_withdraw_id')
                ->references('id')
                ->on('account_withdraw')
                ->onDelete('cascade');

            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_withdraw_pix');
    }
}
