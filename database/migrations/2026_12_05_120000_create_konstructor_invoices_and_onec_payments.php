<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Конструктор ↔ 1С: выданные счета и оплаты из 1С.
     *
     * konstructor_invoices — журнал выданных счетов. Строку пишет Nest
     * (apps/konstructor) в момент, когда счётчик выдал номер и счёт
     * сформирован (Word или PDF). Хранится только то, что напечатано в самом
     * счёте: слепок сборки сюда не копируется. По этой строке оплата из 1С
     * находит сделку и понимает, какой именно комплект оплачен (общий набор
     * или набор для сравнения, вариант).
     *   id — uuid, он же ключ счёта: пишется в ленту сделки и в слепок
     *   варианта, по нему оплата идемпотентна.
     *   provider_rq_id + number — номер уникален в пределах реквизитов
     *   поставщика (так считает счётчик).
     *   set_kind — 'general' | 'alternative'; set_index — номер набора для
     *   сравнения (у общего null).
     *   rows — строки счёта: [{ name, quantity, sum }].
     *   status — 'issued' | 'paid' | 'cancelled'.
     *
     * onec_payments — каждая оплата и отмена, пришедшие из 1С. Защищает от
     * повторной отметки (portal_id + payment_id уникальны) и хранит
     * нераспознанные оплаты для ручного разбора в админке.
     *   payment_id — GUID документа поступления в 1С.
     *   status — 'paid' | 'cancelled' (что прислала 1С).
     *   state — 'matched' | 'unmatched' | 'resolved' (resolved — привязали
     *   руками в админке).
     *   match_type — 'number' | 'inn_sum' | 'manual'.
     *   raw — тело запроса 1С как есть.
     *
     * portals.onecKey — ключ обмена 1С этого портала, шифрует Nest (как
     * остальные ключи портала). У каждого портала своя 1С и свой ключ.
     *
     * Читает и пишет Nest (apps/konstructor, apps/admin). Prisma-схема
     * правится РУКАМИ (back/prisma/schema.prisma), db pull запрещён.
     */
    public function up(): void
    {
        Schema::table('portals', function (Blueprint $table) {
            $table->text('onecKey')->nullable(); // ключ обмена 1С, шифруется на стороне nest
        });

        Schema::create('konstructor_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id')->references('id')->on('portals')->onDelete('cascade');
            $table->string('domain');

            $table->unsignedInteger('deal_id');
            $table->unsignedInteger('variant_smart_id')->nullable();
            $table->unsignedInteger('user_id')->nullable();

            // Поставщик: реквизиты (rqs.id) и название на момент выдачи.
            $table->unsignedBigInteger('provider_rq_id');
            $table->string('provider_name')->nullable();
            $table->string('provider_inn', 12)->nullable();

            $table->string('number', 64);
            $table->date('issued_at');

            // Клиент: ИНН может быть пустым (счёт разрешили без ИНН).
            $table->string('client_inn', 12)->nullable();
            $table->string('client_name')->nullable();

            $table->decimal('sum', 15, 2);

            // Что оплачивают: набор, комплект, договор, поставка, строки.
            $table->string('set_kind', 16)->default('general');
            $table->unsignedInteger('set_index')->nullable();
            $table->string('complect_code', 64)->nullable();
            $table->string('complect_title')->nullable();
            $table->string('contract_type', 64)->nullable();
            $table->string('supply_title')->nullable();
            $table->json('rows')->nullable();
            $table->string('file_url', 1000)->nullable();

            $table->string('status', 16)->default('issued');
            $table->dateTime('paid_at')->nullable();
            $table->decimal('paid_sum', 15, 2)->nullable();

            $table->unique(['provider_rq_id', 'number']);
            $table->index(['portal_id', 'client_inn']);
            $table->index(['portal_id', 'deal_id']);
        });

        Schema::create('onec_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id')->references('id')->on('portals')->onDelete('cascade');

            $table->string('payment_id', 64);
            $table->string('status', 16);
            $table->string('number', 64)->nullable();
            $table->date('payment_date')->nullable();
            $table->string('inn', 12)->nullable();
            $table->string('org_inn', 12)->nullable();
            $table->decimal('sum', 15, 2);
            $table->text('purpose')->nullable();

            $table->uuid('invoice_id')->nullable();
            $table->foreign('invoice_id')->references('id')->on('konstructor_invoices')->nullOnDelete();
            $table->string('state', 16);
            $table->string('match_type', 16)->nullable();

            $table->json('raw')->nullable();
            $table->dateTime('processed_at')->nullable();

            $table->unique(['portal_id', 'payment_id', 'status']);
            $table->index(['portal_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onec_payments');
        Schema::dropIfExists('konstructor_invoices');
        Schema::table('portals', function (Blueprint $table) {
            $table->dropColumn('onecKey');
        });
    }
};
