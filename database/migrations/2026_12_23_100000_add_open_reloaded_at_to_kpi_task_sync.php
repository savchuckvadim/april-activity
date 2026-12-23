<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Отчёт KPI: задачи в нашей базе — ночная перечитка открытых задач (23.12.2026).
     *
     * Решение владельца 22.12: каждую ночь перечитываем только ОТКРЫТЫЕ задачи
     * группы обзвона (на Воронеже ~170 запросов вместо ~900), а все задачи —
     * раз в неделю ночью. Поэтому у портала две отметки:
     *   full_loaded_at   — последняя полная перечитка (была и раньше);
     *   open_reloaded_at — последняя ночная перечитка открытых задач (новая).
     * Обе — момент окончания удачного прохода (UTC). Пустая — прохода не было.
     *
     * Пишет Nest (apps/kpi-report-sales, хранилище задач). Prisma-схема
     * правится РУКАМИ (back/prisma/schema.prisma, модель KpiTaskSync), db pull
     * запрещён.
     *
     * Порядок на проде: эта миграция → выкладка бэка с хранилищем задач.
     */
    public function up(): void
    {
        Schema::table('kpi_task_sync', function (Blueprint $table) {
            $table->timestamp('open_reloaded_at')->nullable()->after('full_loaded_at');
        });
    }

    public function down(): void
    {
        Schema::table('kpi_task_sync', function (Blueprint $table) {
            $table->dropColumn('open_reloaded_at');
        });
    }
};
