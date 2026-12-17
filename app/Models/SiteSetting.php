<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Throwable;

/** Admin-editable key/value settings. Reads never throw: a missing table or database just means "use the default". */
class SiteSetting extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** @var array<string, string|null>|null */
    private static ?array $cache = null;

    public static function get(string $key, ?string $default = null): ?string
    {
        if (self::$cache === null) {
            try {
                self::$cache = self::query()->pluck('value', 'key')->all();
            } catch (Throwable) {
                self::$cache = [];
            }
        }

        $value = self::$cache[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    public static function put(string $key, ?string $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        self::flush();
    }

    /** Replace what is read (tests). */
    public static function preload(array $values): void
    {
        self::$cache = $values;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
