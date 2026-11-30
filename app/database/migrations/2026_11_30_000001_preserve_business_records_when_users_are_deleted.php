<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const USER_REFERENCES = [
        ['payments', 'user_id', false, 'cascade'],
        ['crm_notifications', 'sender_id', false, 'cascade'],
        ['crm_notifications', 'recipient_id', true, 'cascade'],
        ['crm_tasks', 'created_by', false, 'cascade'],
        ['farm_tasks', 'created_by', false, 'cascade'],
        ['customer_orders', 'created_by', false, 'restrict'],
        ['support_conversations', 'app_user_id', false, 'cascade'],
        ['communication_broadcasts', 'sender_id', false, 'cascade'],
        ['communication_broadcast_recipients', 'recipient_id', false, 'cascade'],
        ['inventory_items', 'created_by', false, 'cascade'],
        ['inventory_movements', 'recorded_by', false, 'cascade'],
        ['farm_owner_prospects', 'created_by', false, 'cascade'],
        ['crm_notification_templates', 'created_by', false, 'cascade'],
        ['pig_listings', 'created_by', false, 'restrict'],
    ];

    public function up(): void
    {
        foreach (self::USER_REFERENCES as [$table, $column]) {
            $this->setUserReferenceNullable($table, $column, true, 'set null');
        }

        Schema::table('crm_audit_logs', function (Blueprint $table): void {
            $table->dropForeign(['farm_id']);
            $table->foreignId('farm_id')->nullable()->change();
            $table->foreign('farm_id')->references('id')->on('farms')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('crm_audit_logs')->whereNull('farm_id')->exists()) {
            throw new RuntimeException('Cannot restore crm_audit_logs.farm_id after an account deletion has created a global audit record.');
        }

        foreach (self::USER_REFERENCES as [$table, $column, $wasNullable, $onDelete]) {
            if (! $wasNullable && DB::table($table)->whereNull($column)->exists()) {
                throw new RuntimeException("Cannot restore {$table}.{$column} after account deletion has detached its user reference.");
            }
        }

        foreach (self::USER_REFERENCES as [$table, $column, $wasNullable, $onDelete]) {
            $this->setUserReferenceNullable($table, $column, $wasNullable, $onDelete);
        }

        Schema::table('crm_audit_logs', function (Blueprint $table): void {
            $table->dropForeign(['farm_id']);
            $table->foreignId('farm_id')->nullable(false)->change();
            $table->foreign('farm_id')->references('id')->on('farms')->cascadeOnDelete();
        });
    }

    private function setUserReferenceNullable(string $tableName, string $columnName, bool $nullable, string $onDelete): void
    {
        Schema::table($tableName, function (Blueprint $table) use ($columnName, $nullable, $onDelete): void {
            $table->dropForeign([$columnName]);
            $column = $table->unsignedBigInteger($columnName);
            $column->nullable($nullable)->change();

            $foreign = $table->foreign($columnName)->references('id')->on('users');
            if ($onDelete === 'set null') {
                $foreign->nullOnDelete();
            } elseif ($onDelete === 'cascade') {
                $foreign->cascadeOnDelete();
            } else {
                $foreign->restrictOnDelete();
            }
        });
    }
};
