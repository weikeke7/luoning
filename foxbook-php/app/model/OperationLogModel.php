<?php

namespace app\model;

use support\Db;

class OperationLogModel extends BaseModel
{
    protected $table = 'operation_logs';

    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'request_data' => 'array',
    ];

    /**
     * 缓存表字段，避免每次记录日志都查询一次元数据。
     *
     * @var array<string, array<int, string>>
     */
    protected static array $columnCache = [];

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }

    public function admin()
    {
        return $this->belongsTo(AdminsModel::class, 'admin_id');
    }

    public static function hasColumn(string $column): bool
    {
        return in_array($column, static::getColumns(), true);
    }

    public static function filterFillableColumns(array $attributes): array
    {
        $columns = array_flip(static::getColumns());

        return array_intersect_key($attributes, $columns);
    }

    protected static function getColumns(): array
    {
        $table = static::getPrefixedTableName();

        if (!isset(static::$columnCache[$table])) {
            $rows = Db::select(sprintf('SHOW COLUMNS FROM `%s`', $table));
            static::$columnCache[$table] = array_map(static function ($row) {
                if (is_array($row)) {
                    return (string) ($row['Field'] ?? '');
                }

                return (string) ($row->Field ?? '');
            }, $rows);
        }

        return static::$columnCache[$table];
    }

    protected static function getPrefixedTableName(): string
    {
        $prefix = (string) config('database.connections.mysql.prefix', '');

        return $prefix . (new static())->getTable();
    }
}
