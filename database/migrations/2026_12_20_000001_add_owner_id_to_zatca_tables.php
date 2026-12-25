<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The company a certificate or an invoice belongs to, for an application that keeps
     * several VAT-registered companies in one database. Null is the application's only owner.
     */
    public function up(): void
    {
        Schema::table(config('zatca.tables.certificates', 'zatca_certificates'), function (Blueprint $table) {
            $table->unsignedBigInteger('owner_id')->nullable()->after('id');
            $table->index(['owner_id', 'type', 'is_active'], 'idx_zatca_certificates_owner_type_active');
        });

        Schema::table(config('zatca.tables.invoices', 'zatca_invoices'), function (Blueprint $table) {
            $table->unsignedBigInteger('owner_id')->nullable()->after('id');
            $table->index(['owner_id', 'icv'], 'idx_zatca_invoices_owner_icv');
            $table->index(['owner_id', 'invoice_number'], 'idx_zatca_invoices_owner_number');
        });
    }

    public function down(): void
    {
        Schema::table(config('zatca.tables.invoices', 'zatca_invoices'), function (Blueprint $table) {
            $table->dropIndex('idx_zatca_invoices_owner_number');
            $table->dropIndex('idx_zatca_invoices_owner_icv');
            $table->dropColumn('owner_id');
        });

        Schema::table(config('zatca.tables.certificates', 'zatca_certificates'), function (Blueprint $table) {
            $table->dropIndex('idx_zatca_certificates_owner_type_active');
            $table->dropColumn('owner_id');
        });
    }
};
