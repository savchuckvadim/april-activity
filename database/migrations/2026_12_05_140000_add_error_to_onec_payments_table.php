<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Оплаты из 1С: причина сбоя обработки.
     *
     * 1С получает номер операции сразу, а счёт ищет воркер конструктора.
     * Если обработка упала, state = 'failed', а причина пишется сюда: 1С видит
     * её, когда опрашивает операцию (`GET /api/onec/payments/{operationId}`).
     *
     * Состояния `state` (varchar(16), миграция не нужна): 'queued' — принята,
     * ждёт воркер; 'matched' | 'unmatched' | 'resolved' — обработана;
     * 'failed' — обработка упала.
     *
     * Prisma-схема правится РУКАМИ (back/prisma/schema.prisma), db pull запрещён.
     */
    public function up(): void
    {
        Schema::table('onec_payments', function (Blueprint $table) {
            $table->text('error')->nullable()->after('raw');
        });
    }

    public function down(): void
    {
        Schema::table('onec_payments', function (Blueprint $table) {
            $table->dropColumn('error');
        });
    }
};
