<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Журнал счетов конструктора: менеджер счёта отдельно от того, кто его
     * выставил.
     *
     * - user_id: кто нажал «Выставить» (пользователь сессии портала), как и
     *   раньше.
     * - manager_user_id: менеджер, чьё имя напечатано в счёте, то есть
     *   ответственный сделки (без сделки — тот, кто открыл конструктор).
     *   Его id присылает фронт вместе с подписью менеджера. По нему
     *   справочник менеджеров 1С и детализация счёта сопоставляют менеджера;
     *   пусто — берётся user_id, как у строк до этой миграции.
     *
     * Тот же тип, что у user_id. Prisma-схема правится РУКАМИ
     * (back/prisma/schema.prisma), db pull запрещён.
     */
    public function up(): void
    {
        Schema::table('konstructor_invoices', function (Blueprint $table) {
            $table->unsignedInteger('manager_user_id')->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('konstructor_invoices', function (Blueprint $table) {
            $table->dropColumn('manager_user_id');
        });
    }
};
