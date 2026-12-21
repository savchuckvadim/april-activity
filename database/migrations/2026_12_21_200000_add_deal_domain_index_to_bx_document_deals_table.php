<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Индекс поиска слепка по сделке.
     *
     * Зачем. Конструктор ищет слепок сделки, её варианты КП и сохраняет сборку
     * по паре domain + dealId (nest konstructor: inner-deal.prisma.repository,
     * легаси getDeal — то же условие). Индекса по этим полям не было, и каждый
     * такой запрос читал всю таблицу: около 8 800 строк и 676 МБ JSON слепков
     * на 12.12.2026. На проде слепок и список вариантов отвечали по 8–9 с, вход
     * в конструктор («Открываем сделку…») шёл около 10 с.
     *
     * Порядок колонок: dealId первым — он почти уникален сам по себе и годится
     * для выборок только по сделке; domain уточняет портал.
     *
     * Данные не меняются: индекс строится по всем строкам, старым и новым.
     * InnoDB (MySQL 8) добавляет индекс без блокировки чтения и записи.
     */
    public function up(): void
    {
        Schema::table('bx_document_deals', function (Blueprint $table) {
            $table->index(['dealId', 'domain'], 'bx_document_deals_deal_domain_index');
        });
    }

    public function down(): void
    {
        Schema::table('bx_document_deals', function (Blueprint $table) {
            $table->dropIndex('bx_document_deals_deal_domain_index');
        });
    }
};
