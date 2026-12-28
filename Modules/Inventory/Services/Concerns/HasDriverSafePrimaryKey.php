<?php

namespace Modules\Inventory\Services\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait HasDriverSafePrimaryKey
{
    protected function shouldUseUuidPrimaryKey(string $table): bool
    {
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            return true;
        }

        if ($driver === 'mysql') {
            $col = DB::selectOne("SHOW COLUMNS FROM `{$table}` WHERE Field = 'id'");
            if ($col && isset($col->Type)) {
                return str_contains(strtolower((string) $col->Type), 'char')
                    || str_contains(strtolower((string) $col->Type), 'uuid');
            }
        }

        return false;
    }

    protected function prepareInsertRecord(string $table, array $record, string $uuid, ?string $codeColumn = null): array
    {
        $columns = Schema::getColumnListing($table);
        $allowed = array_flip($columns);

        if ($codeColumn !== null && isset($allowed[$codeColumn]) && empty($record[$codeColumn])) {
            $record[$codeColumn] = $uuid;
        }

        if ($this->shouldUseUuidPrimaryKey($table)) {
            $record['id'] = $uuid;
        } else {
            unset($record['id']);
        }

        return array_intersect_key($record, $allowed);
    }

    protected function insertAndHydrateId(string $table, array $record, string $uuid, ?string $codeColumn = null): array
    {
        $payload = $this->prepareInsertRecord($table, $record, $uuid, $codeColumn);
        DB::table($table)->insert($payload);

        if (!isset($payload['id'])) {
            $lastId = DB::getPdo()->lastInsertId();
            $payload['id'] = is_numeric($lastId) ? (int) $lastId : $uuid;
        }

        return $payload;
    }
}