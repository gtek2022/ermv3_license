<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A route reported by a license client in its heartbeat manifest.
 */
class MasterAppRoute extends Model
{
    protected $table = 'master_app_routes';

    protected $fillable = [
        'app_code', 'route_key', 'route_name', 'uri', 'methods', 'controller',
        'group_prefix', 'is_stale', 'last_seen_at',
    ];

    protected $casts = [
        'is_stale' => 'boolean',
        'last_seen_at' => 'datetime',
    ];

    /**
     * The key a manifest entry is stored under: the route name, or "uri:<uri>" for unnamed routes.
     *
     * @param  array{name?: string|null, uri: string}  $entry
     */
    public static function keyFor(array $entry): string
    {
        $name = trim((string) ($entry['name'] ?? ''));

        return $name !== '' ? $name : 'uri:'.ltrim((string) $entry['uri'], '/');
    }

    /**
     * The group a route belongs to: first segment of its name, or of its uri for unnamed routes.
     *
     * @param  array{name?: string|null, uri: string}  $entry
     */
    public static function groupFor(array $entry): string
    {
        $name = trim((string) ($entry['name'] ?? ''));
        $source = $name !== '' ? $name : ltrim((string) $entry['uri'], '/');
        $separator = $name !== '' ? '.' : '/';
        $first = explode($separator, $source)[0];

        return $first !== '' ? $first : '/';
    }
}
