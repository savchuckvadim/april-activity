<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Отчёт KPI: показатели по дням и планы по дням (14.12.2026).
     *
     * Зачем. Отчёт за текущий месяц каждый раз считался из Битрикса заново,
     * а план был одним числом в поле пользователя Битрикса. Теперь закрытые
     * дни лежат у нас, из Битрикса читается только сегодняшний день, а план
     * задаётся на любой день с историей.
     *
     * Хранилище показателей (пишет Nest, apps/kpi-report-sales):
     *
     * kpi_event_facts — копия записей списка «ОП KPI» портала, одна строка
     *   на элемент списка (element_id). День перечитывается целиком: строки
     *   дня удаляются и вставляются заново. Время события — МЕСТНОЕ время
     *   портала, как оно записано в Битриксе; event_day и event_hour —
     *   части этого времени. Коды тип/действие/статусы — коды пунктов
     *   списка (xo, presentation, done, plan…), а не id Битрикса.
     *   Привязки CRM разобраны из поля «CRM» записи.
     *   source — откуда клиент пришёл (заполняется позже, после решений).
     *   Текстов клиента (комментарии, названия, имена) таблица не хранит —
     *   только даты, коды и номера Битрикса.
     *
     * kpi_call_facts — телефония: день × час × сотрудник. Число звонков по
     *   порогам длительности (как бакеты статистики звонков отчёта) и
     *   секунды разговоров (эфирное время), входящие и исходящие отдельно; для
     *   раздела «Эфирное время» — звонки длиннее 0 с (всего, входящие, исходящие)
     *   и секунды всех типов звонков.
     *
     * kpi_day_values — прочие дневные числа сотрудника, которые не выводятся
     *   из записей: просрочки по задачам, зафиксированный план закрытого
     *   дня и т. п. code — код показателя.
     *
     * kpi_day_sync — состояние загрузки дня по источнику (events / calls /
     *   tasks): когда перечитан, сколько строк, закрыт ли день, ошибка и
     *   итог сверки старого и нового счёта (check_result).
     *
     * Планы (пишет Nest, раздел «Планы» в настройках отчёта):
     *
     * kpi_plan_norms — нормы. Новая норма — новая строка с датой начала
     *   действия (valid_from), старые остаются: прошлые периоды видят свою
     *   норму. user_id = null — норма для всех сотрудников портала.
     *   period_unit — на какой срок задано число: day / week / month /
     *   quarter / year. indicator_code — код планового показателя.
     *
     * kpi_plan_days — день сотрудника: доля рабочего дня (1 — был, 0.5 —
     *   полдня, 0 — не было), причина и комментарий. Уменьшает нормы дня.
     *
     * kpi_plan_overrides — точечная правка плана одного показателя на дату.
     *
     * Prisma-схема правится РУКАМИ (back/prisma/schema.prisma), db pull
     * запрещён.
     */
    public function up(): void
    {
        Schema::create('kpi_event_facts', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id', 'kpi_event_facts_portal_id_foreign')
                ->references('id')->on('portals')->onDelete('cascade');

            // id элемента списка «ОП KPI» в Битриксе
            $table->unsignedBigInteger('element_id');

            // дата события — местное время портала
            $table->dateTime('event_at');
            $table->date('event_day');
            $table->unsignedTinyInteger('event_hour');

            // «дата следующей коммуникации»
            $table->dateTime('plan_at')->nullable();
            $table->date('plan_day')->nullable();

            $table->unsignedInteger('responsible_id')->nullable();

            $table->string('event_type', 40);
            $table->string('event_action', 40);
            $table->string('work_status', 40)->nullable();
            $table->string('result_status', 40)->nullable();
            $table->string('noresult_reason', 40)->nullable();
            $table->string('fail_reason', 40)->nullable();

            $table->string('client_type', 20)->nullable();
            $table->json('tags')->nullable();
            $table->string('source', 40)->nullable();

            $table->unsignedInteger('company_id')->nullable();
            $table->unsignedInteger('deal_id')->nullable();
            $table->unsignedInteger('lead_id')->nullable();
            $table->unsignedInteger('contact_id')->nullable();

            $table->timestamp('synced_at')->nullable();

            $table->unique(['portal_id', 'element_id'], 'kpi_event_facts_portal_element_unique');
            $table->index(['portal_id', 'event_day', 'responsible_id'], 'kpi_event_facts_portal_day_user_index');
            $table->index(['portal_id', 'plan_day'], 'kpi_event_facts_portal_plan_day_index');
        });

        Schema::create('kpi_call_facts', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id', 'kpi_call_facts_portal_id_foreign')
                ->references('id')->on('portals')->onDelete('cascade');

            $table->date('day');
            $table->unsignedTinyInteger('hour');
            $table->unsignedInteger('user_id');

            // число звонков по порогам длительности (как в статистике звонков)
            $table->unsignedInteger('calls_all')->default(0);
            $table->unsignedInteger('calls_30')->default(0);
            $table->unsignedInteger('calls_60')->default(0);
            $table->unsignedInteger('calls_180')->default(0);
            $table->unsignedInteger('calls_300')->default(0);
            $table->unsignedInteger('calls_600')->default(0);

            // эфирное время, секунды
            $table->unsignedInteger('seconds_in')->default(0);
            $table->unsignedInteger('seconds_out')->default(0);

            // эфирное время, как в разделе «Эфирное время»: звонки длиннее 0 с
            // любого типа, из них входящие и исходящие, и секунды всех типов
            $table->unsignedInteger('calls_answered')->default(0);
            $table->unsignedInteger('calls_in')->default(0);
            $table->unsignedInteger('calls_out')->default(0);
            $table->unsignedInteger('seconds_all')->default(0);

            $table->timestamp('synced_at')->nullable();

            $table->unique(['portal_id', 'day', 'hour', 'user_id'], 'kpi_call_facts_portal_day_hour_user_unique');
        });

        Schema::create('kpi_day_values', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id', 'kpi_day_values_portal_id_foreign')
                ->references('id')->on('portals')->onDelete('cascade');

            $table->date('day');
            $table->unsignedInteger('user_id');
            $table->string('code', 64);
            $table->decimal('value', 14, 2);

            $table->unique(['portal_id', 'day', 'user_id', 'code'], 'kpi_day_values_portal_day_user_code_unique');
        });

        Schema::create('kpi_day_sync', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id', 'kpi_day_sync_portal_id_foreign')
                ->references('id')->on('portals')->onDelete('cascade');

            $table->date('day');
            // events | calls | tasks
            $table->string('source', 20);
            // ok | error
            $table->string('status', 20);
            $table->unsignedInteger('rows_count')->default(0);
            $table->timestamp('synced_at')->nullable();
            // день закрыт: ночная перечитка прошла, дальше только «Пересчитать»
            $table->timestamp('closed_at')->nullable();
            $table->text('error')->nullable();
            // итог сверки старого и нового счёта отчёта
            $table->json('check_result')->nullable();

            $table->unique(['portal_id', 'day', 'source'], 'kpi_day_sync_portal_day_source_unique');
        });

        Schema::create('kpi_plan_norms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id', 'kpi_plan_norms_portal_id_foreign')
                ->references('id')->on('portals')->onDelete('cascade');

            // null — норма для всех сотрудников портала
            $table->unsignedInteger('user_id')->nullable();
            $table->string('indicator_code', 64);
            // day | week | month | quarter | year
            $table->string('period_unit', 10);
            $table->decimal('value', 14, 2);
            $table->date('valid_from');
            $table->unsignedInteger('created_by')->nullable();

            $table->index(['portal_id', 'indicator_code', 'user_id', 'valid_from'], 'kpi_plan_norms_lookup_index');
        });

        Schema::create('kpi_plan_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id', 'kpi_plan_days_portal_id_foreign')
                ->references('id')->on('portals')->onDelete('cascade');

            $table->unsignedInteger('user_id');
            $table->date('day');
            // 1 — был, 0.5 — полдня, 0 — не было
            $table->decimal('share', 3, 2)->default(1);
            $table->string('reason', 32)->nullable();
            $table->text('comment')->nullable();
            $table->unsignedInteger('updated_by')->nullable();

            $table->unique(['portal_id', 'user_id', 'day'], 'kpi_plan_days_portal_user_day_unique');
        });

        Schema::create('kpi_plan_overrides', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamps();

            $table->unsignedBigInteger('portal_id');
            $table->foreign('portal_id', 'kpi_plan_overrides_portal_id_foreign')
                ->references('id')->on('portals')->onDelete('cascade');

            $table->unsignedInteger('user_id');
            $table->date('day');
            $table->string('indicator_code', 64);
            $table->decimal('value', 14, 2);
            $table->string('comment')->nullable();
            $table->unsignedInteger('updated_by')->nullable();

            $table->unique(['portal_id', 'user_id', 'day', 'indicator_code'], 'kpi_plan_overrides_portal_user_day_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_plan_overrides');
        Schema::dropIfExists('kpi_plan_days');
        Schema::dropIfExists('kpi_plan_norms');
        Schema::dropIfExists('kpi_day_sync');
        Schema::dropIfExists('kpi_day_values');
        Schema::dropIfExists('kpi_call_facts');
        Schema::dropIfExists('kpi_event_facts');
    }
};
