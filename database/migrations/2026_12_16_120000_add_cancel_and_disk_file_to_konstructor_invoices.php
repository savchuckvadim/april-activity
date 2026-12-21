<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Журнал счетов конструктора получает вкладку «Счета»: счёт можно
     * аннулировать, вернуть в работу и удалить, а файл счёта на Диске
     * Битрикса можно найти по id.
     *
     * - disk_file_id: id файла счёта на Диске Битрикса (disk.file.markdeleted
     *   при удалении счёта). У прежних строк и у счетов, которые Диск не
     *   принял, пусто.
     * - cancelled_at: когда счёт аннулировали (статус `cancelled`); у
     *   возвращённого в работу счёта пусто.
     * - cancelled_by_user_id: кто аннулировал (пользователь Битрикса, тот же
     *   тип, что у user_id).
     *
     * Prisma-схема правится РУКАМИ (back/prisma/schema.prisma), db pull запрещён.
     */
    public function up(): void
    {
        Schema::table('konstructor_invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('disk_file_id')->nullable()->after('file_url');
            $table->dateTime('cancelled_at')->nullable()->after('paid_sum');
            $table->unsignedInteger('cancelled_by_user_id')->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('konstructor_invoices', function (Blueprint $table) {
            $table->dropColumn(['disk_file_id', 'cancelled_at', 'cancelled_by_user_id']);
        });
    }
};
