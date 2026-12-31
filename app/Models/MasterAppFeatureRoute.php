<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One route rule: a pattern that requires an FLK, or that is explicitly free ("Bebas").
 */
class MasterAppFeatureRoute extends Model
{
    public const ACTION_REQUIRE = 'require';

    public const ACTION_ALLOW = 'allow';

    protected $table = 'master_app_feature_routes';

    protected $fillable = [
        'app_code', 'master_app_feature_id', 'pattern', 'action', 'identities', 'created_by',
    ];

    protected $casts = [
        'identities' => 'array',
    ];

    public function feature(): BelongsTo
    {
        return $this->belongsTo(MasterAppFeature::class, 'master_app_feature_id');
    }
}
