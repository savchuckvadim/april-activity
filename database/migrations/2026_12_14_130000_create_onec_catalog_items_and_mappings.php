<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Справочники 1С бухгалтера и их соответствия нашему каталогу.
     *
     * 1. onec_catalog_items: элементы справочников 1С портала (у каждого
     *    портала своя 1С). Загружаются в админке JSON-выгрузкой бухгалтера
     *    (формат ai/accountant/0412: ключ справочника → записи guid/code/name)
     *    и правятся руками. item_key — guid, у перечислений без guid
     *    («ВидДоговора») — имя. Исчезнувшие при новой загрузке не удаляются:
     *    removed_at. Строки не удаляются вообще (кроме удаления портала),
     *    поэтому на них можно ссылаться внешним ключом.
     *
     * 2. onec_mappings: наш код (комплект, поставка, инфоблок, поставщик,
     *    менеджер, вид договора) → элемент справочника 1С. У поставки четыре
     *    строки: носитель, размещение, доставка, периодичность. Элемент —
     *    составным внешним ключом (portal_id, catalog, item_key) на
     *    уникальный ключ onec_catalog_items: соответствие не может указывать
     *    на элемент, которого нет. entity_code ссылается на разные наши
     *    таблицы (complects.code, supplies.code, infoblocks.code, rqs.id,
     *    пользователь Битрикса), поэтому без внешнего ключа.
     *
     * Ключи — uuid, как у остальных таблиц обмена (konstructor_invoices,
     * onec_payments, onec_payment_allocations).
     *
     * Prisma-схема правится РУКАМИ (back/prisma/schema.prisma), db pull запрещён.
     */
    public function up(): void
    {
        Schema::create('onec_catalog_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id')->references('id')->on('portals')->onDelete('cascade');

            // ключ справочника в выгрузке: «Комплекты», «размещение», «Блоки_проф»…
            $table->string('catalog', 64);
            // guid элемента, у перечислений — имя
            $table->string('item_key', 64);
            $table->char('guid', 36)->nullable();
            $table->string('code', 64)->nullable();
            $table->string('name', 500);
            $table->string('synonym', 255)->nullable();
            $table->boolean('is_folder')->default(false);
            $table->string('inn', 12)->nullable();
            $table->string('kpp', 12)->nullable();
            // порядок в выгрузке: папки идут перед своими элементами
            $table->unsignedInteger('position')->default(0);
            $table->json('data')->nullable();
            $table->dateTime('removed_at')->nullable();

            $table->unique(['portal_id', 'catalog', 'item_key'], 'onec_catalog_items_portal_catalog_key_unique');
            $table->index(['portal_id', 'catalog', 'removed_at'], 'onec_catalog_items_portal_catalog_removed_index');
        });

        Schema::create('onec_mappings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id')->references('id')->on('portals')->onDelete('cascade');

            // complect | supply | infoblock | provider | manager | contract_kind
            $table->string('entity_type', 32);
            // наш код: complects.code, supplies.code, infoblocks.code, rqs.id, id пользователя Битрикса, «тип поставки:бюджет»
            $table->string('entity_code', 255);
            // справочник 1С (у поставки их четыре)
            $table->string('catalog', 64);
            $table->string('item_key', 64);
            // auto — подсказка автоподбора, manual — выбрано руками
            $table->string('source', 16)->default('manual');

            $table->unique(['portal_id', 'entity_type', 'entity_code', 'catalog'], 'onec_mappings_portal_entity_catalog_unique');
            $table->index(['portal_id', 'catalog', 'item_key'], 'onec_mappings_portal_catalog_item_index');
            // элемент справочника; удаляется он только вместе с порталом
            $table->foreign(['portal_id', 'catalog', 'item_key'], 'onec_mappings_catalog_item_foreign')
                ->references(['portal_id', 'catalog', 'item_key'])
                ->on('onec_catalog_items')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onec_mappings');
        Schema::dropIfExists('onec_catalog_items');
    }
};
