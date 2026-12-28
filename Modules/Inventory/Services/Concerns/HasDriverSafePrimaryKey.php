<?php

namespace Modules\Inventory\Services\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait HasDriverSafePrimaryKey
{
    protected function prepareInsertRecord(string $table, array $record, ?string $uuidId = null): array
    {
        $driver = DB::connection()->getDriverName();
        $columns = Schema::getColumnListing($table);
        $filtered = array_intersect_key($record, array_flip($columns));

        if (!in_array('id', $columns, true)) {
            return $filtered;
        }

        if ($driver === 'sqlite') {
            if ($this->sqliteIdShouldBeOmitted($table)) {
                unset($filtered['id']);
                return $filtered;
            }
        }

        if ($driver === 'mysql') {
            $col = DB::selectOne("SHOW COLUMNS FROM `{$table}` WHERE Field = 'id'");
            if ($col && isset($col->Extra) && str_contains(strtolower((string) $col->Extra), 'auto_increment')) {
                unset($filtered['id']);
                return $filtered;
            }
        }

        if (!array_key_exists('id', $filtered) || $filtered['id'] === null || $filtered['id'] === '') {
            $filtered['id'] = $uuidId ?? (string) Str::uuid();
        }

        return $filtered;
    }

    protected function insertAndHydrateId(
        string $table,
        array $record,
        ?string $uuidId = null,
        ?string $fallbackCodeColumn = null
    ): array {
        $driver = DB::connection()->getDriverName();
        $prepared = $this->prepareInsertRecord($table, $record, $uuidId);

        if ($fallbackCodeColumn !== null && Schema::hasColumn($table, $fallbackCodeColumn)) {
            $codeValue = $prepared[$fallbackCodeColumn]
                ?? $record[$fallbackCodeColumn]
                ?? $uuidId
                ?? (string) Str::uuid();
            $prepared[$fallbackCodeColumn] = $codeValue;
        }

        if ($driver === 'mysql') {
            $id = DB::table($table)->insertGetId($prepared);
            if ($id > 0) {
                $prepared['id'] = (int) $id;
            }
            return $prepared;
        }

        DB::table($table)->insert($prepared);

        if (!array_key_exists('id', $prepared) && Schema::hasColumn($table, 'id')) {
            $lastId = DB::getPdo()->lastInsertId();
            if ($lastId !== false && $lastId !== '') {
                $prepared['id'] = is_numeric($lastId) ? (int) $lastId : $lastId;
            }
        }

        return $prepared;
    }

    private function sqliteIdShouldBeOmitted(string $table): bool
    {
        $rows = DB::select("PRAGMA table_info(`{$table}`)");
        foreach ($rows as $row) {
            if (($row->name ?? null) !== 'id') {
                continue;
            }
            $isPk = (int) ($row->pk ?? 0) > 0;
            $type = strtoupper((string) ($row->type ?? ''));
            $isNumericPk = $isPk && (
                $type === ''
                || str_contains($type, 'INT')
                || str_contains($type, 'DEC')
                || str_contains($type, 'NUM')
            );
            if ($isNumericPk) {
                return true;
            }
        }

        $sqlRow = DB::selectOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?",
            [$table]
        );
        $ddl = strtoupper((string) ($sqlRow->sql ?? ''));
        return str_contains($ddl, 'AUTOINCREMENT') && preg_match('/\bID\b[^,)]*INT/i', $ddl) === 1;
    }
}