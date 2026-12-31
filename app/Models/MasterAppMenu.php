<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A sidebar menu entry of a client app, as reported by gemilang/license-client.
 */
class MasterAppMenu extends Model
{
    protected $table = 'master_app_menus';

    protected $fillable = [
        'app_code', 'path', 'label', 'parent', 'section', 'route_name', 'uri', 'controller', 'sort_order', 'last_seen_at',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'sort_order' => 'integer',
    ];

    /**
     * The route pattern that locking this menu applies: the menu's route group.
     *
     * "early-warning.data.index" → "early-warning.data.*", "kpi.index" → "kpi.*",
     * "dashboard" → "dashboard", unnamed route → "uri:<uri>".
     */
    public function lockPattern(): string
    {
        $name = (string) $this->route_name;
        if ($name === '') {
            return 'uri:'.ltrim((string) $this->uri, '/');
        }
        $parts = explode('.', $name);

        return count($parts) > 1 ? implode('.', array_slice($parts, 0, -1)).'.*' : $name;
    }

    /**
     * Home ("/"): never lockable, every app redirects there after login.
     */
    public function isHome(): bool
    {
        return $this->path === '/' || ($this->route_name !== null && $this->uri !== null && ltrim($this->uri, '/') === '');
    }

    /**
     * A MasterAppRoute-like view of this menu's route, for rule matching.
     */
    public function asRoute(): MasterAppRoute
    {
        return new MasterAppRoute(['route_name' => $this->route_name, 'uri' => (string) $this->uri, 'controller' => $this->controller]);
    }
}
