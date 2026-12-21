<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Отчёт KPI: задачи группы обзвона в нашей базе (18.12.2026).
     *
     * Зачем. «Просрочено (задачи)» в отчёте и «просрочено сейчас» в дайджесте
     * каждый раз считались перебором задач Битрикса (на большом портале —
     * десятки секунд и сотни запросов). Теперь задачи группы обзвона лежат
     * у нас и дочитываются только изменившиеся, а счёт идёт запросом к базе.
     *
     * Пишет Nest (apps/kpi-report-sales):
     *
     * kpi_task_facts — копия задач группы обзвона портала, одна строка на
     *   задачу (task_id). Только номера, даты и статус — названий, описаний
     *   и комментариев таблица НЕ хранит.
     *   ВСЕ даты здесь — UTC (момент времени), в отличие от kpi_event_facts,
     *   где время события местное. Границы дня/периода переводятся в UTC
     *   по поясу портала при запросе.
     *   status — REAL_STATUS задачи Битрикса (1..7; 4 и 5 — завершена).
     *   changed_at — CHANGED_DATE Битрикса: он меняется при закрытии задачи
     *   и при переносе срока (проверено на garantservisvoronezh 18.12),
     *   по нему идёт дочитка.
     *   Днём — дочитка изменившихся задач с интервалом из настройки портала;
     *   ночью — полная перечитка группы (так уходят удалённые задачи и
     *   задачи, перенесённые в другую группу).
     *
     * kpi_task_sync — состояние загрузки задач портала (одна строка на
     *   портал): для какой группы загружено, до какого CHANGED_DATE
     *   дочитано, когда была полная перечитка, сколько строк, ошибка.
     *
     * Prisma-схема правится РУКАМИ (back/prisma/schema.prisma), db pull
     * запрещён.
     */
    public function up(): void
    {
        Schema::create('kpi_task_facts', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id', 'kpi_task_facts_portal_id_foreign')
                ->references('id')->on('portals')->onDelete('cascade');

            // id задачи в Битриксе
            $table->unsignedBigInteger('task_id');
            $table->unsignedInteger('group_id')->nullable();
            $table->unsignedInteger('responsible_id')->nullable();
            // REAL_STATUS Битрикса
            $table->unsignedTinyInteger('status');

            // даты — UTC
            $table->dateTime('task_created_at')->nullable();
            $table->dateTime('deadline_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->dateTime('changed_at')->nullable();

            $table->timestamp('synced_at')->nullable();

            $table->unique(['portal_id', 'task_id'], 'kpi_task_facts_portal_task_unique');
            $table->index(['portal_id', 'responsible_id', 'deadline_at'], 'kpi_task_facts_portal_user_deadline_index');
            $table->index(['portal_id', 'deadline_at'], 'kpi_task_facts_portal_deadline_index');
            $table->index(['portal_id', 'closed_at'], 'kpi_task_facts_portal_closed_index');
        });

        Schema::create('kpi_task_sync', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id', 'kpi_task_sync_portal_id_foreign')
                ->references('id')->on('portals')->onDelete('cascade');

            // группа обзвона, для которой загружены задачи (сменилась — полная перечитка)
            $table->unsignedInteger('group_id')->nullable();
            // до какого CHANGED_DATE дочитано (UTC)
            $table->dateTime('cursor_changed_at')->nullable();
            // последняя полная перечитка и последняя дочитка
            $table->timestamp('full_loaded_at')->nullable();
            $table->timestamp('delta_at')->nullable();
            // ok | error | loading
            $table->string('status', 20);
            $table->unsignedInteger('rows_count')->default(0);
            $table->text('error')->nullable();

            $table->unique(['portal_id'], 'kpi_task_sync_portal_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_task_sync');
        Schema::dropIfExists('kpi_task_facts');
    }
};
