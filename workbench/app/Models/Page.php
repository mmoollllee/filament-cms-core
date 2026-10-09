<?php

namespace Workbench\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Mmoollllee\Cms\Concerns\Content\AssignsCurrentTenant;
use Mmoollllee\Cms\Concerns\Content\GeneratesPathAndSlug;
use Mmoollllee\Cms\Concerns\Content\HasPublishingStatus;
use Mmoollllee\Cms\Concerns\Content\ResolvesLayoutPresets;
use Mmoollllee\Cms\Concerns\HasDraft;
use Mmoollllee\Cms\Concerns\HasVersions;
use Mmoollllee\Cms\Contracts\Content;
use Mmoollllee\Cms\Enums\ContentVisibility;

/**
 * The host app's content model on the engine's `contents` table.
 */
class Page extends Model implements Content
{
    use AssignsCurrentTenant;
    use GeneratesPathAndSlug;
    use HasDraft;
    use HasPublishingStatus;
    use HasVersions;
    use ResolvesLayoutPresets;

    protected $table = 'contents';

    protected $fillable = [
        'tenant_id', 'parent_id', 'content_type', 'template', 'layout_preset_ids', 'title', 'slug', 'path',
        'visibility', 'publish_from', 'publish_until', 'blocks', 'payload', 'references', 'meta', 'sort',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'visibility' => ContentVisibility::class,
            'publish_from' => 'datetime',
            'publish_until' => 'datetime',
            'layout_preset_ids' => 'array',
            'blocks' => 'array',
            'payload' => 'array',
            'references' => 'array',
            'meta' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'tenant_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
