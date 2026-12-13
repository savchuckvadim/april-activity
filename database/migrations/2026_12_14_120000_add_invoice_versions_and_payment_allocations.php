<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Журнал счетов конструктора хранит каждую версию счёта, оплаты из 1С
     * распределяются по счетам.
     *
     * 1. konstructor_invoices: один номер может нести несколько разных счетов
     *    (менеджер пересобирал набор под тем же номером). Уникальность
     *    «реквизиты + номер» снимается, ключ версии — «реквизиты + номер +
     *    отпечаток состава» (fingerprint, sha256). Повтор того же состава новой
     *    строки не создаёт. version — порядковый номер версии под номером,
     *    superseded_at — у номера есть версия новее, snapshot — замороженный
     *    состав счёта для детализации 1С. У прежних строк отпечаток пуст:
     *    его заполняет временная ручка админки (backfill).
     *
     * 2. onec_payment_allocations: сколько денег какой платёж 1С положил на
     *    какой счёт. Частичные оплаты копятся, отмена снимает только свою
     *    сумму (released_at), повторное проведение снимает прежние строки
     *    того же платежа и распределяет заново. Оплаченная сумма счёта —
     *    итог активных строк.
     *
     * Prisma-схема правится РУКАМИ (back/prisma/schema.prisma), db pull запрещён.
     */
    public function up(): void
    {
        Schema::table('konstructor_invoices', function (Blueprint $table) {
            $table->dropUnique('konstructor_invoices_provider_rq_id_number_unique');

            $table->char('fingerprint', 64)->nullable()->after('number');
            $table->unsignedInteger('version')->default(1)->after('fingerprint');
            $table->dateTime('superseded_at')->nullable()->after('version');
            $table->json('snapshot')->nullable()->after('rows');

            $table->unique(
                ['provider_rq_id', 'number', 'fingerprint'],
                'konstructor_invoices_rq_number_fingerprint_unique',
            );
            $table->index(['portal_id', 'number'], 'konstructor_invoices_portal_number_index');
        });

        Schema::create('onec_payment_allocations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id')->references('id')->on('portals')->onDelete('cascade');

            $table->uuid('operation_id');
            $table->foreign('operation_id')->references('id')->on('onec_payments')->onDelete('cascade');
            // GUID документа поступления в 1С: по нему отмена и перепроведение снимают строки
            $table->string('payment_id', 64);

            $table->uuid('invoice_id');
            $table->foreign('invoice_id')->references('id')->on('konstructor_invoices')->onDelete('cascade');

            $table->decimal('sum', 15, 2);
            $table->date('payment_date')->nullable();
            // строка снята: отмена, перепроведение или ручная отвязка
            $table->dateTime('released_at')->nullable();

            $table->index(['invoice_id', 'released_at'], 'onec_payment_allocations_invoice_released_index');
            $table->index(['portal_id', 'payment_id'], 'onec_payment_allocations_portal_payment_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onec_payment_allocations');

        Schema::table('konstructor_invoices', function (Blueprint $table) {
            $table->dropIndex('konstructor_invoices_portal_number_index');
            $table->dropUnique('konstructor_invoices_rq_number_fingerprint_unique');
            $table->dropColumn(['fingerprint', 'version', 'superseded_at', 'snapshot']);
            $table->unique(['provider_rq_id', 'number']);
        });
    }
};
