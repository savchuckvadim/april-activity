<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ссылки на оплату счетов физлиц (вкладка «Счета» конструктора, этап F).
     *
     * Одна строка на версию счёта журнала (konstructor_invoices.id, uuid) и
     * сервис ссылок (provider: сейчас только 'april_connect'). Повторный
     * запрос ссылки для того же счёта обновляет строку: сервер оплат
     * идемпотентен по external_id (id версии счёта) и вернёт ту же ссылку.
     *
     * - site_key: организация на сервере оплат ('april' | 'kavkaz' | 'ip'),
     *   выбирается по ИНН поставщика счёта.
     * - status: 'pending' | 'paid' | 'unknown', то, что вернул сервис при
     *   выдаче; вебхук об оплате пока не принимается.
     * - amount: сумма, на которую выдана ссылка (остаток у частично
     *   оплаченного счёта).
     *
     * Prisma-схема правится РУКАМИ (back/prisma/schema.prisma), db pull запрещён.
     */
    public function up(): void
    {
        Schema::create('konstructor_invoice_pay_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id')->references('id')->on('portals')->onDelete('cascade');

            $table->uuid('invoice_id');
            $table->foreign('invoice_id')->references('id')->on('konstructor_invoices')->onDelete('cascade');

            $table->string('provider', 32);
            $table->string('site_key', 16);
            $table->string('external_id', 128);
            $table->string('pay_url', 1000);
            $table->string('qr_url', 1000)->nullable();
            $table->string('status', 16)->default('pending');
            $table->string('customer_email', 254);
            $table->decimal('amount', 15, 2);
            $table->unsignedInteger('created_by_user_id')->nullable();

            $table->unique(['invoice_id', 'provider'], 'konstructor_invoice_pay_links_invoice_provider_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('konstructor_invoice_pay_links');
    }
};
