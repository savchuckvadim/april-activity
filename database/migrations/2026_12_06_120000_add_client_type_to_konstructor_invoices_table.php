<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Журнал выданных счетов: тип клиента (физлицо, ИП, организация,
     * бюджетная организация, адвокат). Значения `ClientTypeEnum` конструктора:
     * fiz, ip, org, org_state, advokat. Колонка varchar, поэтому новые типы
     * миграции не требуют. У прежних строк тип пуст.
     *
     * Prisma-схема правится РУКАМИ (back/prisma/schema.prisma), db pull запрещён.
     */
    public function up(): void
    {
        Schema::table('konstructor_invoices', function (Blueprint $table) {
            $table->string('client_type', 16)->nullable()->after('client_name');
            $table->index(['portal_id', 'client_type'], 'konstructor_invoices_portal_client_type_index');
        });
    }

    public function down(): void
    {
        Schema::table('konstructor_invoices', function (Blueprint $table) {
            $table->dropIndex('konstructor_invoices_portal_client_type_index');
            $table->dropColumn('client_type');
        });
    }
};
